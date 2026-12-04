<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Recent_activities extends Auth_Controller {
    public function index() {
        $student = $this->require_authentication_api('student');
        $limit = (int) ($this->input->get('limit') ?: 10);
        $sql = "SELECT game_name, result, game_difficulty, operator, created_at
                  FROM game_results WHERE student_id = ?
                  ORDER BY created_at DESC LIMIT ?";
        $rows = $this->db->query($sql, [$student['user_id'], $limit])->result_array();
        $this->send_json(true, 'Atividades carregadas', $rows);
    }
}
