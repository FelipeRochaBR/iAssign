<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/domain/ExerciseReconstructor.php';
require_once APPPATH . 'libraries/domain/ErrorClassifier.php';

/**
 * LlmAnalysis_service — orquestra as 4 capacidades de LLM que complementam o
 * BKT: classificar erro, sintetizar padrões, sugerir relações no grafo e
 * gerar diagnóstico/recomendações. O LLM nunca calcula estatística — este
 * serviço sempre pré-computa os números reais (via Bkt_service e
 * Analytics_repository) e os envia como contexto estruturado; o LLM só
 * sintetiza classificação/insight a partir deles.
 *
 * Diagnósticos/padrões rodam sob demanda com cache (llm_diagnostics), não a
 * cada resposta do aluno — diferente do BKT, que é atualizado sempre.
 */
class LlmAnalysis_service {

    const CACHE_MINUTES = 60;

    private $CI;
    private $repo;
    private $client;
    private $bkt;
    private $analytics;
    private $kg;
    private $gameResults;
    private $users;
    private $classes;
    private $enrollments;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->model('repositories/LlmAnalysis_repository', 'llmAnalysis');
        $this->CI->load->model('repositories/Analytics_repository', 'llmAnalytics');
        $this->CI->load->model('repositories/KnowledgeGraph_repository', 'llmKg');
        $this->CI->load->model('repositories/GameResult_repository', 'llmGameResults');
        $this->CI->load->model('repositories/User_repository', 'llmUsers');
        $this->CI->load->model('repositories/Class_repository', 'llmClasses');
        $this->CI->load->model('repositories/Enrollment_repository', 'llmEnrollments');
        $this->CI->load->library('services/Bkt_service', null, 'llmBkt');
        $this->CI->load->library('Llm_client', null, 'llmClient');

        $this->repo = $this->CI->llmAnalysis;
        $this->analytics = $this->CI->llmAnalytics;
        $this->kg = $this->CI->llmKg;
        $this->gameResults = $this->CI->llmGameResults;
        $this->users = $this->CI->llmUsers;
        $this->classes = $this->CI->llmClasses;
        $this->enrollments = $this->CI->llmEnrollments;
        $this->bkt = $this->CI->llmBkt;
        $this->client = $this->CI->llmClient;
    }

    // ── Autorização (mesmo padrão de Bkt_service/Bkt controller) ───────────

    public function assert_can_view_student($actorRole, $actorId, $studentId) {
        if ($actorRole === 'student' && (int) $actorId !== (int) $studentId) {
            throw new Api_exception('FORBIDDEN', 'Acesso negado', 403);
        }
        if ($actorRole === 'professor') {
            $this->bkt->assert_professor_can_view_student($actorId, $studentId);
        }
    }

    public function assert_can_view_class($actorRole, $actorId, $classId) {
        if ($actorRole === 'professor') {
            $class = $this->classes->find($classId);
            if (!$class || (int) $class['professor_id'] !== (int) $actorId) {
                throw new Api_exception('FORBIDDEN', 'Acesso negado', 403);
            }
        }
    }

    // ── 1. Classificação semântica de erro ──────────────────────────────────

    public function classify_error($actorRole, $actorId, $gameResultId) {
        $row = $this->gameResults->find($gameResultId);
        if (!$row) {
            throw new Api_exception('NOT_FOUND', 'Resultado de jogo não encontrado', 404);
        }
        $this->assert_can_view_student($actorRole, $actorId, $row['student_id']);

        if ($row['result'] === 'hit') {
            throw new Api_exception('VALIDATION_ERROR', 'Só é possível classificar erros/timeouts', 422);
        }
        if (!in_array($row['game_name'], EC_SUPPORTED_GAMES, true)) {
            throw new Api_exception('VALIDATION_ERROR', 'Jogo não suportado para classificação', 422);
        }

        $description = er_describe($row);
        $catalog = array_map(fn($n) => [
            'id'          => (int) $n['id'],
            'label'       => $n['label'],
            'description' => $n['description'],
        ], $this->kg->nodes());

        $result = $this->client->classify_error($description, $catalog);
        $parsed = $result['parsed'] ?? null;

        $applied = false;
        if (is_array($parsed) && isset($parsed['concept_id'], $parsed['error_category'])) {
            $conceptId = (int) $parsed['concept_id'];
            $category = $parsed['error_category'];
            $validConceptId = in_array($conceptId, array_column($catalog, 'id'), true);
            $validCategory = in_array($category, ['conceptual', 'procedural', 'careless'], true);
            if ($validConceptId && $validCategory) {
                $this->repo->mark_error_pattern_llm_classified($gameResultId, $conceptId, $category, $parsed['confidence'] ?? null);
                $applied = true;
            }
        }

        return [
            'game_result_id' => (int) $gameResultId,
            'applied'        => $applied,
            'classification' => $parsed,
            'raw'            => $result['raw'] ?? null,
        ];
    }

    // ── Escopo compartilhado (patterns + diagnostic) ────────────────────────

    private function _resolve_scope($scopeType, $scopeId) {
        if ($scopeType === 'student') {
            $student = $this->users->find($scopeId);
            if (!$student) {
                throw new Api_exception('NOT_FOUND', 'Aluno não encontrado', 404);
            }
            return ['label' => 'o aluno ' . $student['full_name'], 'filters' => ['student_id' => $scopeId]];
        }
        if ($scopeType === 'class') {
            $class = $this->classes->find($scopeId);
            if (!$class) {
                throw new Api_exception('NOT_FOUND', 'Turma não encontrada', 404);
            }
            return ['label' => 'a turma ' . $class['name'], 'filters' => ['class_id' => $scopeId]];
        }
        return ['label' => 'todo o sistema (todos os alunos)', 'filters' => []];
    }

    /**
     * @param bool $byPhase Quando true, agrupa também por game_difficulty ("fase") — usado
     *             pelo Diagnóstico IA "por fase". Uma linha por (concept_id, difficulty) em
     *             vez de uma por concept_id; o domínio BKT (avg_p_know) continua por conceito
     *             só, já que o BKT não é rastreado por dificuldade.
     */
    private function _concept_stats_with_mastery($scopeType, $scopeId, array $filters, $byPhase = false) {
        [$scopeSql, $scopeTypes, $scopeParams] = $this->analytics->build_scope_filter(
            0, $filters['class_id'] ?? 0, '', 0, $filters['student_id'] ?? 0
        );
        [$gameSql, $gameTypes, $gameParams] = $this->analytics->build_game_filter('', '');
        $stats = $this->analytics->concept_stats($scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams, $byPhase);

        if ($scopeType === 'student') {
            $masteryRows = $this->bkt->get_student_mastery($scopeId);
            $masteryByConcept = [];
            foreach ($masteryRows as $m) {
                $masteryByConcept[(int) $m['concept_id']] = ['avg_p_know' => (float) $m['p_know'], 'label' => $m['label']];
            }
        } elseif ($scopeType === 'class') {
            $agg = $this->bkt->get_class_mastery($scopeId);
            $masteryByConcept = [];
            foreach ($agg['concepts'] as $c) {
                $masteryByConcept[$c['concept_id']] = ['avg_p_know' => $c['avg_p_know'], 'label' => $c['label']];
            }
        } else {
            $agg = $this->bkt->get_system_mastery();
            $masteryByConcept = [];
            foreach ($agg['concepts'] as $c) {
                $masteryByConcept[$c['concept_id']] = ['avg_p_know' => $c['avg_p_know'], 'label' => $c['label']];
            }
        }

        $nodes = $this->kg->nodes();
        $rows = [];
        if ($byPhase) {
            // $stats já vem keyed por "{concept_id}_{difficulty}" (compute_concept_stats com
            // $groupByDifficulty=true) — uma linha por (conceito, fase) em vez de por conceito.
            $labelById = [];
            foreach ($nodes as $node) {
                $labelById[(int) $node['id']] = $node['label'];
            }
            foreach ($stats as $s) {
                $id = $s['concept_id'];
                $rows[] = [
                    'concept_id'        => $id,
                    'label'             => $labelById[$id] ?? "conceito #$id",
                    'game_difficulty'   => $s['game_difficulty'],
                    'total_attempts'    => $s['total'],
                    'errors'            => $s['errors'],
                    'error_rate'        => $s['error_rate'],
                    'students_affected' => $s['students_affected'],
                    'avg_p_know'        => $masteryByConcept[$id]['avg_p_know'] ?? null,
                ];
            }
        } else {
            foreach ($nodes as $node) {
                $id = (int) $node['id'];
                $s = $stats[$id] ?? ['total' => 0, 'hits' => 0, 'errors' => 0, 'students_affected' => 0, 'error_rate' => null];
                $rows[] = [
                    'concept_id'        => $id,
                    'label'             => $node['label'],
                    'total_attempts'    => $s['total'],
                    'errors'            => $s['errors'],
                    'error_rate'        => $s['error_rate'],
                    'students_affected' => $s['students_affected'],
                    'avg_p_know'        => $masteryByConcept[$id]['avg_p_know'] ?? null,
                ];
            }
        }
        return [$rows, $scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams];
    }

    /**
     * Exposto para TutorIa_service reaproveitar o mesmo cálculo de contexto
     * (label do escopo + estatísticas por conceito com domínio BKT) no
     * copiloto pedagógico do professor, sem duplicar a lógica de agregação.
     */
    public function build_context_for_chat($scopeType, $scopeId) {
        $scope = $this->_resolve_scope($scopeType, $scopeId);
        [$conceptStats] = $this->_concept_stats_with_mastery($scopeType, $scopeId, $scope['filters']);
        return ['label' => $scope['label'], 'concept_stats' => $conceptStats];
    }

    // ── 2. Síntese de padrões ────────────────────────────────────────────────

    public function patterns($scopeType, $scopeId, $force = false) {
        if (!$force) {
            $cached = $this->repo->find_cached_diagnostic($scopeType, $scopeId, 'patterns', self::CACHE_MINUTES);
            if ($cached) {
                return $this->_diagnostic_response($cached);
            }
        }

        $scope = $this->_resolve_scope($scopeType, $scopeId);
        [$conceptStats] = $this->_concept_stats_with_mastery($scopeType, $scopeId, $scope['filters']);

        $result = $this->client->analyze_patterns($scope['label'], $conceptStats);
        $analysisText = $result['analysis'] ?? '';

        $this->repo->save_diagnostic($scopeType, $scopeId, 'patterns', $analysisText, null, $result['model'] ?? null, [
            'concept_stats' => $conceptStats,
        ]);

        return [
            'scope_type' => $scopeType, 'scope_id' => $scopeId, 'kind' => 'patterns',
            'diagnosis' => $analysisText, 'recommendations' => null,
            'model_used' => $result['model'] ?? null, 'generated_at' => date('c'), 'cached' => false,
        ];
    }

    // ── 3. Sugestão de relações no grafo ────────────────────────────────────

    public function suggest_relationships() {
        $nodes = $this->kg->nodes();
        $edges = $this->kg->edges();
        $conditional = $this->kg->bayesian_network(0);

        $result = $this->client->suggest_relationships($nodes, $edges, $conditional);
        $parsed = $result['parsed'] ?? null;

        if (!is_array($parsed)) {
            return ['suggestions' => [], 'raw' => $result['raw'] ?? null, 'note' => 'LLM não devolveu uma lista JSON válida'];
        }

        $validIds = array_map('intval', array_column($nodes, 'id'));
        $clean = [];
        foreach ($parsed as $s) {
            if (!isset($s['source_concept_id'], $s['target_concept_id'])) continue;
            $src = (int) $s['source_concept_id'];
            $tgt = (int) $s['target_concept_id'];
            if ($src === $tgt) continue;
            if (!in_array($src, $validIds, true) || !in_array($tgt, $validIds, true)) continue;
            $clean[] = [
                'source_concept_id' => $src,
                'target_concept_id' => $tgt,
                'relationship_type' => $s['relationship_type'] ?? 'related',
                'rationale'         => $s['rationale'] ?? null,
                'confidence'        => isset($s['confidence']) ? (float) $s['confidence'] : null,
            ];
        }

        $ids = $this->repo->save_suggestions($clean);
        return ['suggestions_created' => count($ids), 'ids' => $ids];
    }

    public function list_suggestions($status = 'pending') {
        return $this->repo->list_suggestions($status);
    }

    public function approve_suggestion($suggestionId, $reviewerId) {
        $s = $this->repo->find_suggestion($suggestionId);
        if (!$s) {
            throw new Api_exception('NOT_FOUND', 'Sugestão não encontrada', 404);
        }
        if ($s['status'] !== 'pending') {
            throw new Api_exception('CONFLICT', 'Sugestão já foi revisada', 409);
        }
        $edgeId = $this->repo->create_edge($s['source_concept_id'], $s['target_concept_id'], $s['relationship_type'], $s['confidence'] ?: 1.0);
        $this->repo->mark_suggestion_reviewed($suggestionId, 'approved', $reviewerId);
        return ['edge_id' => $edgeId];
    }

    public function reject_suggestion($suggestionId, $reviewerId) {
        $s = $this->repo->find_suggestion($suggestionId);
        if (!$s) {
            throw new Api_exception('NOT_FOUND', 'Sugestão não encontrada', 404);
        }
        if ($s['status'] !== 'pending') {
            throw new Api_exception('CONFLICT', 'Sugestão já foi revisada', 409);
        }
        $this->repo->mark_suggestion_reviewed($suggestionId, 'rejected', $reviewerId);
    }

    // ── 4. Diagnóstico + recomendações personalizadas ───────────────────────

    public function diagnostic($scopeType, $scopeId, $force = false) {
        if (!$force) {
            $cached = $this->repo->find_cached_diagnostic($scopeType, $scopeId, 'diagnostic', self::CACHE_MINUTES);
            if ($cached) {
                return $this->_diagnostic_response($cached);
            }
        }

        $scope = $this->_resolve_scope($scopeType, $scopeId);
        [$conceptStats, $scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams] =
            $this->_concept_stats_with_mastery($scopeType, $scopeId, $scope['filters']);

        // Conceito nunca praticado: o p_know do BKT é só o prior (p_l0), não um domínio medido —
        // vai como null para o Llama não tratá-lo como lacuna nem como domínio.
        $masteryVector = array_map(fn($r) => [
            'concept_id' => $r['concept_id'], 'label' => $r['label'],
            'p_know' => ($r['total_attempts'] ?? 0) > 0 ? $r['avg_p_know'] : null,
            'tentativas' => (int) ($r['total_attempts'] ?? 0),
        ], $conceptStats);

        $errorSummary = $this->analytics->error_category_breakdown($scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams);

        $result = $this->client->generate_diagnostic($scope['label'], $masteryVector, $errorSummary,
                                                     $this->_graph_kt_context($scopeType, $scopeId));
        $parsed = $result['parsed'] ?? null;
        $diagnosis = $parsed['diagnosis'] ?? ($result['raw'] ?? '');
        $recommendations = $parsed['recommendations'] ?? null;

        $this->repo->save_diagnostic($scopeType, $scopeId, 'diagnostic', $diagnosis, $recommendations, $result['model'] ?? null, [
            'mastery_vector' => $masteryVector, 'error_summary' => $errorSummary,
        ]);

        return [
            'scope_type' => $scopeType, 'scope_id' => $scopeId, 'kind' => 'diagnostic',
            'diagnosis' => $diagnosis, 'recommendations' => $recommendations,
            'model_used' => $result['model'] ?? null, 'generated_at' => date('c'), 'cached' => false,
        ];
    }

    /**
     * O que o Graph KT já calculou, para o Llama interpretar (nunca recalcular):
     * aluno → raiz provável dos erros recentes; turma/sistema → gargalos e alertas.
     */
    private function _graph_kt_context($scopeType, $scopeId): array {
        try {
            $this->CI->load->library('services/GraphKt_service', null, 'llmGraphKt');
            if ($scopeType === 'student') {
                $s = $this->CI->llmGraphKt->student_state((int) $scopeId);
                return ['raiz_dos_erros_pelo_grafo' => array_map(fn($d) => [
                    'erro_em' => $d['label'], 'erros_30_dias' => $d['erros_30d'] ?? null,
                    'conclusao' => $d['veredito'], 'caminho' => implode(' → ', $d['caminho']),
                ], $s['diagnosticos'])];
            }
            $ids = $scopeType === 'class'
                ? $this->enrollments->student_ids_in_class((int) $scopeId)
                : $this->users->active_student_ids();
            $c = $this->CI->llmGraphKt->class_state($ids);
            return [
                'gargalos_do_curriculo' => array_map(fn($g) => ['conceito' => $g['label'], 'alunos_abaixo' => $g['abaixo'] . ' de ' . $g['alunos_com_dados'],
                                                                'conceitos_que_dependem' => $g['dependentes']], array_slice($c['gargalos'], 0, 5)),
                'alertas' => array_map(fn($a) => ['tipo' => $a['tipo'], 'gravidade' => $a['gravidade'], 'conceito' => $a['label']], array_slice($c['alertas'], 0, 10)),
            ];
        } catch (\Throwable $e) {
            log_message('info', 'Diagnóstico IA sem contexto do Graph KT: ' . $e->getMessage());
            return [];
        }
    }

    private function _diagnostic_response(array $row) {
        return [
            'scope_type' => $row['scope_type'], 'scope_id' => $row['scope_id'] !== null ? (int) $row['scope_id'] : null,
            'kind' => $row['kind'], 'diagnosis' => $row['diagnosis'], 'recommendations' => $row['recommendations'],
            'model_used' => $row['model_used'], 'generated_at' => $row['generated_at'], 'cached' => true,
        ];
    }
}
