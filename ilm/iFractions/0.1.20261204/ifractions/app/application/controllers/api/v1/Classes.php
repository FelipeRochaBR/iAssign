<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/API_Controller.php';

/**
 * api/v1/Classes — criação de turmas pela direção, gerenciamento/matrícula
 * pelo professor e listagem de turmas do aluno.
 */
class Classes extends API_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/Class_service', null, 'service');
        $this->load->library('services/Enrollment_service', null, 'enrollmentService');
        $this->load->library('services/Analytics_service', null, 'analyticsService');
    }

    public function collection() {
        $this->run_safely(function () {
            $method = $this->input->method(true);

            if ($method === 'POST') {
                $auth = $this->authenticate('diretor_pedagogico');
                $input = json_decode($this->input->raw_input_stream, true) ?? [];
                $professorId = filter_var($input['professor_id'] ?? null, FILTER_VALIDATE_INT);
                if ($professorId === false || $professorId <= 0) {
                    $this->fail('VALIDATION_ERROR', 'Selecione um professor válido', 422);
                }
                $professor = $this->db->where('id', $professorId)
                    ->where('role', 'professor')->where('is_active', 1)->get('users')->row_array();
                if (!$professor) {
                    $this->fail('VALIDATION_ERROR', 'Selecione um professor ativo', 422);
                }
                $result = $this->service->create($professorId, $input);
                $this->success_response($result, 201, 'Turma criada com sucesso');
                return;
            }

            $auth = $this->authenticate(['professor', 'student']);
            $data = $auth->role === 'professor'
                ? $this->service->list_for_professor($auth->sub)
                : $this->service->list_for_student($auth->sub);
            $this->success_response($data);
        });
    }

    public function item($id) {
        $this->run_safely(function () use ($id) {
            $auth = $this->authenticate('professor');
            $method = $this->input->method(true);

            if ($method === 'PUT') {
                $input = json_decode($this->input->raw_input_stream, true) ?? [];
                $input['class_id'] = (int) $id;
                $this->service->update($auth->sub, $input);
                $this->success_response(null, 200, 'Turma atualizada');
                return;
            }
            if ($method === 'DELETE') {
                $this->service->delete($auth->sub, (int) $id);
                $this->success_response(null, 200, 'Turma desativada');
                return;
            }
            $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
        });
    }

    public function students($classId) {
        $this->run_safely(function () use ($classId) {
            $auth = $this->authenticate('professor');
            $this->success_response($this->enrollmentService->list_students($auth->sub, (int) $classId));
        });
    }

    public function available_students($classId) {
        $this->run_safely(function () use ($classId) {
            $auth = $this->authenticate('professor');
            $this->success_response($this->enrollmentService->available_students($auth->sub, (int) $classId));
        });
    }

    public function enroll($classId) {
        $this->run_safely(function () use ($classId) {
            $auth = $this->authenticate('professor');
            if ($this->input->method(true) !== 'POST') {
                $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
            }
            $input = json_decode($this->input->raw_input_stream, true) ?? [];
            $studentIds = $input['student_ids'] ?? [];
            if (!is_array($studentIds)) {
                $studentIds = [$input['student_id'] ?? 0];
            }
            $result = $this->enrollmentService->enroll($auth->sub, (int) $classId, $studentIds);
            $this->success_response($result, 201, "{$result['enrolled']} aluno(s) matriculado(s) com sucesso");
        });
    }

    public function stats($classId) {
        $this->run_safely(function () use ($classId) {
            $auth = $this->authenticate('professor');
            $this->success_response($this->analyticsService->class_stats($auth->sub, (int) $classId));
        });
    }
}
