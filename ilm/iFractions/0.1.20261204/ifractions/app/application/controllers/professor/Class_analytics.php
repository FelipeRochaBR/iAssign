<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * professor/Class_analytics — porta php/professor/api/class-analytics.php.
 */
class Class_analytics extends Auth_Controller {

    private $professor_id;

    public function __construct() {
        parent::__construct();
        $auth = $this->require_authentication_api('professor');
        $this->professor_id = (int) $auth['user_id'];
    }

    public function index() {
        $conn = $this->db->conn_id;
        $class_id = (int) $this->input->get('class_id');

        $verify_stmt = $conn->prepare("SELECT professor_id FROM classes WHERE id = ?");
        $verify_stmt->bind_param('i', $class_id);
        $verify_stmt->execute();
        $verify_result = $verify_stmt->get_result();
        if ($verify_result->num_rows === 0 || (int) $verify_result->fetch_assoc()['professor_id'] !== $this->professor_id) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }

        $analytics = [];

        $stats_stmt = $conn->prepare(
            "SELECT
                COUNT(DISTINCT gr.student_id) as total_students,
                COUNT(*) as total_exercises,
                SUM(CASE WHEN gr.result = 'hit' THEN 1 ELSE 0 END) as total_hits,
                SUM(CASE WHEN gr.result = 'error' THEN 1 ELSE 0 END) as total_errors,
                AVG(CASE WHEN gr.result = 'hit' THEN 100 ELSE 0 END) as avg_success_rate
                FROM game_results gr
                WHERE gr.class_id = ?"
        );
        $stats_stmt->bind_param('i', $class_id);
        $stats_stmt->execute();
        $analytics['class_stats'] = $stats_stmt->get_result()->fetch_assoc();

        $perf_stmt = $conn->prepare(
            "SELECT
                u.id, u.full_name,
                COUNT(*) as exercises,
                SUM(CASE WHEN gr.result = 'hit' THEN 1 ELSE 0 END) as hits,
                ROUND(SUM(CASE WHEN gr.result = 'hit' THEN 100 ELSE 0 END) / COUNT(*), 2) as success_rate
                FROM users u
                JOIN game_results gr ON u.id = gr.student_id
                WHERE gr.class_id = ?
                GROUP BY u.id
                ORDER BY success_rate DESC"
        );
        $perf_stmt->bind_param('i', $class_id);
        $perf_stmt->execute();
        $analytics['student_performance'] = $perf_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $errors_stmt = $conn->prepare(
            "SELECT
                ep.error_type, kgn.label as concept, COUNT(*) as count
                FROM error_patterns ep
                LEFT JOIN knowledge_graph_nodes kgn ON ep.concept_id = kgn.id
                JOIN game_results gr ON ep.game_result_id = gr.id
                WHERE gr.class_id = ?
                GROUP BY ep.error_type, kgn.label
                ORDER BY count DESC
                LIMIT 10"
        );
        $errors_stmt->bind_param('i', $class_id);
        $errors_stmt->execute();
        $analytics['common_errors'] = $errors_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

        $this->send_json(true, 'Analytics carregados', $analytics);
    }
}
