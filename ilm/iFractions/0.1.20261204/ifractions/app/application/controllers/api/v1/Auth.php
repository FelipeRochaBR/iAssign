<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/API_Controller.php';

/**
 * api/v1/Auth — endpoints públicos de autenticação da API REST.
 */
class Auth extends API_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/Auth_service', null, 'service');
    }

    private function _client() {
        return substr((string) $this->input->get_request_header('X-Client-Type', true), 0, 30) ?: 'web';
    }

    public function register() {
        $this->run_safely(function () {
            $input = json_decode($this->input->raw_input_stream, true) ?? [];
            $result = $this->service->register($input);
            $message = $result['is_active']
                ? 'Cadastro realizado com sucesso'
                : 'Cadastro realizado com sucesso. Aguarde um professor ativar sua conta antes de fazer login.';
            $this->success_response($result, 201, $message);
        });
    }

    public function login() {
        $this->run_safely(function () {
            $input = json_decode($this->input->raw_input_stream, true) ?? [];
            $result = $this->service->login($input['user_input'] ?? '', $input['password'] ?? '', $this->_client());
            $this->success_response($result, 200, 'Login realizado com sucesso');
        });
    }

    public function refresh() {
        $this->run_safely(function () {
            $input = json_decode($this->input->raw_input_stream, true) ?? [];
            if (empty($input['refresh_token'])) {
                $this->fail('VALIDATION_ERROR', 'refresh_token é obrigatório', 422);
            }
            $result = $this->service->refresh($input['refresh_token'], $this->_client());
            $this->success_response($result, 200, 'Token renovado');
        });
    }

    public function logout() {
        $this->run_safely(function () {
            $input = json_decode($this->input->raw_input_stream, true) ?? [];
            $this->service->logout($input['refresh_token'] ?? null);
            $this->success_response(null, 200, 'Logout realizado com sucesso');
        });
    }

    public function change_password() {
        $this->run_safely(function () {
            $input = json_decode($this->input->raw_input_stream, true) ?? [];
            $this->service->change_password(
                $input['user_input'] ?? '', $input['current_password'] ?? '',
                $input['new_password'] ?? '', $input['confirm_password'] ?? ''
            );
            $this->success_response(null, 200, 'Senha alterada com sucesso! Faça login novamente.');
        });
    }

    public function me() {
        $this->run_safely(function () {
            $auth = $this->authenticate();
            $this->success_response($this->service->me($auth->sub));
        });
    }
}
