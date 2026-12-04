<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/domain/ErrorClassifier.php';
require_once APPPATH . 'libraries/domain/db_helpers.php';
require_once APPPATH . 'libraries/domain/concept_stats.php';
require_once APPPATH . 'libraries/domain/bayesian_compute.php';

/**
 * Analytics_repository — acesso a dados puro para as análises de erro
 * (turma/global). Reaproveita as funções já existentes e testadas em php/
 * (mysqli puro) em vez de duplicar a lógica de filtros dinâmicos em Query
 * Builder — essas queries têm muitos filtros opcionais combinados.
 */
class Analytics_repository extends CI_Model {

    private function conn() {
        return $this->db->conn_id;
    }

    public function build_scope_filter($professorId, $classId, $schoolYear, $semester, $studentId) {
        $conditions = $professorId > 0 ? ['c.professor_id = ?'] : ['1=1'];
        $types = $professorId > 0 ? 'i' : '';
        $params = $professorId > 0 ? [$professorId] : [];

        if ($classId > 0) { $conditions[] = 'c.id = ?'; $types .= 'i'; $params[] = $classId; }
        if ($schoolYear !== '') { $conditions[] = 'c.school_year = ?'; $types .= 's'; $params[] = $schoolYear; }
        if ($semester > 0) { $conditions[] = 'c.semester = ?'; $types .= 'i'; $params[] = $semester; }
        if ($studentId > 0) { $conditions[] = 'u.id = ?'; $types .= 'i'; $params[] = $studentId; }

        return [implode(' AND ', $conditions), $types, $params];
    }

    public function build_game_filter($gameName, $operator) {
        $conditions = ['1=1'];
        $types = '';
        $params = [];
        if ($gameName !== '') { $conditions[] = 'gr.game_name = ?'; $types .= 's'; $params[] = $gameName; }
        if ($operator !== '') { $conditions[] = 'gr.operator = ?'; $types .= 's'; $params[] = $operator; }
        return [implode(' AND ', $conditions), $types, $params];
    }

    public function concept_stats($scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams, $groupByDifficulty = false) {
        return compute_concept_stats($this->conn(), $scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams, $groupByDifficulty);
    }

    public function student_errors($scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams) {
        $query = "SELECT u.id AS student_id, u.full_name,
                         COALESCE(err.total_errors, 0) AS total_errors,
                         COALESCE(att.total_attempts, 0) AS total_attempts
                  FROM users u
                  INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1
                  INNER JOIN classes c ON c.id = en.class_id
                  LEFT JOIN (
                      SELECT gr.student_id, COUNT(DISTINCT ep.id) AS total_errors
                      FROM error_patterns ep INNER JOIN game_results gr ON gr.id = ep.game_result_id
                      WHERE $gameSql GROUP BY gr.student_id
                  ) err ON err.student_id = u.id
                  LEFT JOIN (
                      SELECT gr.student_id, COUNT(*) AS total_attempts
                      FROM game_results gr WHERE $gameSql GROUP BY gr.student_id
                  ) att ON att.student_id = u.id
                  WHERE $scopeSql
                  GROUP BY u.id ORDER BY total_errors DESC";
        $types = $gameTypes . $gameTypes . $scopeTypes;
        $params = array_merge($gameParams, $gameParams, $scopeParams);
        return db_query($this->conn(), $query, $types, $params)->fetch_all(MYSQLI_ASSOC);
    }

    public function repeated_errors($scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams) {
        $query = "SELECT u.id AS student_id, u.full_name, gr.game_name, gr.operator, gr.game_difficulty,
                         COUNT(*) AS error_count
                  FROM error_patterns ep
                  INNER JOIN game_results gr ON gr.id = ep.game_result_id
                  INNER JOIN users u ON u.id = gr.student_id
                  INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1
                  INNER JOIN classes c ON c.id = en.class_id
                  WHERE $scopeSql AND $gameSql
                  GROUP BY u.id, gr.game_name, gr.operator, gr.game_difficulty
                  HAVING COUNT(*) > 1 ORDER BY error_count DESC LIMIT 50";
        $types = $scopeTypes . $gameTypes;
        $params = array_merge($scopeParams, $gameParams);
        return db_query($this->conn(), $query, $types, $params)->fetch_all(MYSQLI_ASSOC);
    }

    public function error_category_breakdown($scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams) {
        $query = "SELECT kgn.id AS concept_id, kgn.label AS concept_label,
                         ep.error_category, ep.error_type, COUNT(*) AS frequency
                  FROM error_patterns ep
                  INNER JOIN game_results gr ON gr.id = ep.game_result_id
                  INNER JOIN users u ON u.id = gr.student_id
                  INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1
                  INNER JOIN classes c ON c.id = en.class_id
                  LEFT JOIN knowledge_graph_nodes kgn ON kgn.id = ep.concept_id
                  WHERE $scopeSql AND $gameSql
                  GROUP BY kgn.id, ep.error_category, ep.error_type
                  ORDER BY frequency DESC LIMIT 50";
        $types = $scopeTypes . $gameTypes;
        $params = array_merge($scopeParams, $gameParams);
        return db_query($this->conn(), $query, $types, $params)->fetch_all(MYSQLI_ASSOC);
    }

    public function class_stats($classId) {
        $conn = $this->conn();
        $stmt = $conn->prepare(
            "SELECT COUNT(DISTINCT gr.student_id) as total_students, COUNT(*) as total_exercises,
                    SUM(CASE WHEN gr.result = 'hit' THEN 1 ELSE 0 END) as total_hits,
                    SUM(CASE WHEN gr.result = 'error' THEN 1 ELSE 0 END) as total_errors,
                    AVG(CASE WHEN gr.result = 'hit' THEN 100 ELSE 0 END) as avg_success_rate
             FROM game_results gr WHERE gr.class_id = ?"
        );
        $stmt->bind_param('i', $classId);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc();
    }

    public function bayesian_recompute_all_classes() {
        $conn = $this->conn();
        $classes = $conn->query("SELECT id, name FROM classes WHERE is_active = 1")->fetch_all(MYSQLI_ASSOC);
        $totalComputed = 0;
        $totalSkipped = 0;
        $perClass = [];
        foreach ($classes as $class) {
            $result = compute_bayesian_network_for_class($conn, (int) $class['id']);
            $totalComputed += $result['pairs_computed'];
            $totalSkipped += $result['pairs_skipped'];
            $perClass[] = ['class_id' => (int) $class['id'], 'class_name' => $class['name']] + $result;
        }
        return [
            'classes_processed' => count($classes),
            'pairs_computed'    => $totalComputed,
            'pairs_skipped'     => $totalSkipped,
            'per_class'         => $perClass,
        ];
    }
}
