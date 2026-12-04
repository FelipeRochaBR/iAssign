<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/API_Controller.php';

/**
 * api/v1/Users — gestão de usuários (admin only).
 */
class Users extends API_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/User_service', null, 'service');
    }

    public function collection() {
        $this->run_safely(function () {
            $auth = $this->authenticate(['admin', 'super_admin']);
            if ($this->input->method(true) === 'POST') {
                $input = json_decode($this->input->raw_input_stream, true) ?? [];
                $result = $this->service->create($input, $auth->role);
                $this->success_response($result, 201, 'Usuário criado com sucesso');
                return;
            }
            $this->success_response($this->service->list_all());
        });
    }

    public function item($id) {
        $this->run_safely(function () use ($id) {
            $auth = $this->authenticate(['admin', 'super_admin']);
            $method = $this->input->method(true);
            if ($method === 'PUT') {
                $input = json_decode($this->input->raw_input_stream, true) ?? [];
                $this->service->update((int) $id, $input, $auth->role);
                $this->success_response(null, 200, 'Usuário atualizado');
                return;
            }
            if ($method === 'DELETE') {
                $this->service->deactivate((int) $id, $auth->sub, $auth->role);
                $this->success_response(null, 200, 'Usuário desativado');
                return;
            }
            $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
        });
    }
}
