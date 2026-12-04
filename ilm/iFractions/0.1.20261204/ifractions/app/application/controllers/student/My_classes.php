<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class My_classes extends Auth_Controller {
    public function index() {
        $student = $this->require_authentication_api('student');
        $sql = "SELECT c.id, c.name as class_name, c.description,
                       u.full_name as professor_name
                  FROM enrollments e
                  JOIN classes c ON e.class_id = c.id
                  JOIN users u ON c.professor_id = u.id
                  WHERE e.student_id = ? AND e.is_active = 1
                  ORDER BY c.name";
        $rows = $this->db->query($sql, [$student['user_id']])->result_array();
        $this->send_json(true, 'Classes carregadas', $rows);
    }
}
