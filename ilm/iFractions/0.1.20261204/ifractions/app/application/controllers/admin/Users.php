<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * admin/Users — gestão geral de usuários (porta php/admin/api/users.php).
 *
 * Perfis: student (independente | turma), professor, diretor_pedagogico,
 * admin, super_admin. Ver helpers/user_roles_helper.php.
 */
class Users extends Auth_Controller {

    private $admin_id;
    private $admin_role;

    public function __construct() {
        parent::__construct();
        $auth = $this->require_authentication_api(IFR_ADMIN_ROLES);
        $this->admin_id   = (int) $auth['user_id'];
        $this->admin_role = $auth['role'];
    }

    /** Só super_admin cria/edita/desativa conta de admin/super_admin — admin comum não mexe em outro admin. */
    private function _block_if_admin_target_and_not_super($role) {
        if (in_array($role, IFR_ADMIN_ROLES, true) && $this->admin_role !== 'super_admin') {
            $this->send_json(false, 'Só o super administrador pode gerenciar contas de administrador', null, 403);
        }
    }

    private function _valid_role($role) {
        if (!in_array($role, IFR_ROLES, true)) {
            $this->send_json(false, 'Perfil inválido', null, 400);
        }
        return $role;
    }

    /** Modalidade só existe para estudante; padrão 'independente'. */
    private function _modalidade_for($role, $modalidade) {
        if ($role !== 'student') return null;
        return in_array($modalidade, IFR_MODALIDADES, true) ? $modalidade : 'independente';
    }

    public function list() {
        $rows = $this->db->select('id, email, username, full_name, role, modalidade_acesso, is_active, created_at')
            ->order_by('is_active', 'ASC')          // pendentes primeiro
            ->order_by('created_at', 'DESC')
            ->limit(200)
            ->get('users')
            ->result_array();
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['is_active'] = (int) $r['is_active'];
            $r['role_label'] = ifr_role_label($r['role']);
        }
        $this->send_json(true, 'Usuários carregados', $rows);
    }

    public function create() {
        $data = json_decode($this->input->raw_input_stream, true) ?? [];
        $email     = trim((string) ($data['email'] ?? ''));
        $username  = trim((string) ($data['username'] ?? ''));
        $full_name = trim((string) ($data['full_name'] ?? ''));
        $password  = (string) ($data['password'] ?? '');
        $role      = $this->_valid_role($data['role'] ?? 'student');

        if ($email === '' || $username === '' || $full_name === '' || $password === '') {
            $this->send_json(false, 'Campos obrigatórios vazios', null, 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->send_json(false, 'E-mail inválido', null, 400);
        }
        if (strlen($password) < 8) {
            $this->send_json(false, 'A senha deve ter pelo menos 8 caracteres', null, 400);
        }
        $this->_block_if_admin_target_and_not_super($role);

        $exists = $this->db->where('email', $email)->or_where('username', $username)->get('users')->row_array();
        if ($exists) {
            $this->send_json(false, 'Email ou usuário já existe', null, 400);
        }

        $this->db->insert('users', [
            'email'             => $email,
            'username'          => $username,
            'full_name'         => $full_name,
            'password_hash'     => password_hash($password, PASSWORD_BCRYPT),
            'role'              => $role,
            'modalidade_acesso' => $this->_modalidade_for($role, $data['modalidade_acesso'] ?? null),
            'is_active'         => 1,
            'created_by'        => $this->admin_id, // auditoria: quem cadastrou a conta (migration_2026_11_cadastro_gestao.sql)
        ]);

        $this->send_json(true, 'Usuário criado com sucesso', ['user_id' => $this->db->insert_id()]);
    }

    public function update() {
        $data = json_decode($this->input->raw_input_stream, true) ?? [];
        $user_id = (int) ($data['user_id'] ?? 0);
        if ($user_id <= 0) {
            $this->send_json(false, 'User ID inválido', null, 400);
        }

        $target = $this->db->select('role, full_name, is_active, modalidade_acesso')->where('id', $user_id)->get('users')->row_array();
        if (!$target) {
            $this->send_json(false, 'Usuário não encontrado', null, 404);
        }
        $newRole = $this->_valid_role($data['role'] ?? $target['role']);
        // Checa tanto o papel atual quanto o novo — admin comum não pode nem
        // editar um admin existente, nem promover alguém pra admin.
        $this->_block_if_admin_target_and_not_super($target['role']);
        $this->_block_if_admin_target_and_not_super($newRole);

        $fullName = trim((string) ($data['full_name'] ?? $target['full_name']));
        if ($fullName === '') {
            $this->send_json(false, 'Nome é obrigatório', null, 400);
        }

        $this->db->where('id', $user_id)->update('users', [
            'full_name'         => $fullName,
            'role'              => $newRole,
            'modalidade_acesso' => $this->_modalidade_for($newRole, $data['modalidade_acesso'] ?? $target['modalidade_acesso']),
            'is_active'         => isset($data['is_active']) ? (int) (bool) $data['is_active'] : (int) $target['is_active'],
        ]);

        $this->send_json(true, 'Usuário atualizado');
    }

    /** POST {user_id, active} — aprova (ativa) ou suspende uma conta, incl. perfis pendentes do autocadastro. */
    public function activate() {
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        $data = json_decode($this->input->raw_input_stream, true) ?? [];
        $user_id = (int) ($data['user_id'] ?? 0);
        $active  = (bool) ($data['active'] ?? true);
        if ($user_id === $this->admin_id) {
            $this->send_json(false, 'Não pode alterar o estado da sua própria conta', null, 400);
        }
        $target = $this->db->select('role')->where('id', $user_id)->get('users')->row_array();
        if (!$target) {
            $this->send_json(false, 'Usuário não encontrado', null, 404);
        }
        $this->_block_if_admin_target_and_not_super($target['role']);

        $this->db->where('id', $user_id)->update('users', ['is_active' => $active ? 1 : 0]);
        $this->send_json(true, $active ? 'Conta ativada' : 'Conta desativada', ['is_active' => $active]);
    }

    public function delete() {
        if ($this->input->method(true) !== 'DELETE') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        $user_id = (int) $this->input->get('user_id');
        if ($user_id === $this->admin_id) {
            $this->send_json(false, 'Não pode deletar a si mesmo', null, 400);
        }

        $target = $this->db->select('role')->where('id', $user_id)->get('users')->row_array();
        if (!$target) {
            $this->send_json(false, 'Usuário não encontrado', null, 404);
        }
        $this->_block_if_admin_target_and_not_super($target['role']);

        $this->db->where('id', $user_id)->update('users', ['is_active' => 0]);
        $this->send_json(true, 'Usuário desativado');
    }
}
