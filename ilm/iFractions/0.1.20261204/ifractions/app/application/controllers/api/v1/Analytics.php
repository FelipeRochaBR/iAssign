<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/API_Controller.php';

/**
 * api/v1/Analytics — análise de erros. Professor vê só suas turmas
 * (escopado por sub do JWT); admin vê tudo (escopo global).
 */
class Analytics extends API_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/Analytics_service', null, 'service');
    }

    private function _scope($auth) {
        return $auth->role === 'admin' ? 0 : (int) $auth->sub;
    }

    private function _filters() {
        return [
            'class_id'    => (int) $this->input->get('class_id'),
            'school_year' => trim((string) $this->input->get('school_year')),
            'semester'    => (int) $this->input->get('semester'),
            'student_id'  => (int) $this->input->get('student_id'),
            'game_name'   => trim((string) $this->input->get('game_name')),
            'operator'    => trim((string) $this->input->get('operator')),
        ];
    }

    public function filters() {
        $this->run_safely(function () {
            $auth = $this->authenticate(['professor', 'admin']);
            $this->success_response($this->service->filters($this->_scope($auth)));
        });
    }

    public function class_errors() {
        $this->run_safely(function () {
            $auth = $this->authenticate(['professor', 'admin']);
            $this->success_response($this->service->class_errors($this->_scope($auth), $this->_filters()));
        });
    }

    public function student_errors() {
        $this->run_safely(function () {
            $auth = $this->authenticate(['professor', 'admin']);
            $this->success_response($this->service->student_errors($this->_scope($auth), $this->_filters()));
        });
    }

    public function repeated_errors() {
        $this->run_safely(function () {
            $auth = $this->authenticate(['professor', 'admin']);
            $this->success_response($this->service->repeated_errors($this->_scope($auth), $this->_filters()));
        });
    }

    public function knowledge_graph() {
        $this->run_safely(function () {
            $auth = $this->authenticate(['professor', 'admin']);
            $this->success_response($this->service->knowledge_graph($this->_scope($auth), $this->_filters()));
        });
    }

    public function bayesian_recompute() {
        $this->run_safely(function () {
            $this->authenticate(['admin', 'super_admin']);
            if ($this->input->method(true) !== 'POST') {
                $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
            }
            $this->success_response($this->service->bayesian_recompute(), 200, 'Rede bayesiana recalculada');
        });
    }
}
