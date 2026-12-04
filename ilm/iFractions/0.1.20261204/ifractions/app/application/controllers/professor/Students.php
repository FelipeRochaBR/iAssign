<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * professor/Students — porta php/professor/api/students.php.
 */
class Students extends Auth_Controller {

    private $professor_id;

    public function __construct() {
        parent::__construct();
        $this->load->model('Enrollments_model');
        $auth = $this->require_authentication_api('professor');
        $this->professor_id = (int) $auth['user_id'];
    }

    private function verify_class_ownership($class_id) {
        $owner = $this->Enrollments_model->class_owner($class_id);
        if (!$owner || (int) $owner['professor_id'] !== $this->professor_id) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
    }

    public function list() {
        $class_id = (int) $this->input->get('class_id');
        if ($class_id <= 0) {
            $this->send_json(false, 'Ação não permitida', null, 405);
        }
        $this->verify_class_ownership($class_id);
        $this->send_json(true, 'Alunos carregados', $this->Enrollments_model->list_students_in_class($class_id));
    }

    public function available() {
        $class_id = (int) $this->input->get('class_id');
        if ($class_id <= 0) {
            $this->send_json(false, 'Ação não permitida', null, 405);
        }
        $this->verify_class_ownership($class_id);
        $this->send_json(true, 'Alunos disponíveis carregados', $this->Enrollments_model->list_available_students($class_id));
    }

    public function enroll() {
        $class_id = (int) $this->input->get('class_id');
        if ($class_id <= 0) {
            $this->send_json(false, 'Ação não permitida', null, 405);
        }
        $this->verify_class_ownership($class_id);

        $data = json_decode($this->input->raw_input_stream, true) ?? [];
        $student_ids = $data['student_ids'] ?? [];
        if (!is_array($student_ids)) {
            $student_ids = [$data['student_id'] ?? 0];
        }
        $student_ids = array_values(array_filter(array_map('intval', $student_ids), fn($id) => $id > 0));

        if (empty($student_ids)) {
            $this->send_json(false, 'Nenhum aluno selecionado para matrícula', null, 400);
        }

        $enrolled = $this->Enrollments_model->enroll_students($class_id, $student_ids);
        if ($enrolled > 0) {
            $this->send_json(true, "{$enrolled} aluno(s) matriculado(s) com sucesso");
        }
        $this->send_json(false, 'Nenhum aluno foi matriculado. Eles já podem estar inscritos ou há erro no envio.', null, 400);
    }

    public function update() {
        $data = json_decode($this->input->raw_input_stream, true) ?? [];
        $enrollment_id = (int) ($data['enrollment_id'] ?? 0);
        $new_class_id  = (int) ($data['new_class_id'] ?? 0);

        if ($enrollment_id <= 0 || $new_class_id <= 0) {
            $this->send_json(false, 'Matrícula e turma de destino são obrigatórias', null, 400);
        }

        $enrollment = $this->Enrollments_model->get_enrollment($enrollment_id);
        if (!$enrollment) {
            $this->send_json(false, 'Matrícula não encontrada', null, 404);
        }
        $current_class_id = $enrollment['class_id'];
        $student_id        = $enrollment['student_id'];

        $owned = $this->Enrollments_model->classes_ownership_map($current_class_id, $new_class_id);
        if (!isset($owned[$current_class_id]) || (int) $owned[$current_class_id] !== $this->professor_id ||
            !isset($owned[$new_class_id]) || (int) $owned[$new_class_id] !== $this->professor_id) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }

        if ((int) $current_class_id === $new_class_id) {
            $this->send_json(false, 'O aluno já está matriculado nessa turma', null, 400);
        }

        if ($this->Enrollments_model->destination_has_enrollment($new_class_id, $student_id)) {
            $this->send_json(false, 'O aluno já está matriculado na turma de destino', null, 400);
        }

        $this->Enrollments_model->transfer($enrollment_id, $new_class_id);
        $this->send_json(true, 'Aluno transferido de turma com sucesso');
    }

    public function remove() {
        $enrollment_id = (int) $this->input->get('enrollment_id');
        if ($enrollment_id <= 0) {
            $this->send_json(false, 'Ação não permitida', null, 405);
        }
        // Só o professor dono da turma pode remover a matrícula.
        $enrollment = $this->Enrollments_model->get_enrollment_full($enrollment_id);
        if (!$enrollment || (int) $enrollment['professor_id'] !== $this->professor_id) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }
        $this->Enrollments_model->soft_remove($enrollment_id);
        // Sem outra turma, o estudante continua a poder estudar como independente.
        $this->Enrollments_model->sync_student_modalidade((int) $enrollment['student_id']);
        $this->send_json(true, 'Aluno removido da turma');
    }

    /**
     * POST ?class_id= {full_name, email, username, password}
     * Professor cadastra um estudante VINCULADO: conta já ativa, modalidade
     * 'turma' e matrícula imediata na turma escolhida.
     */
    public function create() {
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        $class_id = (int) $this->input->get('class_id');
        if ($class_id <= 0) {
            $this->send_json(false, 'Turma é obrigatória', null, 400);
        }
        $this->verify_class_ownership($class_id);

        $data = json_decode($this->input->raw_input_stream, true) ?? [];
        $full_name = sanitize_input(trim((string) ($data['full_name'] ?? '')));
        $email     = sanitize_input(trim((string) ($data['email'] ?? '')));
        $username  = sanitize_input(trim((string) ($data['username'] ?? '')));
        $password  = (string) ($data['password'] ?? '');

        if ($full_name === '' || $email === '' || $username === '' || $password === '') {
            $this->send_json(false, 'Nome, e-mail, usuário e senha são obrigatórios', null, 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->send_json(false, 'E-mail inválido', null, 400);
        }
        if (!preg_match('/^[a-zA-Z0-9._-]{3,100}$/', $username)) {
            $this->send_json(false, 'Usuário deve ter entre 3 e 100 caracteres (letras, números, ".", "_" ou "-")', null, 400);
        }
        if (strlen($password) < 8) {
            $this->send_json(false, 'A senha deve ter pelo menos 8 caracteres', null, 400);
        }
        if ($this->User_model->exists_email_or_username($email, $username)) {
            $this->send_json(false, 'E-mail ou usuário já cadastrado — se o estudante já tem conta, matricule-o pela lista de disponíveis', null, 409);
        }

        $this->db->trans_start();
        $student_id = $this->Enrollments_model->create_linked_student([
            'full_name' => $full_name, 'email' => $email, 'username' => $username, 'password' => $password,
        ]);
        $this->Enrollments_model->enroll_students($class_id, [$student_id]);
        $this->db->trans_complete();

        if (!$this->db->trans_status()) {
            $this->send_json(false, 'Não foi possível cadastrar o estudante', null, 500);
        }
        $this->send_json(true, 'Estudante cadastrado e matriculado na turma', ['student_id' => $student_id]);
    }

    /**
     * Ativa/desativa a conta do aluno (users.is_active). Escopo: só alunos com
     * matrícula ativa em alguma turma deste professor — mesma regra usada nos
     * outros endpoints desta classe.
     */
    public function activate() {
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        $data = json_decode($this->input->raw_input_stream, true) ?? [];
        $student_id = (int) ($data['student_id'] ?? 0);
        $active     = (bool) ($data['active'] ?? true);

        if ($student_id <= 0) {
            $this->send_json(false, 'student_id é obrigatório', null, 400);
        }
        if (!$this->Enrollments_model->student_belongs_to_professor($this->professor_id, $student_id)) {
            $this->send_json(false, 'Acesso negado', null, 403);
        }

        $this->Enrollments_model->set_student_account_active($student_id, $active);
        $this->send_json(true, $active ? 'Aluno ativado com sucesso' : 'Aluno desativado com sucesso', ['is_active' => $active]);
    }
}
