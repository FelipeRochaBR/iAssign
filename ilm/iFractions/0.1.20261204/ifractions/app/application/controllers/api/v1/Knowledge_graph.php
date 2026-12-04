<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/API_Controller.php';

/**
 * api/v1/Knowledge_graph — grafo de conhecimento e rede bayesiana (qualquer
 * usuário autenticado pode consultar; usado pelo visualizador D3 e pelo
 * app/aluno para ver o próprio progresso).
 */
class Knowledge_graph extends API_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/Analytics_service', null, 'service');
    }

    public function index() {
        $this->run_safely(function () {
            $this->authenticate();
            $this->success_response($this->service->graph());
        });
    }

    public function bayesian() {
        $this->run_safely(function () {
            $auth = $this->authenticate();
            $classId = (int) $this->input->get('class_id');
            // por turma: só direção/admin (todas), o professor da turma ou um aluno matriculado nela (antes: qualquer autenticado)
            if (!in_array($auth->role, ['admin', 'super_admin', 'diretor_pedagogico'], true)) {
                $this->load->library('services/Class_service', null, 'classGuard');
                if ($classId <= 0) throw new Api_exception('FORBIDDEN', 'Acesso negado', 403);
                if ($auth->role === 'professor') $this->classGuard->assert_owner($classId, (int) $auth->sub);
                elseif ($auth->role === 'student') $this->classGuard->assert_student_member($classId, (int) $auth->sub);
                else throw new Api_exception('FORBIDDEN', 'Acesso negado', 403);
            }
            $this->success_response($this->service->bayesian_network($classId));
        });
    }
}
