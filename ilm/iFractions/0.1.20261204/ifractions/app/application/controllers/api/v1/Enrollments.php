<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/API_Controller.php';

/**
 * api/v1/Enrollments — transferência e remoção de matrículas (professor).
 * Criação de matrícula vive em POST /api/v1/classes/{id}/enrollments (Classes::enroll).
 */
class Enrollments extends API_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/Enrollment_service', null, 'service');
    }

    public function item($id) {
        $this->run_safely(function () use ($id) {
            $auth = $this->authenticate('professor');
            $method = $this->input->method(true);

            if ($method === 'PUT') {
                $input = json_decode($this->input->raw_input_stream, true) ?? [];
                $this->service->transfer($auth->sub, (int) $id, (int) ($input['new_class_id'] ?? 0));
                $this->success_response(null, 200, 'Aluno transferido de turma com sucesso');
                return;
            }
            if ($method === 'DELETE') {
                $this->service->remove((int) $id);
                $this->success_response(null, 200, 'Aluno removido da turma');
                return;
            }
            $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
        });
    }
}
