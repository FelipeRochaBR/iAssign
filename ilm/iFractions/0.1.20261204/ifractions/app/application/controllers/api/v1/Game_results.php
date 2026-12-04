<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/API_Controller.php';

/**
 * api/v1/Game_results — o endpoint mais crítico da API: recebe resultados
 * dos jogos ativos a cada exercício concluído.
 * Requer apenas um usuário autenticado (qualquer papel), sem escopo de role
 * — mesmo comportamento do php/save.php original.
 */
class Game_results extends API_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/GameResult_service', null, 'service');
    }

    public function collection() {
        $this->run_safely(function () {
            $auth = $this->authenticate();
            if ($this->input->method(true) !== 'POST') {
                $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
            }
            $input = json_decode($this->input->raw_input_stream, true);
            if (!$input) {
                // Compatibilidade: aceita também x-www-form-urlencoded (formato usado pelos jogos)
                $input = $this->input->post(null, false) ?: [];
            }
            $result = $this->service->save($auth->sub, $input, $this->input->ip_address());
            $this->success_response($result, 201, 'Saved.');
        });
    }

    public function stats() {
        $this->run_safely(function () {
            $auth = $this->authenticate('student');
            $this->success_response($this->service->stats($auth->sub));
        });
    }

    public function performance() {
        $this->run_safely(function () {
            $auth = $this->authenticate('student');
            $this->success_response($this->service->performance_by_game($auth->sub));
        });
    }

    public function recent() {
        $this->run_safely(function () {
            $auth = $this->authenticate('student');
            $limit = (int) ($this->input->get('limit') ?: 10);
            $this->success_response($this->service->recent_activities($auth->sub, $limit));
        });
    }

    public function wrong_exercises() {
        $this->run_safely(function () {
            $auth = $this->authenticate('student');
            $limit = (int) ($this->input->get('limit') ?: 10);
            $this->success_response($this->service->wrong_exercises($auth->sub, $limit));
        });
    }
}
