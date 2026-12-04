<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * User_repository — acesso a dados puro sobre `users`. Sem regra de negócio.
 */
class User_repository extends CI_Model {

    public function find($id) {
        $row = $this->db->where('id', $id)->get('users')->row_array();
        return $row ?: null;
    }

    // Não filtra is_active — Auth_service::login() precisa achar a conta mesmo
    // inativa para devolver a mensagem certa ("aguardando ativação"), em vez
    // de confundir com credencial errada.
    public function find_by_credentials($userInput) {
        $row = $this->db
            ->group_start()->where('email', $userInput)->or_where('username', $userInput)->group_end()
            ->limit(1)->get('users')->row_array();
        return $row ?: null;
    }

    public function find_by_email_or_username($userInput) {
        $row = $this->db->group_start()->where('email', $userInput)->or_where('username', $userInput)->group_end()
            ->limit(1)->get('users')->row_array();
        return $row ?: null;
    }

    public function exists_email_or_username($email, $username) {
        return (bool) $this->db->where('email', $email)->or_where('username', $username)
            ->limit(1)->get('users')->row_array();
    }

    public function create(array $data) {
        $this->db->insert('users', $data);
        return $this->db->insert_id();
    }

    public function update($id, array $data) {
        $this->db->where('id', $id)->update('users', $data);
        return $this->db->affected_rows();
    }

    public function list_all($limit = 100) {
        return $this->db->select('id, email, username, full_name, role, is_active, created_at')
            ->order_by('created_at', 'DESC')->limit($limit)->get('users')->result_array();
    }

    public function active_student_ids() {
        $rows = $this->db->select('id')->where('role', 'student')->where('is_active', 1)->get('users')->result_array();
        return array_map(fn($r) => (int) $r['id'], $rows);
    }

    /** Incrementa tentativas falhas; bloqueia por 15min ao atingir 5. */
    public function record_failed_login($userId) {
        $this->db->set('failed_login_attempts', 'failed_login_attempts + 1', false)
            ->where('id', $userId)->update('users');
        $row = $this->db->select('failed_login_attempts')->where('id', $userId)->get('users')->row_array();
        if ($row && (int) $row['failed_login_attempts'] >= 5) {
            $this->db->where('id', $userId)->update('users', [
                'locked_until' => date('Y-m-d H:i:s', time() + 15 * 60),
            ]);
        }
    }

    public function reset_failed_login($userId) {
        $this->db->where('id', $userId)->update('users', [
            'failed_login_attempts' => 0,
            'locked_until'          => null,
        ]);
    }
}
