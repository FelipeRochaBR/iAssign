<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * professor/Classes — porta php/professor/api/classes.php.
 */
class Classes extends Auth_Controller {

    private $professor_id;

    public function __construct() {
        parent::__construct();
        $this->load->model('Classes_model');
        $auth = $this->require_authentication_api('professor');
        $this->professor_id = (int) $auth['user_id'];
    }

    public function list() {
        $this->send_json(true, 'Classes carregadas', $this->Classes_model->list_by_professor($this->professor_id));
    }

    public function create() {
        $this->send_json(false, 'Somente a Direção Pedagógica pode criar turmas', null, 403);
    }

    public function update() {
        $data = json_decode($this->input->raw_input_stream, true) ?? [];
        $class_id = (int) ($data['class_id'] ?? 0);

        $owner = $this->Classes_model->get_owner($class_id);
        if (!$owner || (int) $owner['professor_id'] !== $this->professor_id) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }

        $class_name  = $data['class_name'] ?? '';
        $description = $data['description'] ?? '';
        $is_active   = $data['is_active'] ?? 1;

        $this->Classes_model->update($class_id, $class_name, $description, $is_active);
        $this->send_json(true, 'Turma atualizada');
    }

    public function delete() {
        $class_id = (int) $this->input->get('class_id');

        $owner = $this->Classes_model->get_owner($class_id);
        if (!$owner || (int) $owner['professor_id'] !== $this->professor_id) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }

        $this->Classes_model->soft_delete($class_id);
        $this->send_json(true, 'Turma desativada');
    }
}
