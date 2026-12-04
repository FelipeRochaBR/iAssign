<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Auth_service
 * LInE - Free Education, Private Data
 *
 * Regras de negócio de autenticação da API REST: registro, login, emissão e
 * rotação de tokens JWT, logout (revogação de refresh token) e troca de senha.
 */
class Auth_service {

    private $CI;
    private $users;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->model('repositories/User_repository', 'users');
        $this->CI->load->library('jwt');
        $this->users = $this->CI->users;
    }

    public function register(array $input) {
        $fullName = sanitize_input(trim($input['full_name'] ?? ''));
        $email    = sanitize_input(trim($input['email'] ?? ''));
        $username = sanitize_input(trim($input['username'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $confirm  = (string) ($input['confirm_password'] ?? '');
        // Perfil definido pelo servidor — 'role'/'modalidade_acesso' do corpo são ignorados.
        $policy   = ifr_self_registration_policy();
        $role     = $policy['role'];

        if ($fullName === '' || $email === '' || $username === '' || $password === '' || $confirm === '') {
            throw new Api_exception('VALIDATION_ERROR', 'Todos os campos são obrigatórios', 422);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Api_exception('VALIDATION_ERROR', 'E-mail inválido', 422);
        }
        if (!preg_match('/^[a-zA-Z0-9._-]{3,100}$/', $username)) {
            throw new Api_exception('VALIDATION_ERROR', 'Usuário deve ter entre 3 e 100 caracteres (letras, números, ".", "_" ou "-")', 422);
        }
        if (strlen($password) < 8) {
            throw new Api_exception('VALIDATION_ERROR', 'A senha deve ter pelo menos 8 caracteres', 422);
        }
        if ($password !== $confirm) {
            throw new Api_exception('VALIDATION_ERROR', 'A senha e a confirmação não coincidem', 422);
        }
        if ($this->users->exists_email_or_username($email, $username)) {
            throw new Api_exception('CONFLICT', 'E-mail ou usuário já cadastrado', 409);
        }

        // Mesma regra do cadastro web (helpers/user_roles_helper.php).
        $isActive = $policy['is_active'];

        $userId = $this->users->create([
            'email'             => $email,
            'username'          => $username,
            'password_hash'     => password_hash($password, PASSWORD_BCRYPT),
            'full_name'         => $fullName,
            'role'              => $role,
            'modalidade_acesso' => $policy['modalidade_acesso'],
            'is_active'         => $isActive,
        ]);

        return [
            'user_id' => $userId, 'email' => $email, 'username' => $username,
            'role' => $role, 'modalidade_acesso' => $policy['modalidade_acesso'],
            'is_active' => (bool) $isActive, 'message' => $policy['message'],
        ];
    }

    public function login($userInput, $password, $client = 'web') {
        $userInput = sanitize_input(trim((string) $userInput));
        $password  = (string) $password;

        if ($userInput === '' || $password === '') {
            throw new Api_exception('VALIDATION_ERROR', 'Email/usuário e senha são obrigatórios', 422);
        }

        $user = $this->users->find_by_credentials($userInput);

        if ($user && !empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            throw new Api_exception('ACCOUNT_LOCKED', 'Conta temporariamente bloqueada por excesso de tentativas. Tente novamente mais tarde.', 429);
        }

        if (!$user || !password_verify($password, $user['password_hash'])) {
            if ($user) {
                $this->users->record_failed_login($user['id']);
            }
            throw new Api_exception('UNAUTHORIZED', 'Usuário ou senha inválidos', 401);
        }

        // Checado só depois da senha bater (mesma lógica de Auth::do_login()).
        if ((int) $user['is_active'] !== 1) {
            throw new Api_exception('ACCOUNT_PENDING', ifr_inactive_account_message($user), 403);
        }

        $this->users->reset_failed_login($user['id']);

        return $this->_issue_tokens($user, $client);
    }

    public function refresh($refreshToken, $client = 'web') {
        $payload = $this->CI->jwt->decode($refreshToken);
        if (!$payload || ($payload->type ?? '') !== 'refresh') {
            throw new Api_exception('UNAUTHORIZED', 'Refresh token inválido ou expirado', 401);
        }

        $hash = hash('sha256', $refreshToken);
        $row = $this->CI->db->where('token_hash', $hash)
            ->where('revoked_at IS NULL', null, false)
            ->where('expires_at >', date('Y-m-d H:i:s'))
            ->get('api_refresh_tokens')->row_array();

        if (!$row) {
            throw new Api_exception('UNAUTHORIZED', 'Refresh token revogado ou não encontrado', 401);
        }

        $user = $this->users->find($payload->sub);
        if (!$user || (int) $user['is_active'] !== 1) {
            throw new Api_exception('UNAUTHORIZED', 'Usuário inativo', 401);
        }

        // Rotação: revoga o refresh token usado e emite um par novo.
        $this->CI->db->where('id', $row['id'])->update('api_refresh_tokens', ['revoked_at' => date('Y-m-d H:i:s')]);

        return $this->_issue_tokens($user, $client);
    }

    public function logout($refreshToken) {
        if (!$refreshToken) {
            return;
        }
        $hash = hash('sha256', $refreshToken);
        $this->CI->db->where('token_hash', $hash)
            ->where('revoked_at IS NULL', null, false)
            ->update('api_refresh_tokens', ['revoked_at' => date('Y-m-d H:i:s')]);
    }

    public function me($userId) {
        $user = $this->users->find($userId);
        if (!$user) {
            throw new Api_exception('NOT_FOUND', 'Usuário não encontrado', 404);
        }
        return [
            'user_id'   => (int) $user['id'],
            'full_name' => $user['full_name'],
            'username'  => $user['username'],
            'email'     => $user['email'],
            'role'      => $user['role'],
        ];
    }

    public function change_password($userInput, $currentPassword, $newPassword, $confirmPassword) {
        $userInput = sanitize_input(trim((string) $userInput));

        if ($userInput === '' || $currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            throw new Api_exception('VALIDATION_ERROR', 'Todos os campos são obrigatórios', 422);
        }
        if (strlen($newPassword) < 8) {
            throw new Api_exception('VALIDATION_ERROR', 'A nova senha deve ter pelo menos 8 caracteres', 422);
        }
        if ($newPassword !== $confirmPassword) {
            throw new Api_exception('VALIDATION_ERROR', 'A nova senha e a confirmação não coincidem', 422);
        }
        if ($newPassword === $currentPassword) {
            throw new Api_exception('VALIDATION_ERROR', 'A nova senha deve ser diferente da senha atual', 422);
        }

        $user = $this->users->find_by_email_or_username($userInput);
        if (!$user || (int) $user['is_active'] !== 1) {
            throw new Api_exception('NOT_FOUND', 'Usuário não encontrado', 404);
        }
        if (!password_verify($currentPassword, $user['password_hash'])) {
            throw new Api_exception('UNAUTHORIZED', 'Senha atual incorreta', 401);
        }

        $this->users->update($user['id'], ['password_hash' => password_hash($newPassword, PASSWORD_BCRYPT)]);

        // Revoga todos os refresh tokens ativos do usuário — força novo login em todos os clientes.
        $this->CI->db->where('user_id', $user['id'])
            ->where('revoked_at IS NULL', null, false)
            ->update('api_refresh_tokens', ['revoked_at' => date('Y-m-d H:i:s')]);
    }

    private function _issue_tokens(array $user, $client) {
        $claims = [
            'sub'   => (int) $user['id'],
            'role'  => $user['role'],
            'email' => $user['email'],
            'name'  => $user['full_name'],
        ];

        $accessToken  = $this->CI->jwt->issue_access_token($claims);
        $refreshToken = $this->CI->jwt->issue_refresh_token(['sub' => (int) $user['id']]);

        $this->CI->config->load('jwt');
        $this->CI->db->insert('api_refresh_tokens', [
            'user_id'    => $user['id'],
            'token_hash' => hash('sha256', $refreshToken),
            'client'     => substr((string) $client, 0, 30),
            'expires_at' => date('Y-m-d H:i:s', time() + $this->CI->config->item('jwt_refresh_ttl')),
        ]);

        return [
            'access_token'  => $accessToken,
            'refresh_token' => $refreshToken,
            'token_type'    => 'Bearer',
            'expires_in'    => $this->CI->config->item('jwt_access_ttl'),
            'user'          => [
                'user_id'   => (int) $user['id'],
                'email'     => $user['email'],
                'username'  => $user['username'],
                'full_name' => $user['full_name'],
                'role'      => $user['role'],
            ],
        ];
    }
}
