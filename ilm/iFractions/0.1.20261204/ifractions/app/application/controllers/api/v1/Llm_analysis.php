<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/API_Controller.php';

/**
 * api/v1/Llm_analysis — as 4 capacidades de LLM que complementam o BKT:
 * classificar erro, sintetizar padrões, sugerir relações no grafo (fila de
 * revisão humana) e gerar diagnóstico/recomendações. Escopo espelha
 * Bkt.php/Analytics.php: professor só turmas/alunos próprios, admin global,
 * aluno só a si mesmo.
 */
class Llm_analysis extends API_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/LlmAnalysis_service', null, 'service');
    }

    public function classify_error($gameResultId) {
        $this->run_safely(function () use ($gameResultId) {
            $auth = $this->authenticate(['student', 'professor', 'admin']);
            if ($this->input->method(true) !== 'POST') {
                $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
            }
            $result = $this->service->classify_error($auth->role, (int) $auth->sub, (int) $gameResultId);
            $this->success_response($result, 200, 'Erro classificado');
        });
    }

    private function _scope_params($auth) {
        $scopeType = trim((string) $this->input->get('scope_type'));
        $scopeId = $this->input->get('scope_id');
        $force = $this->input->get('force') === 'true';

        if (!in_array($scopeType, ['student', 'class', 'system'], true)) {
            $this->fail('VALIDATION_ERROR', 'scope_type deve ser student, class ou system', 422);
        }

        if ($scopeType === 'system') {
            $this->authenticate(['admin', 'super_admin']);
            return [$scopeType, null, $force];
        }

        if ($scopeType === 'student') {
            $studentId = $scopeId !== null ? (int) $scopeId : (int) $auth->sub;
            $this->service->assert_can_view_student($auth->role, (int) $auth->sub, $studentId);
            return [$scopeType, $studentId, $force];
        }

        // class
        if ($auth->role === 'student') {
            $this->fail('FORBIDDEN', 'Acesso negado', 403);
        }
        $classId = (int) $scopeId;
        if ($classId <= 0) {
            $this->fail('VALIDATION_ERROR', 'scope_id (class_id) é obrigatório', 422);
        }
        $this->service->assert_can_view_class($auth->role, (int) $auth->sub, $classId);
        return [$scopeType, $classId, $force];
    }

    public function patterns() {
        $this->run_safely(function () {
            $auth = $this->authenticate(['student', 'professor', 'admin']);
            [$scopeType, $scopeId, $force] = $this->_scope_params($auth);
            $this->success_response($this->service->patterns($scopeType, $scopeId, $force));
        });
    }

    public function diagnostic() {
        $this->run_safely(function () {
            $auth = $this->authenticate(['student', 'professor', 'admin']);
            [$scopeType, $scopeId, $force] = $this->_scope_params($auth);
            $this->success_response($this->service->diagnostic($scopeType, $scopeId, $force));
        });
    }

    public function relationship_suggestions() {
        $this->run_safely(function () {
            $method = $this->input->method(true);
            if ($method === 'POST') {
                $this->authenticate(['admin', 'super_admin']);
                $result = $this->service->suggest_relationships();
                $this->success_response($result, 201, 'Sugestões geradas');
                return;
            }
            $this->authenticate(['professor', 'admin']);
            $status = $this->input->get('status') ?: 'pending';
            $status = in_array($status, ['pending', 'approved', 'rejected'], true) ? $status : 'pending';
            $this->success_response($this->service->list_suggestions($status));
        });
    }

    public function approve_suggestion($id) {
        $this->run_safely(function () use ($id) {
            $auth = $this->authenticate(['admin', 'super_admin']);
            if ($this->input->method(true) !== 'POST') {
                $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
            }
            $result = $this->service->approve_suggestion((int) $id, (int) $auth->sub);
            $this->success_response($result, 200, 'Sugestão aprovada e aresta criada');
        });
    }

    public function reject_suggestion($id) {
        $this->run_safely(function () use ($id) {
            $auth = $this->authenticate(['admin', 'super_admin']);
            if ($this->input->method(true) !== 'POST') {
                $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
            }
            $this->service->reject_suggestion((int) $id, (int) $auth->sub);
            $this->success_response(null, 200, 'Sugestão rejeitada');
        });
    }
}
