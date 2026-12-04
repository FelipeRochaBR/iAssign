<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Classes_model — porta php/professor/api/classes.php.
 */
class Classes_model extends CI_Model {

    public function list_by_professor($professor_id) {
        $sql = "SELECT c.*,
                  (SELECT COUNT(*) FROM enrollments WHERE class_id = c.id AND is_active = 1) as student_count,
                  (SELECT COUNT(*) FROM game_results WHERE class_id = c.id) as total_exercises,
                  (SELECT COUNT(*) FROM game_results WHERE class_id = c.id AND result = 'hit') as total_hits
                  FROM classes c
                  WHERE c.professor_id = ?
                  ORDER BY c.created_at DESC";
        $query = $this->db->query($sql, [$professor_id]);
        return $query->result_array();
    }

    public function create($professor_id, $name, $description, $school_year, $semester, $grade_level = null) {
        $this->db->insert('classes', [
            'professor_id'  => $professor_id,
            'name'          => $name,
            'description'   => $description,
            'grade_level'   => $grade_level,
            'school_year'   => $school_year,
            'semester'      => $semester,
            'is_active'     => 1,
        ]);
        return $this->db->insert_id();
    }

    public function get_owner($class_id) {
        return $this->db->select('professor_id')->where('id', $class_id)->get('classes')->row_array();
    }

    public function update($class_id, $name, $description, $is_active) {
        $this->db->where('id', $class_id)->update('classes', [
            'name'        => $name,
            'description' => $description,
            'is_active'   => $is_active,
        ]);
        return $this->db->affected_rows();
    }

    public function soft_delete($class_id) {
        $this->db->where('id', $class_id)->update('classes', ['is_active' => 0]);
        return $this->db->affected_rows();
    }
}
