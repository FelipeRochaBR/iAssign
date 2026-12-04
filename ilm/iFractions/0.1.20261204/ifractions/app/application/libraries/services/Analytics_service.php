<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Analytics_service — análise de erros/conhecimento, escopada por professor
 * (só suas turmas) ou global (admin, professorId = 0).
 */
class Analytics_service {

    private $CI;
    private $repo;
    private $kg;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->model('repositories/Analytics_repository', 'analytics');
        $this->CI->load->model('repositories/KnowledgeGraph_repository', 'kg');
        $this->repo = $this->CI->analytics;
        $this->kg = $this->CI->kg;
    }

    public function filters($professorId) {
        $conn = $this->CI->db->conn_id;

        if ($professorId > 0) {
            $classes = $this->_query($conn, "SELECT id, name, school_year, semester FROM classes WHERE professor_id = ? AND is_active = 1 ORDER BY school_year DESC, semester, name", 'i', [$professorId]);
            $years = array_column($this->_query($conn, "SELECT DISTINCT school_year FROM classes WHERE professor_id = ? AND school_year IS NOT NULL ORDER BY school_year DESC", 'i', [$professorId]), 'school_year');
            $students = $this->_query($conn, "SELECT DISTINCT u.id, u.full_name FROM users u INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1 INNER JOIN classes c ON c.id = en.class_id WHERE c.professor_id = ? ORDER BY u.full_name", 'i', [$professorId]);
            $games = array_column($this->_query($conn, "SELECT DISTINCT gr.game_name FROM game_results gr INNER JOIN enrollments en ON en.student_id = gr.student_id AND en.is_active = 1 INNER JOIN classes c ON c.id = en.class_id WHERE c.professor_id = ? ORDER BY gr.game_name", 'i', [$professorId]), 'game_name');
            $operators = array_column($this->_query($conn, "SELECT DISTINCT gr.operator FROM game_results gr INNER JOIN enrollments en ON en.student_id = gr.student_id AND en.is_active = 1 INNER JOIN classes c ON c.id = en.class_id WHERE c.professor_id = ? ORDER BY gr.operator", 'i', [$professorId]), 'operator');
            $professors = [];
        } else {
            $classes = $conn->query("SELECT c.id, c.name, c.school_year, c.semester, u.full_name AS professor_name FROM classes c JOIN users u ON u.id = c.professor_id WHERE c.is_active = 1 ORDER BY c.school_year DESC, c.semester, c.name")->fetch_all(MYSQLI_ASSOC);
            $years = array_column($conn->query("SELECT DISTINCT school_year FROM classes WHERE school_year IS NOT NULL ORDER BY school_year DESC")->fetch_all(MYSQLI_ASSOC), 'school_year');
            $students = $conn->query("SELECT DISTINCT u.id, u.full_name FROM users u INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1 ORDER BY u.full_name")->fetch_all(MYSQLI_ASSOC);
            $professors = $conn->query("SELECT id, full_name FROM users WHERE role = 'professor' AND is_active = 1 ORDER BY full_name")->fetch_all(MYSQLI_ASSOC);
            $games = array_column($conn->query("SELECT DISTINCT game_name FROM game_results ORDER BY game_name")->fetch_all(MYSQLI_ASSOC), 'game_name');
            $operators = array_column($conn->query("SELECT DISTINCT operator FROM game_results ORDER BY operator")->fetch_all(MYSQLI_ASSOC), 'operator');
        }

        return compact('classes', 'years', 'students', 'professors', 'games', 'operators');
    }

    public function class_errors($professorId, $filters) {
        [$scopeSql, $scopeTypes, $scopeParams] = $this->repo->build_scope_filter($professorId, $filters['class_id'], $filters['school_year'], $filters['semester'], $filters['student_id']);
        [$gameSql, $gameTypes, $gameParams] = $this->repo->build_game_filter($filters['game_name'], $filters['operator']);

        $stats = $this->repo->concept_stats($scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams);
        $nodes = $this->kg->nodes();

        $rows = [];
        foreach ($nodes as $node) {
            $s = $stats[(int) $node['id']] ?? ['total' => 0, 'hits' => 0, 'errors' => 0, 'students_affected' => 0, 'error_rate' => null];
            $rows[] = [
                'concept_id' => (int) $node['id'], 'label' => $node['label'], 'concept_type' => $node['concept_type'], 'level' => $node['level'],
                'errors' => $s['errors'], 'total' => $s['total'], 'error_rate' => $s['error_rate'], 'students_affected' => $s['students_affected'],
            ];
        }
        usort($rows, fn($a, $b) => $b['errors'] <=> $a['errors']);
        return $rows;
    }

    public function student_errors($professorId, $filters) {
        [$scopeSql, $scopeTypes, $scopeParams] = $this->repo->build_scope_filter($professorId, $filters['class_id'], $filters['school_year'], $filters['semester'], $filters['student_id']);
        [$gameSql, $gameTypes, $gameParams] = $this->repo->build_game_filter($filters['game_name'], $filters['operator']);
        return $this->repo->student_errors($scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams);
    }

    public function repeated_errors($professorId, $filters) {
        [$scopeSql, $scopeTypes, $scopeParams] = $this->repo->build_scope_filter($professorId, $filters['class_id'], $filters['school_year'], $filters['semester'], $filters['student_id']);
        [$gameSql, $gameTypes, $gameParams] = $this->repo->build_game_filter($filters['game_name'], $filters['operator']);
        return $this->repo->repeated_errors($scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams);
    }

    public function knowledge_graph($professorId, $filters) {
        [$scopeSql, $scopeTypes, $scopeParams] = $this->repo->build_scope_filter($professorId, $filters['class_id'], $filters['school_year'], $filters['semester'], $filters['student_id']);
        [$gameSql, $gameTypes, $gameParams] = $this->repo->build_game_filter($filters['game_name'], $filters['operator']);

        $nodes = $this->kg->nodes();
        $edges = $this->kg->edges();
        $stats = $this->repo->concept_stats($scopeSql, $scopeTypes, $scopeParams, $gameSql, $gameTypes, $gameParams);

        $nodeStats = [];
        foreach ($nodes as $node) {
            $id = (int) $node['id'];
            $s = $stats[$id] ?? ['total' => 0, 'hits' => 0, 'errors' => 0, 'error_rate' => null];
            $nodeStats[] = ['id' => $id, 'hits' => $s['hits'], 'errors' => $s['errors'], 'total' => $s['total'], 'error_rate' => $s['error_rate']];
        }

        return ['nodes' => $nodes, 'edges' => $edges, 'stats' => $nodeStats];
    }

    public function class_stats($professorId, $classId) {
        return $this->repo->class_stats($classId);
    }

    public function bayesian_recompute() {
        return $this->repo->bayesian_recompute_all_classes();
    }

    public function bayesian_network($classId = 0) {
        return $this->kg->bayesian_network($classId);
    }

    public function graph() {
        return ['nodes' => $this->kg->nodes(), 'edges' => $this->kg->edges()];
    }

    private function _query($conn, $sql, $types, $params) {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}
