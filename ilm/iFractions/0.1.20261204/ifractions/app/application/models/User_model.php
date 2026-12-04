<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * User_model
 * LInE - Free Education, Private Data
 *
 * Porta a lógica de php/auth/*.php e php/auth_middleware.php para o Query Builder do CI3.
 */
class User_model extends CI_Model {

    // Não filtra is_active aqui — Auth::do_login() precisa distinguir "senha
    // errada" de "conta ainda não ativada" (mensagens diferentes), o que exige
    // primeiro achar o usuário e só depois checar o status da conta.
    public function get_by_credentials($user_input) {
        return $this->db->group_start()
                ->where('email', $user_input)
                ->or_where('username', $user_input)
            ->group_end()
            ->limit(1)
            ->get('users')
            ->row_array();
    }

    public function exists_email_or_username($email, $username) {
        return $this->db->where('email', $email)
            ->or_where('username', $username)
            ->limit(1)
            ->get('users')
            ->row_array();
    }

    public function create_user($data) {
        $this->db->insert('users', $data);
        return $this->db->insert_id();
    }

    public function get_by_id($id) {
        return $this->db->where('id', $id)->get('users')->row_array();
    }

    public function get_by_email_or_username($user_input) {
        return $this->db->group_start()
                ->where('email', $user_input)
                ->or_where('username', $user_input)
            ->group_end()
            ->limit(1)
            ->get('users')
            ->row_array();
    }

    public function update_password($user_id, $password_hash) {
        $this->db->where('id', $user_id)->update('users', ['password_hash' => $password_hash]);
        return $this->db->affected_rows();
    }

    /** Incrementa tentativas falhas; bloqueia por 15min ao atingir 5. */
    public function record_failed_login($user_id) {
        $this->db->set('failed_login_attempts', 'failed_login_attempts + 1', false)
            ->where('id', $user_id)->update('users');
        $row = $this->db->select('failed_login_attempts')->where('id', $user_id)->get('users')->row_array();
        if ($row && (int) $row['failed_login_attempts'] >= 5) {
            $this->db->where('id', $user_id)->update('users', [
                'locked_until' => date('Y-m-d H:i:s', time() + 15 * 60),
            ]);
        }
    }

    public function reset_failed_login($user_id) {
        $this->db->where('id', $user_id)->update('users', [
            'failed_login_attempts' => 0,
            'locked_until'          => null,
        ]);
    }

    // ── Sessões (user_sessions) ─────────────────────────────────────────────

    public function invalidate_open_sessions($user_id) {
        $this->db->where('user_id', $user_id)
            ->where('logout_time IS NULL', null, false)
            ->update('user_sessions', ['logout_time' => date('Y-m-d H:i:s')]);
    }

    /**
     * session_token é gravado como hash SHA-256 (nunca em texto puro), mesmo
     * esquema já usado nos refresh tokens JWT (Auth_service.php). O valor
     * puro só existe no cookie do navegador, nunca no banco.
     */
    public function create_session($user_id, $token, $ip, $user_agent) {
        $this->db->insert('user_sessions', [
            'user_id'    => $user_id,
            'session_token' => hash('sha256', $token),
            'ip_address' => $ip,
            'user_agent' => $user_agent,
        ]);
        return $this->db->insert_id();
    }

    public function verify_session($user_id, $token) {
        return $this->db->where('user_id', $user_id)
            ->where('session_token', hash('sha256', $token))
            ->where('logout_time IS NULL', null, false)
            ->limit(1)
            ->get('user_sessions')
            ->row_array();
    }

    public function touch_session($user_id, $token) {
        $this->db->where('user_id', $user_id)
            ->where('session_token', hash('sha256', $token))
            ->update('user_sessions', ['last_activity' => date('Y-m-d H:i:s')]);
    }

    public function restore_from_cookie($user_id, $token) {
        return $this->db->select('u.id, u.email, u.username, u.full_name, u.role')
            ->from('user_sessions us')
            ->join('users u', 'u.id = us.user_id')
            ->where('us.user_id', $user_id)
            ->where('us.session_token', hash('sha256', $token))
            ->where('us.logout_time IS NULL', null, false)
            ->limit(1)
            ->get()
            ->row_array();
    }

    public function logout_session($user_id, $token) {
        $this->db->where('user_id', $user_id)
            ->where('session_token', hash('sha256', $token))
            ->update('user_sessions', ['logout_time' => date('Y-m-d H:i:s')]);
    }
}
