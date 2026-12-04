<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Enrollment_repository — acesso a dados puro sobre `enrollments`.
 */
class Enrollment_repository extends CI_Model {

    public function list_students_in_class($classId) {
        $sql = "SELECT e.id AS enrollment_id, u.id, u.full_name, u.email, u.username, e.enrollment_date,
                  (SELECT COUNT(*) FROM game_results WHERE student_id = u.id AND class_id = ?) as exercises,
                  (SELECT COUNT(*) FROM game_results WHERE student_id = u.id AND class_id = ? AND result = 'hit') as hits
                  FROM enrollments e
                  JOIN users u ON e.student_id = u.id
                  WHERE e.class_id = ? AND e.is_active = 1
                  ORDER BY u.full_name";
        return $this->db->query($sql, [$classId, $classId, $classId])->result_array();
    }

    public function list_available_students($classId) {
        $sql = "SELECT u.id, u.full_name, u.email, u.username
                  FROM users u
                  WHERE u.role = 'student' AND u.is_active = 1
                    AND NOT EXISTS (
                        SELECT 1 FROM enrollments en
                        INNER JOIN classes c ON c.id = en.class_id
                        WHERE en.student_id = u.id AND en.is_active = 1
                          AND (en.class_id = ? OR (c.school_year IS NOT NULL AND c.school_year = (SELECT school_year FROM classes WHERE id = ?)))
                    )
                  ORDER BY u.full_name";
        return $this->db->query($sql, [$classId, $classId])->result_array();
    }

    public function enroll_students($classId, array $studentIds) {
        $enrolled = 0;
        foreach ($studentIds as $studentId) {
            $this->db->query('INSERT IGNORE INTO enrollments (class_id, student_id, is_active) VALUES (?, ?, 1)', [$classId, $studentId]);
            if ($this->db->affected_rows() > 0) $enrolled++;
        }
        return $enrolled;
    }

    public function professor_can_view_student($professorId, $studentId) {
        $sql = "SELECT 1 FROM enrollments e
                  JOIN classes c ON c.id = e.class_id
                  WHERE e.student_id = ? AND e.is_active = 1 AND c.professor_id = ?
                  LIMIT 1";
        return (bool) $this->db->query($sql, [$studentId, $professorId])->row_array();
    }

    public function student_ids_in_class($classId) {
        $rows = $this->db->select('student_id')->where('class_id', $classId)->where('is_active', 1)
            ->get('enrollments')->result_array();
        return array_map(fn($r) => (int) $r['student_id'], $rows);
    }

    public function find($enrollmentId) {
        $row = $this->db->where('id', $enrollmentId)->get('enrollments')->row_array();
        return $row ?: null;
    }

    public function destination_has_enrollment($classId, $studentId) {
        return $this->db->where('class_id', $classId)->where('student_id', $studentId)->where('is_active', 1)
            ->get('enrollments')->num_rows() > 0;
    }

    public function transfer($enrollmentId, $newClassId) {
        $this->db->where('id', $enrollmentId)->update('enrollments', ['class_id' => $newClassId]);
        return $this->db->affected_rows();
    }

    public function soft_remove($enrollmentId) {
        $this->db->where('id', $enrollmentId)->update('enrollments', ['is_active' => 0]);
        return $this->db->affected_rows();
    }
}
