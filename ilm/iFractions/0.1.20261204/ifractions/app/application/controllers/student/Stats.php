<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * student/stats — números do dashboard do estudante (exercícios realizados, corretos e
 * incorretos, evolução por período). O cálculo fica em DashboardStats_service, o mesmo
 * que o dashboard do professor usa para turmas e alunos (api/graph_kt/dashboard).
 */
class Stats extends Auth_Controller {
    public function index() {
        $student = $this->require_authentication_api('student');
        $this->load->library('services/DashboardStats_service', null, 'dashStats');
        $this->send_json(true, 'Estatísticas carregadas', $this->dashStats->stats_for([(int) $student['user_id']]));
    }
}
