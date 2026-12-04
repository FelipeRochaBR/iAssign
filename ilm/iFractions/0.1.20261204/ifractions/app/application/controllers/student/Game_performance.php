<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Game_performance extends Auth_Controller {
    public function index() {
        $student = $this->require_authentication_api('student');
        $sql = "SELECT game_name, COUNT(*) as total,
                       SUM(CASE WHEN result = 'hit' THEN 1 ELSE 0 END) as hits
                  FROM game_results WHERE student_id = ?
                  GROUP BY game_name ORDER BY total DESC";
        $rows = $this->db->query($sql, [$student['user_id']])->result_array();
        $this->send_json(true, 'Performance carregada', $rows);
    }
}
