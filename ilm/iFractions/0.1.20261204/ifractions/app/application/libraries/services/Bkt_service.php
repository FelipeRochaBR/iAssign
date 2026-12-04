<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Bkt_service — Bayesian Knowledge Tracing.
 *
 * Distinto do modelo já existente em libraries/domain/bayesian_compute.php
 * (bayesian_network): aquele é P(erro em B | erro em A), estático, calculado
 * em lote por turma. Este é P(Ln) — o domínio de UM aluno em UMA habilidade —
 * atualizado a cada resposta via Teorema de Bayes com os 4 parâmetros
 * clássicos (P(L0), P(T), P(G), P(S)).
 */
class Bkt_service {

    private $CI;
    private $bktRepo;
    private $enrollments;
    private $users;
    private $knowledgeGraph;

    /** Alunos com P(L) abaixo disto num pré-requisito são considerados "não dominam" — mesmo valor de students_below_threshold em Bkt_repository::mastery_for_students(). */
    const LOCK_THRESHOLD = 0.6;

    /** Operadores globais preservados para clientes antigos do endpoint de travas. */
    const GAME_OPERATORS = ['plus', 'minus', 'equal', 'mixed'];

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->model('repositories/Bkt_repository', 'bkt');
        $this->CI->load->model('repositories/Enrollment_repository', 'bktEnrollments');
        $this->CI->load->model('repositories/User_repository', 'bktUsers');
        $this->CI->load->model('repositories/KnowledgeGraph_repository', 'bktKnowledgeGraph');
        $this->bktRepo = $this->CI->bkt;
        $this->enrollments = $this->CI->bktEnrollments;
        $this->users = $this->CI->bktUsers;
        $this->knowledgeGraph = $this->CI->bktKnowledgeGraph;
    }

    /**
     * Atualiza P(L) de $studentId em $conceptId a partir de uma nova
     * observação. $result é 'hit', 'error' ou 'timeout' (mesmo domínio de
     * game_results.result); só 'hit' conta como evidência de acerto para o
     * Bayes. Não faz nada se $conceptId for null (erro não classificável
     * para nenhum conceito do grafo).
     */
    public function update($studentId, $conceptId, string $result, $gameResultId = null) {
        if ($conceptId === null) {
            return null;
        }

        $params = $this->bktRepo->get_params($conceptId);
        if (!$params) {
            return null;
        }

        $isCorrect = ($result === 'hit');

        $existing = $this->bktRepo->get_mastery($studentId, $conceptId);
        $pBefore = $existing ? (float) $existing['p_know'] : (float) $params['p_l0'];
        $opportunities = $existing ? (int) $existing['opportunities'] + 1 : 1;

        $pT = (float) $params['p_t'];
        $pG = (float) $params['p_g'];
        $pS = (float) $params['p_s'];

        if ($isCorrect) {
            $numerator = $pBefore * (1 - $pS);
            $denominator = $numerator + (1 - $pBefore) * $pG;
        } else {
            $numerator = $pBefore * $pS;
            $denominator = $numerator + (1 - $pBefore) * (1 - $pG);
        }
        $pEvidence = $denominator > 0 ? $numerator / $denominator : $pBefore;

        $pAfter = $pEvidence + (1 - $pEvidence) * $pT;

        $this->bktRepo->upsert_mastery($studentId, $conceptId, $pAfter, $opportunities);
        $this->bktRepo->append_history($studentId, $conceptId, $gameResultId, $pBefore, $pAfter, $result);

        // Graph KT não grava nada aqui de propósito: acertar um conceito avançado
        // não atribui domínio aos pré-requisitos. As estimativas pelo grafo são
        // calculadas sob demanda em GraphKt_service, separadas deste P(L).
        return [
            'concept_id'    => (int) $conceptId,
            'p_know_before' => $pBefore,
            'p_know_after'  => $pAfter,
            'opportunities' => $opportunities,
        ];
    }

    public function get_all_params() {
        return $this->bktRepo->get_all_params();
    }

    public function get_student_mastery($studentId) {
        return $this->bktRepo->mastery_for_student($studentId);
    }

    public function assert_professor_can_view_student($professorId, $studentId) {
        if (!$this->enrollments->professor_can_view_student($professorId, $studentId)) {
            throw new Api_exception('FORBIDDEN', 'Acesso negado', 403);
        }
    }

    public function get_class_mastery($classId) {
        $studentIds = $this->enrollments->student_ids_in_class($classId);
        return [
            'student_count' => count($studentIds),
            'concepts'      => $this->bktRepo->mastery_for_students($studentIds),
        ];
    }

    public function get_system_mastery() {
        $studentIds = $this->users->active_student_ids();
        return [
            'student_count' => count($studentIds),
            'concepts'      => $this->bktRepo->mastery_for_students($studentIds),
        ];
    }

    public function get_history($studentId, $conceptId = null, $limit = 100) {
        return $this->bktRepo->history_for_student($studentId, $conceptId, $limit);
    }

    /**
     * Fecha o loop grafo+BKT -> jogo: para cada operação de cada jogo, diz
     * se está travada (algum pré-requisito no grafo com P(L) abaixo do limiar)
     * e devolve o P(L) do próprio conceito, pro
     * frontend calcular o teto de dificuldade. Usado pelo menu de
     * customização do jogo (js/menus/menu_custom.js) pra esmaecer/bloquear
     * ícones — nunca usado pra reprovar a gravação de uma tentativa em si.
     */
    public function get_game_locks($studentId): array {
        require_once APPPATH . 'libraries/domain/ErrorClassifier.php';
        $conn = $this->CI->db->conn_id;

        $labels = [];
        foreach ($this->bktRepo->mastery_for_student($studentId) as $row) {
            $labels[(int) $row['concept_id']] = $row['label'];
        }

        // Regras do Graph KT (GraphKt_service::concept_rules): só trava por lacuna
        // COMPROVADA. Antes, o prior do BKT (p_l0 < 0,6) de um pré-requisito nunca
        // praticado já travava a operação — um aluno novo via Adição travada sem
        // nenhuma evidência. E o teto de nível usava esse mesmo prior.
        if (!isset($this->CI->graphKtLocks)) {
            $this->CI->load->library('services/GraphKt_service', null, 'graphKtLocks');
        }
        $rules = $this->CI->graphKtLocks->concept_rules((int) $studentId)['conceitos'];

        $prerequisitesByTarget = [];
        foreach ($this->knowledgeGraph->edges() as $edge) {
            $prerequisitesByTarget[(int) $edge['target']][] = (int) $edge['source'];
        }

        $lockForConcept = function (int $conceptId) use ($prerequisitesByTarget, $rules, $labels) {
            $unmetPrerequisites = [];
            foreach ($prerequisitesByTarget[$conceptId] ?? [] as $preConceptId) {
                $r = $rules[(string) $preConceptId] ?? null;
                if ($r && $r['nao_atendido']) {
                    $unmetPrerequisites[] = [
                        'concept_id' => $preConceptId,
                        'label'      => $labels[$preConceptId] ?? null,
                        'p_know'     => $r['dominio'] ?? $r['estimativa'],
                    ];
                }
            }
            $own = $rules[(string) $conceptId] ?? null;
            return [
                'concept_id'          => $conceptId,
                'label'               => $labels[$conceptId] ?? null,
                // Só domínio MEDIDO define o teto de nível no menu do jogo; sem medida, sem teto.
                'p_know'              => $own ? $own['dominio'] : null,
                'locked'              => !empty($unmetPrerequisites),
                'unmet_prerequisites' => $unmetPrerequisites,
            ];
        };

        // Compatibilidade com consumidores antigos que só conhecem operações globais.
        $operations = [];
        foreach (self::GAME_OPERATORS as $operator) {
            $conceptId = ec_map_concept_id($conn, '', $operator);
            if ($conceptId !== null) {
                $operations[$operator] = $lockForConcept($conceptId);
            }
        }

        // Os jogos novos reutilizam operadores (por exemplo, "mixed") com outro
        // significado; as travas são sempre específicas ao jogo selecionado.
        // Etapas: o menu só libera o nível que as regras de progressão permitem (GraphKt_service::stage_caps)
        $stageCaps = $this->CI->graphKtLocks->stage_caps((int) $studentId);
        $games = [];
        foreach (EC_GAME_CONCEPT_LABELS as $gameName => $gameOperations) {
            foreach ($gameOperations as $operator => $_) {
                $conceptId = ec_map_concept_id($conn, $gameName, $operator);
                if ($conceptId !== null) {
                    $games[$gameName][$operator] = $lockForConcept($conceptId) + ['stage_cap' => $stageCaps[$gameName . '|' . $operator] ?? null];
                }
            }
        }

        return ['operations' => $operations, 'games' => $games];
    }
}
