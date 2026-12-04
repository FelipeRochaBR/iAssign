<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/domain/ExerciseReconstructor.php';
require_once APPPATH . 'libraries/domain/ErrorClassifier.php';

class Wrong_exercises extends Auth_Controller {
    public function index() {
        $student = $this->require_authentication_api('student');
        $student_id = (int) $student['user_id'];
        $limit = (int) ($this->input->get('limit') ?: 10);

        $conn = $this->db->conn_id;
        $placeholders = implode(',', array_fill(0, count(EC_SUPPORTED_GAMES), '?'));
        $query = "SELECT gr.id, gr.game_name, gr.operator, gr.game_mode, gr.game_difficulty,
                         gr.result, gr.details, gr.created_at,
                         ep.id AS error_pattern_id, ep.concept_id, ep.error_category, kgn.label AS concept_label
                  FROM game_results gr
                  LEFT JOIN error_patterns ep ON ep.game_result_id = gr.id
                  LEFT JOIN knowledge_graph_nodes kgn ON kgn.id = ep.concept_id
                  WHERE gr.student_id = ?
                    AND gr.result IN ('error', 'timeout')
                    AND gr.game_name IN ($placeholders)
                  ORDER BY gr.created_at DESC
                  LIMIT ?";

        $types = 'i' . str_repeat('s', count(EC_SUPPORTED_GAMES)) . 'i';
        $params = array_merge([$student_id], EC_SUPPORTED_GAMES, [$limit]);

        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        $rows = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $errorStats = $this->error_stats_by_game($conn, $student_id);

        $exercises = [];
        foreach ($rows as $row) {
            $stats = isset($errorStats[$row['game_name']]) ? $errorStats[$row['game_name']] : null;
            $exercises[] = [
                'id'               => (int) $row['id'],
                'game_name'        => $row['game_name'],
                'operator'         => $row['operator'],
                'game_difficulty'  => (int) $row['game_difficulty'],
                'result'           => $row['result'],
                'created_at'       => $row['created_at'],
                'description'      => er_describe($row),
                'concept_label'    => $row['concept_label'],
                'error_category'   => $row['error_category'],
                'total_attempts'   => $stats ? $stats['total'] : 0,
                'total_errors'     => $stats ? $stats['errors'] : 0,
                'error_rate'       => $stats ? $stats['rate'] : null,
                'recovery_status'  => $row['error_pattern_id'] !== null
                    ? $this->latest_recovery_status($conn, (int) $row['error_pattern_id'])
                    : null,
            ];
        }

        $this->send_json(true, 'Exercícios para revisar carregados', $exercises);
    }

    /**
     * Percentagem de erros (error + timeout) sobre o total de tentativas do aluno,
     * agrupada por jogo. Retorna [game_name => ['total', 'errors', 'rate']].
     */
    private function error_stats_by_game($conn, $studentId) {
        $stmt = $conn->prepare(
            "SELECT game_name,
                    COUNT(*) AS total,
                    SUM(CASE WHEN result IN ('error', 'timeout') THEN 1 ELSE 0 END) AS errors
             FROM game_results
             WHERE student_id = ?
             GROUP BY game_name"
        );
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $res = $stmt->get_result();

        $stats = [];
        while ($r = $res->fetch_assoc()) {
            $total  = (int) $r['total'];
            $errors = (int) $r['errors'];
            $stats[$r['game_name']] = [
                'total'  => $total,
                'errors' => $errors,
                'rate'   => $total > 0 ? round($errors * 100 / $total, 1) : 0,
            ];
        }
        $stmt->close();
        return $stats;
    }

    /** Espelha ErrorRecoveryAttempt_repository::latest_status_by_error_pattern() em mysqli puro. */
    private function latest_recovery_status($conn, $errorPatternId) {
        $stmt = $conn->prepare(
            "SELECT status FROM error_recovery_attempts WHERE error_pattern_id = ? ORDER BY created_at DESC LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $errorPatternId);
        $stmt->execute();
        $stmt->bind_result($status);
        $found = $stmt->fetch();
        $stmt->close();
        return $found ? $status : null;
    }
}
