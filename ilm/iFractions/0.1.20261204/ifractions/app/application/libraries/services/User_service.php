<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * User_service — regras de negócio de gestão de usuários (admin).
 */
class User_service {

    private $CI;
    private $users;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->model('repositories/User_repository', 'users');
        $this->users = $this->CI->users;
    }

    public function list_all() {
        return $this->users->list_all();
    }

    /** Só super_admin cria/edita/desativa conta de admin/super_admin — admin comum não mexe em outro admin. */
    private function _block_if_admin_target_and_not_super($role, $callerRole) {
        if (in_array($role, ['admin', 'super_admin'], true) && $callerRole !== 'super_admin') {
            throw new Api_exception('FORBIDDEN', 'Só o super administrador pode gerenciar contas de administrador', 403);
        }
    }

    public function create(array $input, string $callerRole) {
        $email    = $input['email'] ?? '';
        $username = $input['username'] ?? '';
        $fullName = $input['full_name'] ?? '';
        $password = $input['password'] ?? '';
        $role     = $input['role'] ?? 'student';

        if (empty($email) || empty($username) || empty($fullName) || empty($password)) {
            throw new Api_exception('VALIDATION_ERROR', 'Campos obrigatórios vazios', 422);
        }
        $this->_block_if_admin_target_and_not_super($role, $callerRole);
        if ($this->users->exists_email_or_username($email, $username)) {
            throw new Api_exception('CONFLICT', 'Email ou usuário já existe', 409);
        }

        $userId = $this->users->create([
            'email' => $email, 'username' => $username, 'full_name' => $fullName,
            'password_hash' => password_hash($password, PASSWORD_BCRYPT),
            'role' => $role, 'is_active' => 1,
        ]);
        return ['user_id' => $userId];
    }

    public function update($userId, array $input, string $callerRole) {
        if ($userId <= 0) {
            throw new Api_exception('VALIDATION_ERROR', 'User ID inválido', 422);
        }
        $target = $this->users->find($userId);
        if (!$target) {
            throw new Api_exception('NOT_FOUND', 'Usuário não encontrado', 404);
        }
        // Checa tanto o papel atual quanto o novo — admin comum não pode nem
        // editar um admin existente, nem promover alguém pra admin.
        $this->_block_if_admin_target_and_not_super($target['role'], $callerRole);
        $this->_block_if_admin_target_and_not_super($input['role'] ?? $target['role'], $callerRole);

        $this->users->update($userId, [
            'full_name' => $input['full_name'] ?? '',
            'role'      => $input['role'] ?? '',
            'is_active' => isset($input['is_active']) ? (int) $input['is_active'] : 1,
        ]);
    }

    public function deactivate($userId, $requestingAdminId, string $callerRole) {
        if ($userId === (int) $requestingAdminId) {
            throw new Api_exception('VALIDATION_ERROR', 'Não pode deletar a si mesmo', 400);
        }
        $target = $this->users->find($userId);
        if (!$target) {
            throw new Api_exception('NOT_FOUND', 'Usuário não encontrado', 404);
        }
        $this->_block_if_admin_target_and_not_super($target['role'], $callerRole);
        $this->users->update($userId, ['is_active' => 0]);
    }
}
