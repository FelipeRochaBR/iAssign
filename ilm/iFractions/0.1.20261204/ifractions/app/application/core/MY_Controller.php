<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Auth_Controller
 * LInE - Free Education, Private Data
 *
 * Porta a lógica de php/auth_middleware.php (checkAuthentication/requireAuthentication/
 * requireAuthenticationAPI) para uma base controller do CI3. Usa a Session library do
 * CI3 (não a sessão nativa do PHP) + fallback por cookie "lembrar-me", com o mesmo
 * comportamento do sistema original: o header Authorization enviado pelo front-end não
 * é lido (o sistema original também nunca o lia — autenticação sempre foi por cookie).
 */
class Auth_Controller extends CI_Controller {

    public function __construct() {
        parent::__construct();
        ifr_sync_db_timezone($this->db); // PHP e MySQL no mesmo fuso (ver index.php)
        $this->load->library('security_audit');
        $this->load->library('ifr_guard');
        $this->ifr_guard->run();         // HTTPS, CORS restrito, CSRF (origem), host e rate limiting
        $this->load->model('User_model');
    }

    /**
     * @param string|array|null $required_role
     * @return array|false
     */
    protected function check_authentication($required_role = null, $allow_mfa_pending = false) {
        // login em duas etapas (MFA): enquanto o segundo fator não foi cumprido, a sessão NÃO vale como autenticada
        if (!$allow_mfa_pending && $this->session->userdata('mfa_pending')) {
            return false;
        }
        $user = $this->_check_ci_session($required_role);
        if ($user !== false) {
            return $user;
        }
        return $this->_check_remember_cookie($required_role);
    }

    private function _check_ci_session($required_role) {
        $user_id       = $this->session->userdata('user_id');
        $session_token = $this->session->userdata('session_token');

        if (!$user_id || !$session_token) {
            return false;
        }

        $row = $this->User_model->verify_session($user_id, $session_token);
        if (!$row) {
            return false;
        }

        $this->User_model->touch_session($user_id, $session_token);

        $role = $this->session->userdata('role');
        if ($required_role !== null && !$this->_role_allowed($role, $required_role)) {
            return false;
        }

        return [
            'user_id'       => $user_id,
            'email'         => $this->session->userdata('email'),
            'username'      => $this->session->userdata('username'),
            'full_name'     => $this->session->userdata('full_name'),
            'role'          => $role,
            'session_token' => $session_token,
        ];
    }

    private function _check_remember_cookie($required_role) {
        $token   = $this->input->cookie('session_token');
        $user_id = $this->input->cookie('user_id');

        if (!$token || !$user_id) {
            return false;
        }

        $row = $this->User_model->restore_from_cookie($user_id, $token);
        if (!$row) {
            return false;
        }

        if ($required_role !== null && !$this->_role_allowed($row['role'], $required_role)) {
            return false;
        }

        // Restaura a sessão do CI3 a partir do cookie "lembrar-me"
        $this->session->set_userdata([
            'user_id'       => $row['id'],
            'email'         => $row['email'],
            'username'      => $row['username'],
            'full_name'     => $row['full_name'],
            'role'          => $row['role'],
            'session_token' => $token,
        ]);

        return [
            'user_id'       => $row['id'],
            'email'         => $row['email'],
            'username'      => $row['username'],
            'full_name'     => $row['full_name'],
            'role'          => $row['role'],
            'session_token' => $token,
        ];
    }

    private function _role_allowed($role, $required_role) {
        $allowed = is_array($required_role) ? $required_role : [$required_role];
        return in_array($role, $allowed, true);
    }

    /**
     * Para controllers de página: redireciona para o login estático se não autenticado.
     */
    protected function require_authentication($required_role = null) {
        $user = $this->check_authentication($required_role);
        if (!$user) {
            header('Location: ' . rtrim(config_item('static_root_url'), '/') . '/login.html');
            exit;
        }
        return $user;
    }

    /**
     * Libera a trava do arquivo de sessão do PHP. Sem isto, uma requisição longa
     * (Llama em CPU: 1–2 min; indexação de PDF) bloqueia TODAS as outras do mesmo
     * usuário até terminar — ex.: o painel de exercícios do jogo ficava em
     * "Carregando…" enquanto o Tutor IA respondia. Chamar só depois da autenticação:
     * a sessão continua legível, mas nada mais é gravado nela nesta requisição.
     */
    protected function release_session_lock() {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    /**
     * Para controllers de API: responde 401 em JSON se não autenticado.
     */
    protected function require_authentication_api($required_role = null) {
        $user = $this->check_authentication($required_role);
        if (!$user) {
            $this->send_json(false, 'Não autenticado', null, 401);
        }
        return $user;
    }

    /**
     * Mesmo envelope JSON de php/config.php::sendJsonResponse().
     */
    protected function send_json($success, $message, $data = null, $http_code = 200) {
        $response = ['success' => $success, 'message' => $message];
        if ($data !== null) {
            $response['data'] = $data;
        }
        $this->output
            ->set_status_header($http_code)
            ->set_content_type('application/json')
            ->set_output(json_encode($response));
        // sendJsonResponse() original encerrava a execução imediatamente com exit;
        // _display() força o CI3 a enviar a saída AGORA (ele normalmente só envia
        // no fim do ciclo do front controller) antes de encerrarmos o processo.
        $this->output->_display();
        exit;
    }
}
