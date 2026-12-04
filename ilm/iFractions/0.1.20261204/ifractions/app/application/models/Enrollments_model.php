<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Enrollments_model — porta php/professor/api/students.php.
 */
class Enrollments_model extends CI_Model {

    public function class_owner($class_id) {
        return $this->db->select('professor_id')->where('id', $class_id)->get('classes')->row_array();
    }

    /** Confirma que o aluno tem matrícula ativa em alguma turma deste professor — escopo usado por Students::activate(). */
    public function student_belongs_to_professor($professor_id, $student_id) {
        $sql = "SELECT 1
                  FROM enrollments e
                  JOIN classes c ON c.id = e.class_id
                  WHERE e.student_id = ? AND e.is_active = 1 AND c.professor_id = ?
                  LIMIT 1";
        return $this->db->query($sql, [$student_id, $professor_id])->num_rows() > 0;
    }

    /** Ativa/desativa a CONTA do aluno (users.is_active) — não confundir com enrollments.is_active. */
    public function set_student_account_active($student_id, $active) {
        $this->db->where('id', $student_id)->where('role', 'student')->update('users', ['is_active' => $active ? 1 : 0]);
        return $this->db->affected_rows();
    }

    public function list_students_in_class($class_id) {
        $sql = "SELECT e.id AS enrollment_id, u.id, u.full_name, u.email, u.username, u.is_active, e.enrollment_date,
                  (SELECT COUNT(*) FROM game_results WHERE student_id = u.id AND class_id = ?) as exercises,
                  (SELECT COUNT(*) FROM game_results WHERE student_id = u.id AND class_id = ? AND result = 'hit') as hits
                  FROM enrollments e
                  JOIN users u ON e.student_id = u.id
                  WHERE e.class_id = ? AND e.is_active = 1
                  ORDER BY u.full_name";
        return $this->db->query($sql, [$class_id, $class_id, $class_id])->result_array();
    }

    /**
     * Não filtra u.is_active aqui de propósito: um aluno recém-cadastrado
     * nasce inativo (aguardando ativação de um professor) e precisa aparecer
     * como "disponível" pra poder ser matriculado — senão o professor nunca
     * consegue achá-lo pra ativar. A matrícula em si não exige conta ativa.
     */
    public function list_available_students($class_id) {
        $sql = "SELECT u.id, u.full_name, u.email, u.username, u.is_active, u.modalidade_acesso
                  FROM users u
                  WHERE u.role = 'student'
                    AND NOT EXISTS (
                        SELECT 1
                        FROM enrollments en
                        INNER JOIN classes c ON c.id = en.class_id
                        WHERE en.student_id = u.id
                          AND en.is_active = 1
                          AND (
                              en.class_id = ?
                              OR (
                                  c.school_year IS NOT NULL
                                  AND c.school_year = (SELECT school_year FROM classes WHERE id = ?)
                              )
                          )
                    )
                  ORDER BY u.full_name";
        return $this->db->query($sql, [$class_id, $class_id])->result_array();
    }

    public function enroll_students($class_id, array $student_ids) {
        $enrolled = 0;
        foreach ($student_ids as $student_id) {
            // Reativa uma matrícula removida antes (soft delete) em vez de a ignorar.
            $this->db->query(
                'INSERT INTO enrollments (class_id, student_id, is_active) VALUES (?, ?, 1)
                 ON DUPLICATE KEY UPDATE enrollment_date = IF(is_active = 1, enrollment_date, CURRENT_TIMESTAMP),
                                         is_active = 1',
                [$class_id, $student_id]
            );
            if ($this->db->affected_rows() > 0) {
                $enrolled++;
            }
        }
        if ($student_ids) {
            // Ao entrar numa turma, o estudante passa a ser gerido pelo professor.
            $this->db->where_in('id', $student_ids)->where('role', 'student')
                ->update('users', ['modalidade_acesso' => 'turma']);
        }
        return $enrolled;
    }

    /** Cria a conta de um estudante vinculado (cadastro feito pelo professor). */
    public function create_linked_student(array $data) {
        $this->db->insert('users', [
            'email'             => $data['email'],
            'username'          => $data['username'],
            'full_name'         => $data['full_name'],
            'password_hash'     => password_hash($data['password'], PASSWORD_BCRYPT),
            'role'              => 'student',
            'modalidade_acesso' => 'turma',
            'is_active'         => 1,
        ]);
        return (int) $this->db->insert_id();
    }

    public function get_enrollment_full($enrollment_id) {
        return $this->db->select('e.id, e.class_id, e.student_id, c.professor_id')
            ->from('enrollments e')->join('classes c', 'c.id = e.class_id')
            ->where('e.id', $enrollment_id)->get()->row_array();
    }

    /** Sem nenhuma matrícula ativa, o estudante volta a estudar de forma independente. */
    public function sync_student_modalidade($student_id) {
        $has = $this->db->where('student_id', $student_id)->where('is_active', 1)->count_all_results('enrollments') > 0;
        $this->db->where('id', $student_id)->where('role', 'student')
            ->update('users', ['modalidade_acesso' => $has ? 'turma' : 'independente']);
    }

    public function get_enrollment($enrollment_id) {
        return $this->db->select('class_id, student_id')->where('id', $enrollment_id)->get('enrollments')->row_array();
    }

    public function classes_ownership_map($class_id_a, $class_id_b) {
        $rows = $this->db->select('id, professor_id')
            ->where_in('id', [$class_id_a, $class_id_b])
            ->get('classes')
            ->result_array();
        $map = [];
        foreach ($rows as $row) {
            $map[$row['id']] = $row['professor_id'];
        }
        return $map;
    }

    public function destination_has_enrollment($class_id, $student_id) {
        return $this->db->where('class_id', $class_id)
            ->where('student_id', $student_id)
            ->where('is_active', 1)
            ->get('enrollments')
            ->num_rows() > 0;
    }

    public function transfer($enrollment_id, $new_class_id) {
        $this->db->where('id', $enrollment_id)->update('enrollments', ['class_id' => $new_class_id]);
        return $this->db->affected_rows();
    }

    public function soft_remove($enrollment_id) {
        $this->db->where('id', $enrollment_id)->update('enrollments', ['is_active' => 0]);
        return $this->db->affected_rows();
    }
}
