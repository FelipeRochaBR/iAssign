<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Classes extends Auth_Controller {

    public function __construct() {
        parent::__construct();
        $this->require_authentication_api('diretor_pedagogico');
        $this->load->model('Classes_model');
    }

    public function create() {
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }

        $data = json_decode($this->input->raw_input_stream, true);
        if (!is_array($data)) {
            $this->send_json(false, 'Dados da turma inválidos', null, 400);
        }

        $professorId = (int) ($data['professor_id'] ?? 0);
        $professor = $this->db->where('id', $professorId)
            ->where('role', 'professor')
            ->where('is_active', 1)
            ->get('users')
            ->row_array();
        if (!$professor) {
            $this->send_json(false, 'Selecione um professor ativo', null, 422);
        }

        $name = $data['class_name'] ?? null;
        if (!is_string($name) || trim($name) === '') {
            $this->send_json(false, 'O nome da turma é obrigatório', null, 422);
        }
        $name = trim($name);

        $schoolYear = filter_var($data['school_year'] ?? date('Y'), FILTER_VALIDATE_INT);
        if ($schoolYear === false || $schoolYear < 2000 || $schoolYear > 2100) {
            $this->send_json(false, 'Informe um ano letivo válido', null, 422);
        }

        $semester = filter_var($data['semester'] ?? 0, FILTER_VALIDATE_INT);
        if (!in_array($semester, [1, 2], true)) {
            $this->send_json(false, 'Selecione um semestre válido', null, 422);
        }

        $description = is_string($data['description'] ?? null) ? trim($data['description']) : '';
        $gradeLevel = is_string($data['grade_level'] ?? null) ? trim($data['grade_level']) : '';
        $gradeLevel = $gradeLevel ?: null;
        $classId = $this->Classes_model->create(
            $professorId,
            $name,
            $description,
            $schoolYear,
            $semester,
            $gradeLevel
        );

        $this->send_json(true, 'Turma criada e vinculada ao professor', ['class_id' => $classId], 201);
    }
}
