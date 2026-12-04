<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Dashboard extends Auth_Controller {
    public function index() {
        $student = $this->require_authentication('student');
        // Modalidade lida da BD (não da sessão): muda quando o professor matricula/remove o aluno.
        $row = $this->User_model->get_by_id($student['user_id']);
        $student['modalidade_acesso'] = $row['modalidade_acesso'] ?? 'independente';
        $this->load->view('student/dashboard', ['student' => $student]);
    }
}
