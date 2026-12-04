<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Reaproveita as funções puras já existentes e testadas em php/ (sem duplicar
// lógica): recebem um mysqli $conn, que aqui é o $this->db->conn_id do CI3.
require_once APPPATH . 'libraries/domain/ErrorClassifier.php';
require_once APPPATH . 'libraries/domain/db_helpers.php';
require_once APPPATH . 'libraries/domain/concept_stats.php';

/**
 * professor/Analytics — porta php/professor/api/analytics.php.
 */
class Analytics extends Auth_Controller {

    private $professor_id;
    private $conn;

    public function __construct() {
        parent::__construct();
        $auth = $this->require_authentication_api('professor');
        $this->professor_id = (int) $auth['user_id'];
        $this->conn = $this->db->conn_id;
    }

    private function build_scope_filter($classId, $schoolYear, $semester, $studentId) {
        $conditions = ['c.professor_id = ?'];
        $types = 'i';
        $params = [$this->professor_id];

        if ($classId > 0) { $conditions[] = 'c.id = ?'; $types .= 'i'; $params[] = $classId; }
        if ($schoolYear !== '') { $conditions[] = 'c.school_year = ?'; $types .= 's'; $params[] = $schoolYear; }
        if ($semester > 0) { $conditions[] = 'c.semester = ?'; $types .= 'i'; $params[] = $semester; }
        if ($studentId > 0) { $conditions[] = 'u.id = ?'; $types .= 'i'; $params[] = $studentId; }

        return [implode(' AND ', $conditions), $types, $params];
    }

    private function build_game_filter($gameName, $operator) {
        $conditions = ['1=1'];
        $types = '';
        $params = [];

        if ($gameName !== '') { $conditions[] = 'gr.game_name = ?'; $types .= 's'; $params[] = $gameName; }
        if ($operator !== '') { $conditions[] = 'gr.operator = ?'; $types .= 's'; $params[] = $operator; }

        return [implode(' AND ', $conditions), $types, $params];
    }

    public function filters() {
        $classes_stmt = $this->conn->prepare(
            "SELECT id, name, school_year, semester FROM classes
             WHERE professor_id = ? AND is_active = 1
             ORDER BY school_year DESC, semester, name"
        );
        $classes_stmt->bind_param('i', $this->professor_id);
        $classes_stmt->execute();
        $classes = $classes_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $classes_stmt->close();

        $years_stmt = $this->conn->prepare(
            "SELECT DISTINCT school_year FROM classes WHERE professor_id = ? AND school_year IS NOT NULL ORDER BY school_year DESC"
        );
        $years_stmt->bind_param('i', $this->professor_id);
        $years_stmt->execute();
        $years = array_column($years_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'school_year');
        $years_stmt->close();

        $students_stmt = $this->conn->prepare(
            "SELECT DISTINCT u.id, u.full_name FROM users u
             INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1
             INNER JOIN classes c ON c.id = en.class_id
             WHERE c.professor_id = ? ORDER BY u.full_name"
        );
        $students_stmt->bind_param('i', $this->professor_id);
        $students_stmt->execute();
        $students = $students_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $students_stmt->close();

        $games_stmt = $this->conn->prepare(
            "SELECT DISTINCT gr.game_name FROM game_results gr
             INNER JOIN enrollments en ON en.student_id = gr.student_id AND en.is_active = 1
             INNER JOIN classes c ON c.id = en.class_id
             WHERE c.professor_id = ? ORDER BY gr.game_name"
        );
        $games_stmt->bind_param('i', $this->professor_id);
        $games_stmt->execute();
        $games = array_column($games_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'game_name');
        $games_stmt->close();

        $operators_stmt = $this->conn->prepare(
            "SELECT DISTINCT gr.operator FROM game_results gr
             INNER JOIN enrollments en ON en.student_id = gr.student_id AND en.is_active = 1
             INNER JOIN classes c ON c.id = en.class_id
             WHERE c.professor_id = ? ORDER BY gr.operator"
        );
        $operators_stmt->bind_param('i', $this->professor_id);
        $operators_stmt->execute();
        $operators = array_column($operators_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'operator');
        $operators_stmt->close();

        $this->send_json(true, 'Filtros carregados', [
            'classes'      => $classes,
            'school_years' => $years,
            'students'     => $students,
            'game_names'   => $games,
            'operators'    => $operators,
        ]);
    }

    private function filter_inputs() {
        return [
            (int) $this->input->get('class_id'),
            trim((string) $this->input->get('school_year')),
            (int) $this->input->get('semester'),
            (int) $this->input->get('student_id'),
            trim((string) $this->input->get('game_name')),
            trim((string) $this->input->get('operator')),
        ];
    }

    public function class_errors() {
        [$classId, $schoolYear, $semester, $studentId, $gameName, $operator] = $this->filter_inputs();
        [$scopeSql, $scopeTypes, $scopeParams] = $this->build_scope_filter($classId, $schoolYear, $semester, $studentId);
        [$gameSql, $gameTypes, $gameParams] = $this->build_game_filter($gameName, $operator);

        $stats = compute_concept_stats($this->conn, $scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams);

        $nodes = $this->conn->query(
            "SELECT id, label, concept_type, level FROM knowledge_graph_nodes WHERE is_active = 1 ORDER BY level, id"
        )->fetch_all(MYSQLI_ASSOC);

        $rows = [];
        foreach ($nodes as $node) {
            $s = $stats[(int) $node['id']] ?? ['total' => 0, 'hits' => 0, 'errors' => 0, 'students_affected' => 0, 'error_rate' => null];
            $rows[] = [
                'concept_id'        => (int) $node['id'],
                'label'             => $node['label'],
                'concept_type'      => $node['concept_type'],
                'level'             => $node['level'],
                'errors'            => $s['errors'],
                'total'             => $s['total'],
                'error_rate'        => $s['error_rate'],
                'students_affected' => $s['students_affected'],
            ];
        }
        usort($rows, function ($a, $b) { return $b['errors'] <=> $a['errors']; });
        $this->send_json(true, 'Erros da turma carregados', $rows);
    }

    public function student_errors() {
        [$classId, $schoolYear, $semester, $studentId, $gameName, $operator] = $this->filter_inputs();
        [$scopeSql, $scopeTypes, $scopeParams] = $this->build_scope_filter($classId, $schoolYear, $semester, $studentId);
        [$gameSql, $gameTypes, $gameParams] = $this->build_game_filter($gameName, $operator);

        $query = "SELECT u.id AS student_id, u.full_name,
                         COALESCE(err.total_errors, 0) AS total_errors,
                         COALESCE(att.total_attempts, 0) AS total_attempts
                  FROM users u
                  INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1
                  INNER JOIN classes c ON c.id = en.class_id
                  LEFT JOIN (
                      SELECT gr.student_id, COUNT(DISTINCT ep.id) AS total_errors
                      FROM error_patterns ep
                      INNER JOIN game_results gr ON gr.id = ep.game_result_id
                      WHERE $gameSql
                      GROUP BY gr.student_id
                  ) err ON err.student_id = u.id
                  LEFT JOIN (
                      SELECT gr.student_id, COUNT(*) AS total_attempts
                      FROM game_results gr
                      WHERE $gameSql
                      GROUP BY gr.student_id
                  ) att ON att.student_id = u.id
                  WHERE $scopeSql
                  GROUP BY u.id
                  ORDER BY total_errors DESC";
        $types = $gameTypes . $gameTypes . $scopeTypes;
        $params = array_merge($gameParams, $gameParams, $scopeParams);
        $rows = db_query($this->conn, $query, $types, $params)->fetch_all(MYSQLI_ASSOC);
        $this->send_json(true, 'Erros por aluno carregados', $rows);
    }

    public function repeated_errors() {
        [$classId, $schoolYear, $semester, $studentId, $gameName, $operator] = $this->filter_inputs();
        [$scopeSql, $scopeTypes, $scopeParams] = $this->build_scope_filter($classId, $schoolYear, $semester, $studentId);
        [$gameSql, $gameTypes, $gameParams] = $this->build_game_filter($gameName, $operator);

        $query = "SELECT u.id AS student_id, u.full_name, gr.game_name, gr.operator, gr.game_difficulty,
                         COUNT(*) AS error_count
                  FROM error_patterns ep
                  INNER JOIN game_results gr ON gr.id = ep.game_result_id
                  INNER JOIN users u ON u.id = gr.student_id
                  INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1
                  INNER JOIN classes c ON c.id = en.class_id
                  WHERE $scopeSql AND $gameSql
                  GROUP BY u.id, gr.game_name, gr.operator, gr.game_difficulty
                  HAVING COUNT(*) > 1
                  ORDER BY error_count DESC
                  LIMIT 50";
        $types = $scopeTypes . $gameTypes;
        $params = array_merge($scopeParams, $gameParams);
        $rows = db_query($this->conn, $query, $types, $params)->fetch_all(MYSQLI_ASSOC);
        $this->send_json(true, 'Erros repetidos carregados', $rows);
    }

    public function performance_evolution() {
        [$classId, $schoolYear, $semester, $studentId, $gameName, $operator] = $this->filter_inputs();
        [$scopeSql, $scopeTypes, $scopeParams] = $this->build_scope_filter($classId, $schoolYear, $semester, $studentId);
        [$gameSql, $gameTypes, $gameParams] = $this->build_game_filter($gameName, $operator);

        $query = "SELECT YEAR(gr.created_at) AS year,
                         SUM(CASE WHEN gr.result = 'hit'   THEN 1 ELSE 0 END) AS hits,
                         SUM(CASE WHEN gr.result = 'error' THEN 1 ELSE 0 END) AS errors,
                         COUNT(*) AS total
                  FROM game_results gr
                  INNER JOIN users u ON u.id = gr.student_id
                  INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1
                  INNER JOIN classes c ON c.id = en.class_id
                  WHERE $scopeSql AND $gameSql
                  GROUP BY YEAR(gr.created_at)
                  ORDER BY year";
        $types = $scopeTypes . $gameTypes;
        $params = array_merge($scopeParams, $gameParams);
        $rows = db_query($this->conn, $query, $types, $params)->fetch_all(MYSQLI_ASSOC);

        $result = [];
        foreach ($rows as $row) {
            $total = (int) $row['total'];
            $hits = (int) $row['hits'];
            $errors = (int) $row['errors'];
            $result[] = [
                'year'       => (int) $row['year'],
                'hits'       => $hits,
                'errors'     => $errors,
                'total'      => $total,
                'hit_rate'   => $total > 0 ? round($hits / $total * 100, 1) : null,
                'error_rate' => $total > 0 ? round($errors / $total * 100, 1) : null,
            ];
        }
        $this->send_json(true, 'Evolução de desempenho carregada', $result);
    }

    public function knowledge_graph() {
        [$classId, $schoolYear, $semester, $studentId, $gameName, $operator] = $this->filter_inputs();
        [$scopeSql, $scopeTypes, $scopeParams] = $this->build_scope_filter($classId, $schoolYear, $semester, $studentId);
        [$gameSql, $gameTypes, $gameParams] = $this->build_game_filter($gameName, $operator);

        $nodes = $this->conn->query(
            "SELECT id, label, description, concept_type, level FROM knowledge_graph_nodes WHERE is_active = 1 ORDER BY level, id"
        )->fetch_all(MYSQLI_ASSOC);

        $edges = $this->conn->query(
            "SELECT source_node_id AS source, target_node_id AS target, relationship_type, weight FROM knowledge_graph_edges"
        )->fetch_all(MYSQLI_ASSOC);

        $stats = compute_concept_stats($this->conn, $scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams);

        $nodeStats = [];
        foreach ($nodes as $node) {
            $id = (int) $node['id'];
            $s = $stats[$id] ?? ['total' => 0, 'hits' => 0, 'errors' => 0, 'error_rate' => null];
            $nodeStats[] = [
                'id'         => $id,
                'hits'       => $s['hits'],
                'errors'     => $s['errors'],
                'total'      => $s['total'],
                'error_rate' => $s['error_rate'],
            ];
        }

        $this->send_json(true, 'Grafo carregado', ['nodes' => $nodes, 'edges' => $edges, 'stats' => $nodeStats]);
    }
}
