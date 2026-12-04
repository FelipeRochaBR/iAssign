<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';
require_once APPPATH . 'libraries/domain/ErrorClassifier.php';

/**
 * api/Knowledge_graph — porta php/api/knowledge-graph.php.
 */
class Knowledge_graph extends Auth_Controller {

    private $conn;

    public function __construct() {
        parent::__construct();
        $this->require_authentication_api();
        $this->conn = $this->db->conn_id;
        $this->load->library('services/Bkt_service', null, 'bktService');
        $this->load->library('services/LlmAnalysis_service', null, 'llmService');
        $this->load->library('services/Class_service', null, 'classService');
    }

    /**
     * P(L) do aluno logado em todos os conceitos — ou de outro aluno/turma,
     * para professor (dono da turma) / admin. Mesma checagem de posse de
     * Bkt.php (api/v1), reaproveitada aqui via Bkt_service.
     */
    public function bkt_student() {
        $user = $this->check_authentication();
        $role = $user['role'];
        $studentId = (int) ($this->input->get('student_id') ?: $user['user_id']);

        if ($role === 'student' && $studentId !== (int) $user['user_id']) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        if ($role === 'professor') {
            try {
                $this->bktService->assert_professor_can_view_student((int) $user['user_id'], $studentId);
            } catch (Api_exception $e) {
                $this->send_json(false, $e->getMessage(), null, $e->httpStatus);
            }
        }

        $this->send_json(true, 'Domínio BKT carregado', $this->bktService->get_student_mastery($studentId));
    }

    public function bkt_class() {
        $user = $this->check_authentication(array_merge(['professor'], IFR_SUPERVISOR_ROLES));
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        $classId = (int) $this->input->get('class_id');
        if ($classId <= 0) {
            $this->send_json(false, 'class_id é obrigatório', null, 422);
        }
        if ($user['role'] === 'professor') {
            try {
                $this->classService->assert_owner($classId, (int) $user['user_id']);
            } catch (Api_exception $e) {
                $this->send_json(false, $e->getMessage(), null, $e->httpStatus);
            }
        }
        $this->send_json(true, 'Domínio BKT da turma carregado', $this->bktService->get_class_mastery($classId));
    }

    /**
     * Diagnóstico + recomendações via LLM (sob demanda, cacheado). scope_type=
     * student (padrão, o próprio aluno) | class (professor/admin) | system (admin).
     */
    public function diagnostic() {
        $user = $this->check_authentication();
        if (!$user) {
            $this->send_json(false, 'Não autenticado', null, 401);
        }
        $this->release_session_lock(); // o Llama pode levar minutos
        $role = $user['role'];
        $scopeType = $this->input->get('scope_type') ?: 'student';
        $force = $this->input->get('force') === 'true';

        try {
            if ($scopeType === 'system') {
                if (!in_array($role, IFR_SUPERVISOR_ROLES, true)) $this->send_json(false, 'Acesso negado', null, 403);
                $result = $this->llmService->diagnostic('system', null, $force);
            } elseif ($scopeType === 'class') {
                if ($role === 'student') $this->send_json(false, 'Acesso negado', null, 403);
                $classId = (int) $this->input->get('scope_id');
                if ($classId <= 0) $this->send_json(false, 'scope_id (class_id) é obrigatório', null, 422);
                $this->llmService->assert_can_view_class($role, (int) $user['user_id'], $classId);
                $result = $this->llmService->diagnostic('class', $classId, $force);
            } else {
                $studentId = (int) ($this->input->get('scope_id') ?: $user['user_id']);
                $this->llmService->assert_can_view_student($role, (int) $user['user_id'], $studentId);
                $result = $this->llmService->diagnostic('student', $studentId, $force);
            }
            $this->send_json(true, 'Diagnóstico gerado', $result);
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), ['code' => $e->code], $e->httpStatus);
        } catch (\Throwable $e) {
            log_message('error', 'Diagnóstico IA falhou: ' . $e->getMessage());
            $this->send_json(false, 'Não foi possível gerar o diagnóstico com o Llama: ' . $e->getMessage(), null, 500);
        }
    }

    /** Fila de sugestões de relação do grafo (LLM) — listar/gerar/aprovar/rejeitar, admin only. */
    public function relationship_suggestions() {
        if (!$this->check_authentication(['admin', 'super_admin'])) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        try {
            if ($this->input->method(true) === 'POST') {
                $this->send_json(true, 'Sugestões geradas', $this->llmService->suggest_relationships());
            }
            $status = $this->input->get('status') ?: 'pending';
            $status = in_array($status, ['pending', 'approved', 'rejected'], true) ? $status : 'pending';
            $this->send_json(true, 'Sugestões carregadas', $this->llmService->list_suggestions($status));
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), null, $e->httpStatus);
        }
    }

    public function approve_suggestion() {
        $user = $this->check_authentication(['admin', 'super_admin']);
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        $id = (int) $this->input->get('id');
        try {
            $this->send_json(true, 'Sugestão aprovada', $this->llmService->approve_suggestion($id, (int) $user['user_id']));
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), null, $e->httpStatus);
        }
    }

    public function reject_suggestion() {
        $user = $this->check_authentication(['admin', 'super_admin']);
        if (!$user) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        $id = (int) $this->input->get('id');
        try {
            $this->llmService->reject_suggestion($id, (int) $user['user_id']);
            $this->send_json(true, 'Sugestão rejeitada');
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), null, $e->httpStatus);
        }
    }

    public function graph() {
        $nodes = $this->conn->query(
            "SELECT id, label, description, concept_type, level
             FROM knowledge_graph_nodes WHERE is_active = 1 ORDER BY level, id"
        )->fetch_all(MYSQLI_ASSOC);

        $edges = $this->conn->query(
            "SELECT source_node_id AS source, target_node_id AS target,
                    relationship_type, weight
             FROM knowledge_graph_edges"
        )->fetch_all(MYSQLI_ASSOC);

        $this->send_json(true, 'Grafo carregado', ['nodes' => $nodes, 'edges' => $edges]);
    }

    /**
     * GET ?concept_id= — camada "Materiais" do grafo: materiais didáticos (e páginas) em que o conceito é explicado,
     * ligados pelo RAG (ia_knowledge_chunks.concept_id). Cada página abre o PDF (#page=N) e traz o tipo do trecho
     * (definição, exemplo, exercício…).
     */
    public function materials() {
        $conceptId = (int) $this->input->get('concept_id');
        if ($conceptId <= 0) $this->send_json(false, 'concept_id obrigatório', null, 422);
        $rows = $this->db->query(
            "SELECT m.id, m.title, m.language, m.file_path, k.page_number, k.chunk_type
               FROM ia_knowledge_chunks k JOIN didactic_materials m ON m.id = k.material_id
              WHERE k.concept_id = ? AND m.indexing_status = 'indexed'
              ORDER BY (m.language = 'pt') DESC, FIELD(k.chunk_type, 'definition', 'worked_example', 'rule', 'exercise', 'figure', 'text'), m.id, k.page_number",
            [$conceptId])->result_array();
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            if (!isset($out[$id])) {
                $out[$id] = ['id' => $id, 'title' => $r['title'], 'language' => $r['language'], 'url' => static_url($r['file_path']), 'pages' => [], 'chunks' => 0];
            }
            $out[$id]['chunks']++;
            $n = (int) $r['page_number'];
            if (count($out[$id]['pages']) < 6 && !isset($out[$id]['pages'][$n])) {
                $out[$id]['pages'][$n] = ['n' => $n, 'type' => $r['chunk_type'], 'url' => static_url($r['file_path']) . '#page=' . $n];
            }
        }
        foreach ($out as &$m) { $m['pages'] = array_values($m['pages']); }
        unset($m);
        usort($out, function ($a, $b) { return $b['chunks'] <=> $a['chunks']; });
        $this->send_json(true, 'Materiais do conceito', ['concept_id' => $conceptId, 'materials' => array_slice($out, 0, 5)]);
    }

    public function student_stats() {
        $user = $this->check_authentication();
        $student_id = (int) ($user['user_id'] ?? 0);

        $stmt = $this->conn->prepare(
            "SELECT operator, game_name,
                    SUM(result = 'hit')   AS hits,
                    SUM(result = 'error') AS errors,
                    COUNT(*)              AS total
             FROM game_results
             WHERE student_id = ?
             GROUP BY operator, game_name"
        );
        $stmt->bind_param("i", $student_id);
        $stmt->execute();
        $raw_stats = $stmt->get_result();

        $concept_errors = [];
        while ($row = $raw_stats->fetch_assoc()) {
            $op     = $row['operator'];
            $hits   = (int) $row['hits'];
            $errors = (int) $row['errors'];
            $total  = (int) $row['total'];
            $labels = ec_concept_labels_for_game($row['game_name'], $op);
            foreach ($labels as $label) {
                if (!isset($concept_errors[$label])) {
                    $concept_errors[$label] = ['hits' => 0, 'errors' => 0, 'total' => 0];
                }
                $concept_errors[$label]['hits']   += $hits;
                $concept_errors[$label]['errors'] += $errors;
                $concept_errors[$label]['total']  += $total;
            }
        }

        $nodes_result = $this->conn->query(
            "SELECT id, label, concept_type, level
             FROM knowledge_graph_nodes WHERE is_active = 1"
        );
        $nodes = [];
        while ($row = $nodes_result->fetch_assoc()) {
            $label = $row['label'];
            $stats = $concept_errors[$label] ?? ['hits' => 0, 'errors' => 0, 'total' => 0];
            $row['hits']       = $stats['hits'];
            $row['errors']     = $stats['errors'];
            $row['total']      = $stats['total'];
            $row['error_rate'] = $stats['total'] > 0
                ? round($stats['errors'] / $stats['total'] * 100, 1)
                : null;
            $nodes[] = $row;
        }

        $this->send_json(true, 'Stats carregados', ['nodes' => $nodes]);
    }

    /**
     * Dados por TURMA só para quem tem direito a eles: direção/admin (todas), professor (turma que ele leciona), aluno (turma em que está
     * matriculado). Antes, qualquer usuário autenticado lia as estatísticas de erro de QUALQUER turma pelo class_id (OWASP A01).
     */
    private function _assert_class_scope(int $classId): void {
        $user = $this->check_authentication();
        if (!$user) $this->send_json(false, 'Não autenticado', null, 401);
        $role = $user['role'];
        if (in_array($role, IFR_SUPERVISOR_ROLES, true)) return;
        try {
            if ($classId <= 0) throw new Api_exception('FORBIDDEN', 'Acesso negado', 403);
            if ($role === 'professor') $this->classService->assert_owner($classId, (int) $user['user_id']);
            elseif ($role === 'student') $this->classService->assert_student_member($classId, (int) $user['user_id']);
            else throw new Api_exception('FORBIDDEN', 'Acesso negado', 403);
        } catch (Api_exception $e) {
            $this->load->library('security_audit');
            $this->security_audit->log('acesso_negado_turma', 'warning', ['class_id' => $classId], (int) $user['user_id'], $role);
            $this->send_json(false, $e->getMessage(), null, $e->httpStatus);
        }
    }

    public function error_graph() {
        $class_id = (int) $this->input->get('class_id');
        $this->_assert_class_scope($class_id);
        if ($class_id <= 0) {
            $this->send_json(false, 'Ação não permitida', null, 405);
        }

        $stmt = $this->conn->prepare(
            "SELECT kgn.id, kgn.label,
                    COUNT(ep.id) AS error_count,
                    SUM(CASE WHEN gr.result = 'error' THEN 1 ELSE 0 END) AS total_errors
             FROM knowledge_graph_nodes kgn
             LEFT JOIN error_patterns ep ON kgn.id = ep.concept_id
             LEFT JOIN game_results gr   ON ep.game_result_id = gr.id
             WHERE gr.class_id = ? OR ep.id IS NULL
             GROUP BY kgn.id
             ORDER BY error_count DESC"
        );
        $stmt->bind_param("i", $class_id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $this->send_json(true, 'Grafo de erros carregado', $rows);
    }

    public function bayesian() {
        $class_id = (int) $this->input->get('class_id');
        $this->_assert_class_scope($class_id);
        $where = $class_id > 0 ? 'WHERE bn.class_id = ?' : '';
        $query = "SELECT
                      bn.concept_id,
                      bn.dependency_concept_id,
                      kgn.label  AS concept_label,
                      kgn2.label AS dependency_label,
                      bn.conditional_probability,
                      bn.sample_size
                   FROM bayesian_network bn
                   JOIN knowledge_graph_nodes kgn
                     ON bn.concept_id = kgn.id
                   LEFT JOIN knowledge_graph_nodes kgn2
                     ON bn.dependency_concept_id = kgn2.id
                   $where
                   ORDER BY bn.conditional_probability DESC";

        if ($class_id > 0) {
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param("i", $class_id);
            $stmt->execute();
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        } else {
            $rows = $this->conn->query($query)->fetch_all(MYSQLI_ASSOC);
        }

        $this->send_json(true, 'Rede Bayesiana carregada', $rows);
    }
}
