<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/API_Controller.php';

/**
 * api/v1/Bkt — Bayesian Knowledge Tracing: domínio (P(L)) por aluno/turma/
 * sistema. Escopo espelha Analytics.php: professor só turmas/alunos
 * próprios, admin global, aluno só a si mesmo.
 */
class Bkt extends API_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/Bkt_service', null, 'service');
        $this->load->library('services/Class_service', null, 'classService');
    }

    public function params() {
        $this->run_safely(function () {
            $this->authenticate(['professor', 'admin']);
            $this->success_response($this->service->get_all_params());
        });
    }

    public function student() {
        $this->run_safely(function () {
            $auth = $this->authenticate(['student', 'professor', 'admin']);

            if ($auth->role === 'student') {
                $studentId = (int) $auth->sub;
            } else {
                $studentId = (int) $this->input->get('student_id');
                if ($studentId <= 0) {
                    $this->fail('VALIDATION_ERROR', 'student_id é obrigatório', 422);
                }
                if ($auth->role === 'professor') {
                    $this->service->assert_professor_can_view_student((int) $auth->sub, $studentId);
                }
            }

            $this->success_response($this->service->get_student_mastery($studentId));
        });
    }

    public function class_mastery($classId) {
        $this->run_safely(function () use ($classId) {
            $auth = $this->authenticate(['professor', 'admin']);
            $classId = (int) $classId;
            if ($auth->role === 'professor') {
                $this->classService->assert_owner($classId, (int) $auth->sub);
            }
            $this->success_response($this->service->get_class_mastery($classId));
        });
    }

    public function system_mastery() {
        $this->run_safely(function () {
            $this->authenticate(['admin', 'super_admin']);
            $this->success_response($this->service->get_system_mastery());
        });
    }

    /**
     * GET student_id? — travas de operação/dificuldade pro menu do jogo
     * (js/menus/menu_custom.js), a partir do domínio BKT + pré-requisitos do
     * grafo. Aluno só consulta a si mesmo; professor/admin podem consultar
     * um student_id (mesma regra de posse de student()).
     */
    public function game_locks() {
        $this->run_safely(function () {
            $auth = $this->authenticate(['student', 'professor', 'admin']);

            if ($auth->role === 'student') {
                $studentId = (int) $auth->sub;
            } else {
                $studentId = (int) $this->input->get('student_id');
                if ($studentId <= 0) {
                    $this->fail('VALIDATION_ERROR', 'student_id é obrigatório', 422);
                }
                if ($auth->role === 'professor') {
                    $this->service->assert_professor_can_view_student((int) $auth->sub, $studentId);
                }
            }

            $this->success_response($this->service->get_game_locks($studentId));
        });
    }
}
