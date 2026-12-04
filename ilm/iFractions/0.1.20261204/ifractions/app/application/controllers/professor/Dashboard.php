<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * professor/Dashboard — porta php/professor/dashboard.php.
 */
class Dashboard extends Auth_Controller {

    public function index() {
        $professor = $this->require_authentication('professor');
        $this->load->view('professor/dashboard', ['professor' => $professor]);
    }

    public function analise_erros() {
        $professor = $this->require_authentication('professor');
        $this->load->view('professor/analise_erros', ['professor' => $professor]);
    }

    /** Tutor IA: o tutor do aluno (conversa socrática + perguntas orientadas), na área do professor. */
    public function tutor() {
        $professor = $this->require_authentication('professor');
        $this->load->view('professor/tutor', ['professor' => $professor]);
    }

    /** Trilha Adaptativa de um aluno das turmas do professor (filtro Turma/Aluno na própria página). */
    public function trilha() {
        $professor = $this->require_authentication('professor');
        $this->load->view('professor/trilha', ['professor' => $professor]);
    }

    /** Histórico de Aprendizagem (mapa de conceitos + mapa do percurso) de um aluno das turmas do professor. */
    public function historico() {
        $professor = $this->require_authentication('professor');
        $this->load->view('professor/historico', ['professor' => $professor]);
    }

    public function desempenho_individual($studentId = 0) {
        $professor = $this->require_authentication('professor');
        $studentId = (int) $studentId;
        if ($studentId <= 0) {
            show_404();
            return;
        }

        $this->load->model('repositories/Enrollment_repository', 'dashboardEnrollment');
        if (!$this->dashboardEnrollment->professor_can_view_student((int) $professor['user_id'], $studentId)) {
            show_404();
            return;
        }

        $student = $this->User_model->get_by_id($studentId);
        $this->load->view('professor/desempenho_individual', [
            'professor' => $professor,
            'studentId' => $studentId,
            'studentName' => $student['full_name'] ?? ('Aluno ' . $studentId),
        ]);
    }
}
