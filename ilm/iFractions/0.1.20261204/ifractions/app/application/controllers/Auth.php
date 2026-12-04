<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Auth
 * LInE - Free Education, Private Data
 *
 * Porta php/auth/login.php, register.php, logout.php, change-password.php e
 * current-user.php para um controller CI3. Mantém as mesmas regras de validação
 * e o mesmo formato de resposta JSON do sistema original.
 */
class Auth extends Auth_Controller {

    /** Hash bcrypt de uma senha aleatória: gasta o mesmo tempo ao testar um usuário que NÃO existe (anti enumeração por tempo). */
    const DUMMY_HASH = '$2y$10$dvTwVYAYpo7bFxBD6lp0cOTudqe3gq7CQL0TTzRSOBzlpubs81Cpy';

    /** Falhas de login recentes por conta (hash do usuário digitado) ou por IP. */
    private function _recent_login_fails(?string $uhash, ?string $ip, int $minutes): int {
        $this->db->where('event', 'login_falhou')->where('created_at >=', date('Y-m-d H:i:s', time() - $minutes * 60));
        if ($ip) $this->db->where('ip', $ip);
        if ($uhash) $this->db->like('detail', '"u":"' . $uhash . '"');
        return (int) $this->db->count_all_results('security_audit_log');
    }

    /** Política de senha: 10+ caracteres, letra e número, fora das senhas comuns e sem o nome de usuário/e-mail. */
    private function _password_error(string $pw, string $username = '', string $email = ''): ?string {
        if (strlen($pw) < 10) return 'A senha deve ter pelo menos 10 caracteres';
        if (!preg_match('/[A-Za-zÀ-ÿ]/u', $pw) || !preg_match('/\d/', $pw)) return 'A senha deve ter letras e números';
        $low = mb_strtolower($pw);
        $common = ['1234567890', 'password12', 'senha12345', 'qwerty1234', 'abc1234567', 'ifracoes123', 'ifractions1', 'admin12345', 'mudar12345', '12345678910', 'password123', 'senha123456'];
        foreach ($common as $c) if (strpos($low, $c) !== false) return 'Essa senha é muito comum. Escolha outra';
        if (preg_match('/^(.)\1+$/u', $pw)) return 'A senha não pode ser um único caractere repetido';
        if (mb_strlen($username) >= 3 && strpos($low, mb_strtolower($username)) !== false) return 'A senha não pode conter o seu nome de usuário';
        $local = mb_strtolower(strstr($email, '@', true) ?: '');
        if (mb_strlen($local) >= 4 && strpos($low, $local) !== false) return 'A senha não pode conter o seu e-mail';
        return null;
    }

    /** Segundo fator: código TOTP (com proteção contra reuso) ou código de recuperação de uso único. */
    private function _mfa_check(array $user, string $code): bool {
        require_once APPPATH . 'libraries/tutor/Totp.php';
        require_once APPPATH . 'libraries/Ifr_crypto.php';
        $secret = !empty($user['mfa_secret_enc']) ? Ifr_crypto::open_b64($user['mfa_secret_enc']) : null;
        if ($secret) {
            $step = IfrTutor_Totp::verify($secret, $code, (int) ($user['mfa_last_step'] ?? 0));
            if ($step !== null) { $this->db->where('id', $user['id'])->update('users', ['mfa_last_step' => $step]); return true; }
        }
        $hashes = json_decode((string) ($user['mfa_recovery_hash'] ?? '[]'), true) ?: [];
        $h = IfrTutor_Totp::hash_recovery($code);
        $i = array_search($h, $hashes, true);
        if ($i !== false) {
            unset($hashes[$i]);
            $this->db->where('id', $user['id'])->update('users', ['mfa_recovery_hash' => json_encode(array_values($hashes))]);
            $this->security_audit->log('mfa_codigo_recuperacao_usado', 'high', ['restantes' => count($hashes)], (int) $user['id'], $user['role']);
            return true;
        }
        return false;
    }

    public function do_login() {
        if ($this->input->method() !== 'post') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }

        $user_input  = sanitize_input(trim((string) $this->input->post('user_input')));
        $password    = (string) $this->input->post('password');
        $otp         = trim((string) $this->input->post('otp'));
        $remember_me = (bool) $this->input->post('remember_me');

        if ($user_input === '' || $password === '') {
            $this->send_json(false, 'Email/usuário e senha são obrigatórios', null, 400);
        }
        if (strlen($password) > 200 || strlen($user_input) > 200) {
            $this->send_json(false, 'Usuário ou senha inválidos', null, 401);
        }

        // Força bruta: bloqueio por conta (inclusive de usuário que não existe, para não revelar quem existe) e por IP
        $ip = Security_audit::client_ip();
        $uhash = sha1(mb_strtolower($user_input));
        $maxFails = max(3, (int) ifr_env('LOGIN_MAX_FAILS', 5));
        $lockMin = max(1, (int) ifr_env('LOGIN_LOCK_MINUTES', 15));
        if ($this->_recent_login_fails($uhash, null, $lockMin) >= $maxFails || $this->_recent_login_fails(null, $ip, $lockMin) >= $maxFails * 4) {
            $this->security_audit->log('login_bloqueado', 'high', ['u' => $uhash]);
            header('Retry-After: ' . ($lockMin * 60));
            $this->send_json(false, 'Muitas tentativas. Tente novamente em alguns minutos.', null, 429);
        }

        $user = $this->User_model->get_by_credentials($user_input);

        if ($user && !empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            $this->send_json(false, 'Conta temporariamente bloqueada por excesso de tentativas. Tente novamente mais tarde.', null, 429);
        }

        // sempre roda um password_verify (mesmo sem usuário): o tempo de resposta não diz se a conta existe
        $valid = password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH) && $user;
        if (!$valid) {
            if ($user) {
                $this->User_model->record_failed_login($user['id']);
            }
            $this->security_audit->log('login_falhou', 'warning', ['u' => $uhash], $user ? (int) $user['id'] : null, $user['role'] ?? null);
            if ($this->_recent_login_fails(null, $ip, 10) === 10) {
                $this->security_audit->log('forca_bruta_suspeita', 'high', ['tentativas_em_10min' => 10]);
            }
            $this->send_json(false, 'Usuário ou senha inválidos', null, 401);
        }

        // Checado só depois da senha bater — assim quem tenta senha errada numa
        // conta pendente continua vendo "usuário ou senha inválidos" (não vaza
        // se a conta existe), mas com a senha certa a pessoa sabe que só falta
        // a ativação, não fica achando que digitou algo errado.
        if ((int) $user['is_active'] !== 1) {
            $this->send_json(false, ifr_inactive_account_message($user), null, 403);
        }

        // MFA (TOTP) — obrigatório para administrador, direção e professor (MFA_REQUIRED_ROLES); opcional para os demais
        $mfaRoles = ifr_env_list('MFA_REQUIRED_ROLES');
        $mfaRequired = in_array($user['role'], $mfaRoles, true);
        $mfaPending = false;
        if (!empty($user['mfa_enabled'])) {
            if ($otp === '') {
                $this->send_json(false, 'Informe o código de verificação em duas etapas', ['mfa_required' => true], 401);
            }
            if (!$this->_mfa_check($user, $otp)) {
                $this->User_model->record_failed_login($user['id']);
                $this->security_audit->log('login_falhou', 'warning', ['u' => $uhash, 'motivo' => 'mfa'], (int) $user['id'], $user['role']);
                $this->send_json(false, 'Código de verificação inválido', ['mfa_required' => true], 401);
            }
        } elseif ($mfaRequired) {
            $this->security_audit->log('mfa_nao_configurado', 'warning', null, (int) $user['id'], $user['role']);
            $mfaPending = ifr_env_bool('MFA_ENFORCE', false); // com MFA_ENFORCE=1 a sessão só serve para ativar o MFA
        }

        $this->User_model->reset_failed_login($user['id']);

        $session_token = bin2hex(random_bytes(32));
        $client_ip     = $this->input->ip_address();
        $user_agent    = substr((string) $this->input->user_agent(), 0, 255);

        $this->User_model->invalidate_open_sessions($user['id']);
        $this->User_model->create_session($user['id'], $session_token, $client_ip, $user_agent);

        $this->session->sess_regenerate(TRUE); // novo id de sessão no login (anti fixação de sessão)
        $this->session->set_userdata([
            'user_id'       => $user['id'],
            'email'         => $user['email'],
            'username'      => $user['username'],
            'full_name'     => $user['full_name'],
            'role'          => $user['role'],
            'session_token' => $session_token,
            'mfa_pending'   => $mfaPending ? 1 : 0,
        ]);

        if ($remember_me && !$mfaPending) {
            $expire = 30 * 24 * 3600;
            $secure = Ifr_guard::is_https();
            $this->input->set_cookie(['name' => 'session_token', 'value' => $session_token, 'expire' => $expire, 'httponly' => TRUE, 'secure' => $secure, 'samesite' => 'Lax']);
            $this->input->set_cookie(['name' => 'user_id', 'value' => (string) $user['id'], 'expire' => $expire, 'httponly' => TRUE, 'secure' => $secure, 'samesite' => 'Lax']);
        }
        $this->security_audit->log('login_ok', 'info', ['mfa' => !empty($user['mfa_enabled'])], (int) $user['id'], $user['role']);

        $redirect_url = $mfaPending ? 'login.html?mfa=setup' : ifr_dashboard_path($user['role']);

        $this->send_json(true, $mfaPending ? 'Ative a verificação em duas etapas para continuar' : 'Login realizado com sucesso', [
            'user_id'       => $user['id'],
            'email'         => $user['email'],
            'username'      => $user['username'],
            'full_name'     => $user['full_name'],
            'role'          => $user['role'],
            'modalidade_acesso' => $user['modalidade_acesso'] ?? null,
            'session_token' => $session_token,
            'redirect_url'  => $redirect_url,
            'mfa_setup_required' => $mfaPending,
            'mfa_recommended'    => $mfaRequired && empty($user['mfa_enabled']) && !$mfaPending,
        ]);
    }

    // ── MFA: configurar, ativar, desativar ───────────────────────────────────

    public function mfa_status() {
        $auth = $this->check_authentication(null, true);
        if (!$auth) $this->send_json(false, 'Não autenticado', null, 401);
        $u = $this->User_model->get_by_id($auth['user_id']);
        $row = $this->db->select('mfa_enabled')->where('id', $auth['user_id'])->get('users')->row_array();
        $this->send_json(true, 'Estado do MFA', [
            'enabled' => !empty($row['mfa_enabled']), 'required' => in_array($auth['role'], ifr_env_list('MFA_REQUIRED_ROLES'), true),
            'enforced' => ifr_env_bool('MFA_ENFORCE', false), 'pending' => (bool) $this->session->userdata('mfa_pending'),
        ]);
    }

    /** POST — gera um segredo novo (ainda não ativo) e devolve o endereço otpauth:// para o aplicativo autenticador. */
    public function mfa_setup() {
        if ($this->input->method() !== 'post') $this->send_json(false, 'Método não permitido', null, 405);
        $auth = $this->check_authentication(null, true);
        if (!$auth) $this->send_json(false, 'Não autenticado', null, 401);
        require_once APPPATH . 'libraries/tutor/Totp.php';
        require_once APPPATH . 'libraries/Ifr_crypto.php';
        $row = $this->db->select('mfa_enabled')->where('id', $auth['user_id'])->get('users')->row_array();
        if (!empty($row['mfa_enabled'])) $this->send_json(false, 'O MFA já está ativo. Desative-o antes de configurar de novo.', null, 409);
        $secret = IfrTutor_Totp::generate_secret();
        $this->db->where('id', $auth['user_id'])->update('users', ['mfa_secret_enc' => Ifr_crypto::seal_b64($secret), 'mfa_last_step' => 0]);
        $this->send_json(true, 'Leia o código no aplicativo autenticador e confirme com o primeiro código', [
            'secret' => $secret, 'otpauth_uri' => IfrTutor_Totp::uri($secret, $auth['email'] ?: $auth['username']),
        ]);
    }

    /** POST {code} — confirma o primeiro código, ativa o MFA e mostra os códigos de recuperação (uma única vez). */
    public function mfa_enable() {
        if ($this->input->method() !== 'post') $this->send_json(false, 'Método não permitido', null, 405);
        $auth = $this->check_authentication(null, true);
        if (!$auth) $this->send_json(false, 'Não autenticado', null, 401);
        require_once APPPATH . 'libraries/tutor/Totp.php';
        require_once APPPATH . 'libraries/Ifr_crypto.php';
        $code = trim((string) $this->input->post('code'));
        $row = $this->db->select('mfa_secret_enc, mfa_enabled')->where('id', $auth['user_id'])->get('users')->row_array();
        $secret = !empty($row['mfa_secret_enc']) ? Ifr_crypto::open_b64($row['mfa_secret_enc']) : null;
        if (!$secret) $this->send_json(false, 'Gere primeiro o código de configuração', null, 409);
        $step = IfrTutor_Totp::verify($secret, $code, 0);
        if ($step === null) {
            $this->security_audit->log('mfa_ativacao_falhou', 'warning', null, (int) $auth['user_id'], $auth['role']);
            $this->send_json(false, 'Código inválido. Confira a hora do celular e tente de novo.', null, 401);
        }
        $codes = IfrTutor_Totp::recovery_codes(8);
        $this->db->where('id', $auth['user_id'])->update('users', [
            'mfa_enabled' => 1, 'mfa_last_step' => $step, 'mfa_enrolled_at' => date('Y-m-d H:i:s'),
            'mfa_recovery_hash' => json_encode(array_map(['IfrTutor_Totp', 'hash_recovery'], $codes)),
        ]);
        $this->session->set_userdata('mfa_pending', 0);
        $this->security_audit->log('mfa_ativado', 'high', null, (int) $auth['user_id'], $auth['role']);
        $this->send_json(true, 'Verificação em duas etapas ativada. Guarde os códigos de recuperação: eles não serão mostrados de novo.', ['recovery_codes' => $codes]);
    }

    /** POST {password, code} — desativa o MFA (bloqueado para os perfis obrigatórios quando MFA_ENFORCE=1). */
    public function mfa_disable() {
        if ($this->input->method() !== 'post') $this->send_json(false, 'Método não permitido', null, 405);
        $auth = $this->check_authentication();
        if (!$auth) $this->send_json(false, 'Não autenticado', null, 401);
        if (ifr_env_bool('MFA_ENFORCE', false) && in_array($auth['role'], ifr_env_list('MFA_REQUIRED_ROLES'), true)) {
            $this->send_json(false, 'O MFA é obrigatório para o seu perfil', null, 403);
        }
        $user = $this->db->where('id', $auth['user_id'])->get('users')->row_array();
        if (!$user || !password_verify((string) $this->input->post('password'), $user['password_hash']) || !$this->_mfa_check($user, trim((string) $this->input->post('code')))) {
            $this->security_audit->log('mfa_desativacao_falhou', 'high', null, (int) $auth['user_id'], $auth['role']);
            $this->send_json(false, 'Senha ou código inválidos', null, 401);
        }
        $this->db->where('id', $auth['user_id'])->update('users', ['mfa_enabled' => 0, 'mfa_secret_enc' => null, 'mfa_recovery_hash' => null, 'mfa_last_step' => 0]);
        $this->security_audit->log('mfa_desativado', 'high', null, (int) $auth['user_id'], $auth['role']);
        $this->send_json(true, 'Verificação em duas etapas desativada');
    }

    public function do_register() {
        if ($this->input->method() !== 'post') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }

        $full_name       = sanitize_input(trim((string) $this->input->post('full_name')));
        $email           = sanitize_input(trim((string) $this->input->post('email')));
        $username        = sanitize_input(trim((string) $this->input->post('username')));
        $password        = (string) $this->input->post('password');
        $confirm_password = (string) $this->input->post('confirm_password');
        // Perfil definido pelo servidor — campos 'role'/'modalidade_acesso' do POST são ignorados.
        $policy = ifr_self_registration_policy();

        if ($full_name === '' || $email === '' || $username === '' || $password === '' || $confirm_password === '') {
            $this->send_json(false, 'Todos os campos são obrigatórios', null, 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->send_json(false, 'E-mail inválido', null, 400);
        }
        if (!preg_match('/^[a-zA-Z0-9._-]{3,100}$/', $username)) {
            $this->send_json(false, 'Usuário deve ter entre 3 e 100 caracteres (letras, números, ".", "_" ou "-")', null, 400);
        }
        if ($pwErr = $this->_password_error($password, $username, $email)) {
            $this->send_json(false, $pwErr, null, 400);
        }
        if ($password !== $confirm_password) {
            $this->send_json(false, 'A senha e a confirmação não coincidem', null, 400);
        }

        if ($this->User_model->exists_email_or_username($email, $username)) {
            $this->send_json(false, 'E-mail ou usuário já cadastrado', null, 409);
        }

        // Autocadastro = sempre estudante independente. Demais perfis só pelo
        // administrador (admin/Users::create/update).
        $this->security_audit->log('cadastro', 'info', ['modalidade' => $policy['modalidade_acesso'] ?? null]);
        $new_user_id = $this->User_model->create_user([
            'email'             => $email,
            'username'          => $username,
            'password_hash'     => password_hash($password, PASSWORD_BCRYPT),
            'full_name'         => $full_name,
            'role'              => $policy['role'],
            'modalidade_acesso' => $policy['modalidade_acesso'],
            'is_active'         => $policy['is_active'],
        ]);

        $this->send_json(true, $policy['message'], [
            'user_id'           => $new_user_id,
            'email'             => $email,
            'username'          => $username,
            'role'              => $policy['role'],
            'modalidade_acesso' => $policy['modalidade_acesso'],
            'is_active'         => (bool) $policy['is_active'],
        ]);
    }

    public function do_logout() {
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $session_token = $body['session_token']
            ?? $this->session->userdata('session_token')
            ?? $this->input->cookie('session_token')
            ?? '';

        if (!empty($session_token)) {
            $this->db->where('session_token', hash('sha256', $session_token))->update('user_sessions', ['logout_time' => date('Y-m-d H:i:s')]);
        }

        $this->security_audit->log('logout', 'info');
        $this->session->sess_destroy();
        $this->input->set_cookie(['name' => 'session_token', 'value' => '', 'expire' => -3600]);
        $this->input->set_cookie(['name' => 'user_id', 'value' => '', 'expire' => -3600]);

        $this->send_json(true, 'Logout realizado com sucesso');
    }

    public function do_change_password() {
        if ($this->input->method() !== 'post') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }

        $user_input       = $this->security->xss_clean(trim((string) $this->input->post('user_input')));
        $current_password = (string) $this->input->post('current_password');
        $new_password     = (string) $this->input->post('new_password');
        $confirm_password = (string) $this->input->post('confirm_password');

        if ($user_input === '' || $current_password === '' || $new_password === '' || $confirm_password === '') {
            $this->send_json(false, 'Todos os campos são obrigatórios', null, 400);
        }
        if ($pwErr = $this->_password_error($new_password, $user_input, $user_input)) {
            $this->send_json(false, $pwErr, null, 400);
        }
        if ($new_password !== $confirm_password) {
            $this->send_json(false, 'A nova senha e a confirmação não coincidem', null, 400);
        }
        if ($new_password === $current_password) {
            $this->send_json(false, 'A nova senha deve ser diferente da senha atual', null, 400);
        }

        $user = $this->User_model->get_by_email_or_username($user_input);
        if (!$user || (int) $user['is_active'] !== 1) {
            $this->send_json(false, 'Usuário não encontrado', null, 404);
        }
        if (!password_verify($current_password, $user['password_hash'])) {
            $this->User_model->record_failed_login($user['id']);
            $this->security_audit->log('troca_senha_falhou', 'warning', null, (int) $user['id'], $user['role']);
            $this->send_json(false, 'Senha atual incorreta', null, 401);
        }

        $this->User_model->update_password($user['id'], password_hash($new_password, PASSWORD_BCRYPT));
        $this->User_model->invalidate_open_sessions($user['id']);
        $this->security_audit->log('senha_alterada', 'warning', null, (int) $user['id'], $user['role']);

        $this->send_json(true, 'Senha alterada com sucesso! Faça login com sua nova senha.');
    }

    public function current_user() {
        $auth = $this->require_authentication_api();

        $user = $this->User_model->get_by_id($auth['user_id']);
        if (!$user) {
            $this->send_json(false, 'Usuário não encontrado', null, 404);
        }

        $this->send_json(true, 'Usuário carregado', [
            'full_name'         => $user['full_name'],
            'username'          => $user['username'],
            'role'              => $user['role'],
            'modalidade_acesso' => $user['modalidade_acesso'] ?? null,
        ]);
    }
}
