<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/domain/ErrorClassifier.php';
require_once APPPATH . 'libraries/domain/db_helpers.php';
require_once APPPATH . 'libraries/domain/concept_stats.php';
require_once APPPATH . 'libraries/domain/bayesian_compute.php';

/**
 * admin/Analytics — porta php/admin/api/analytics.php (escopo global, sem
 * restrição de dono — igual ao professor/Analytics.php, mais o recálculo
 * da rede bayesiana para todas as turmas).
 */
class Analytics extends Auth_Controller {

    private $conn;
    private $role;

    public function __construct() {
        parent::__construct();
        // Diretor pedagógico vê a análise global (só leitura — ver bayesian_recompute()).
        $auth = $this->require_authentication_api(IFR_SUPERVISOR_ROLES);
        $this->role = $auth['role'];
        $this->conn = $this->db->conn_id;
    }

    private function build_scope_filter($classId, $schoolYear, $semester, $studentId, $professorId) {
        $conditions = ['1=1'];
        $types = '';
        $params = [];

        if ($classId > 0) { $conditions[] = 'c.id = ?'; $types .= 'i'; $params[] = $classId; }
        if ($schoolYear !== '') { $conditions[] = 'c.school_year = ?'; $types .= 's'; $params[] = $schoolYear; }
        if ($semester > 0) { $conditions[] = 'c.semester = ?'; $types .= 'i'; $params[] = $semester; }
        if ($studentId > 0) { $conditions[] = 'u.id = ?'; $types .= 'i'; $params[] = $studentId; }
        if ($professorId > 0) { $conditions[] = 'c.professor_id = ?'; $types .= 'i'; $params[] = $professorId; }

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

    private function filter_inputs() {
        return [
            (int) $this->input->get('class_id'),
            trim((string) $this->input->get('school_year')),
            (int) $this->input->get('semester'),
            (int) $this->input->get('student_id'),
            trim((string) $this->input->get('game_name')),
            trim((string) $this->input->get('operator')),
            (int) $this->input->get('professor_id'),
        ];
    }

    public function filters() {
        $classes = $this->conn->query(
            "SELECT c.id, c.name, c.school_year, c.semester, u.full_name AS professor_name
             FROM classes c JOIN users u ON u.id = c.professor_id
             WHERE c.is_active = 1
             ORDER BY c.school_year DESC, c.semester, c.name"
        )->fetch_all(MYSQLI_ASSOC);

        $years = array_column(
            $this->conn->query("SELECT DISTINCT school_year FROM classes WHERE school_year IS NOT NULL ORDER BY school_year DESC")->fetch_all(MYSQLI_ASSOC),
            'school_year'
        );

        $students = $this->conn->query(
            "SELECT DISTINCT u.id, u.full_name FROM users u
             INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1
             ORDER BY u.full_name"
        )->fetch_all(MYSQLI_ASSOC);

        $professors = $this->conn->query(
            "SELECT id, full_name FROM users WHERE role = 'professor' AND is_active = 1 ORDER BY full_name"
        )->fetch_all(MYSQLI_ASSOC);

        $games = array_column(
            $this->conn->query("SELECT DISTINCT game_name FROM game_results ORDER BY game_name")->fetch_all(MYSQLI_ASSOC),
            'game_name'
        );

        $operators = array_column(
            $this->conn->query("SELECT DISTINCT operator FROM game_results ORDER BY operator")->fetch_all(MYSQLI_ASSOC),
            'operator'
        );

        $this->send_json(true, 'Filtros carregados', [
            'classes'      => $classes,
            'school_years' => $years,
            'students'     => $students,
            'professors'   => $professors,
            'game_names'   => $games,
            'operators'    => $operators,
        ]);
    }

    public function class_errors() {
        [$classId, $schoolYear, $semester, $studentId, $gameName, $operator, $professorId] = $this->filter_inputs();
        [$scopeSql, $scopeTypes, $scopeParams] = $this->build_scope_filter($classId, $schoolYear, $semester, $studentId, $professorId);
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
        $this->send_json(true, 'Erros carregados', $rows);
    }

    public function student_errors() {
        [$classId, $schoolYear, $semester, $studentId, $gameName, $operator, $professorId] = $this->filter_inputs();
        [$scopeSql, $scopeTypes, $scopeParams] = $this->build_scope_filter($classId, $schoolYear, $semester, $studentId, $professorId);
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
        [$classId, $schoolYear, $semester, $studentId, $gameName, $operator, $professorId] = $this->filter_inputs();
        [$scopeSql, $scopeTypes, $scopeParams] = $this->build_scope_filter($classId, $schoolYear, $semester, $studentId, $professorId);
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
        [$classId, $schoolYear, $semester, $studentId, $gameName, $operator, $professorId] = $this->filter_inputs();
        [$scopeSql, $scopeTypes, $scopeParams] = $this->build_scope_filter($classId, $schoolYear, $semester, $studentId, $professorId);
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
        [$classId, $schoolYear, $semester, $studentId, $gameName, $operator, $professorId] = $this->filter_inputs();
        [$scopeSql, $scopeTypes, $scopeParams] = $this->build_scope_filter($classId, $schoolYear, $semester, $studentId, $professorId);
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

    public function bayesian_recompute() {
        if (!in_array($this->role, IFR_ADMIN_ROLES, true)) {
            $this->send_json(false, 'Apenas administradores podem recalcular a rede bayesiana', null, 403);
        }
        if ($this->input->method() !== 'post') {
            $this->send_json(false, 'Ação não permitida', null, 405);
        }

        $classes = $this->conn->query("SELECT id, name FROM classes WHERE is_active = 1")->fetch_all(MYSQLI_ASSOC);
        $totalComputed = 0;
        $totalSkipped = 0;
        $perClass = [];

        foreach ($classes as $class) {
            $result = compute_bayesian_network_for_class($this->conn, (int) $class['id']);
            $totalComputed += $result['pairs_computed'];
            $totalSkipped += $result['pairs_skipped'];
            $perClass[] = ['class_id' => (int) $class['id'], 'class_name' => $class['name']] + $result;
        }

        $this->send_json(true, 'Rede bayesiana recalculada', [
            'classes_processed' => count($classes),
            'pairs_computed'    => $totalComputed,
            'pairs_skipped'     => $totalSkipped,
            'per_class'         => $perClass,
        ]);
    }
}
