<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Class_repository — acesso a dados puro sobre `classes` (turmas).
 */
class Class_repository extends CI_Model {

    public function list_by_professor($professorId) {
        $sql = "SELECT c.*,
                  (SELECT COUNT(*) FROM enrollments WHERE class_id = c.id AND is_active = 1) as student_count,
                  (SELECT COUNT(*) FROM game_results WHERE class_id = c.id) as total_exercises,
                  (SELECT COUNT(*) FROM game_results WHERE class_id = c.id AND result = 'hit') as total_hits
                  FROM classes c
                  WHERE c.professor_id = ?
                  ORDER BY c.created_at DESC";
        return $this->db->query($sql, [$professorId])->result_array();
    }

    public function list_by_student($studentId) {
        $sql = "SELECT c.id, c.name as class_name, c.description,
                       u.full_name as professor_name
                  FROM enrollments e
                  JOIN classes c ON e.class_id = c.id
                  JOIN users u ON c.professor_id = u.id
                  WHERE e.student_id = ? AND e.is_active = 1
                  ORDER BY c.name";
        return $this->db->query($sql, [$studentId])->result_array();
    }

    public function find($id) {
        $row = $this->db->where('id', $id)->get('classes')->row_array();
        return $row ?: null;
    }

    public function create($professorId, $name, $description, $schoolYear, $semester) {
        $this->db->insert('classes', [
            'professor_id' => $professorId,
            'name' => $name, 'description' => $description,
            'school_year' => $schoolYear, 'semester' => $semester, 'is_active' => 1,
        ]);
        return $this->db->insert_id();
    }

    public function update($id, $name, $description, $isActive) {
        $this->db->where('id', $id)->update('classes', [
            'name' => $name, 'description' => $description, 'is_active' => $isActive,
        ]);
        return $this->db->affected_rows();
    }

    public function soft_delete($id) {
        $this->db->where('id', $id)->update('classes', ['is_active' => 0]);
        return $this->db->affected_rows();
    }
}
