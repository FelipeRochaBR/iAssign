<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Class_service — regras de negócio de turmas (escopadas por professor).
 */
class Class_service {

    private $CI;
    private $repo;
    private $enrollments;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->model('repositories/Class_repository', 'classes');
        $this->CI->load->model('repositories/Enrollment_repository', 'classServiceEnrollments');
        $this->repo = $this->CI->classes;
        $this->enrollments = $this->CI->classServiceEnrollments;
    }

    public function list_for_professor($professorId) {
        return $this->repo->list_by_professor($professorId);
    }

    public function list_for_student($studentId) {
        return $this->repo->list_by_student($studentId);
    }

    public function create($professorId, array $input) {
        $nameInput = $input['class_name'] ?? '';
        $name = is_string($nameInput) ? trim($nameInput) : '';
        $description = $input['description'] ?? '';
        $schoolYear = $input['school_year'] ?? date('Y');
        $semester = $input['semester'] ?? 1;

        if (empty($name)) {
            throw new Api_exception('VALIDATION_ERROR', 'Nome é obrigatório', 422);
        }

        $id = $this->repo->create($professorId, $name, $description, $schoolYear, $semester);
        return ['class_id' => $id];
    }

    public function update($professorId, array $input) {
        $id = (int) ($input['class_id'] ?? 0);
        $this->_assert_owner($id, $professorId);

        $this->repo->update($id, $input['class_name'] ?? '', $input['description'] ?? '', $input['is_active'] ?? 1);
    }

    public function delete($professorId, $classId) {
        $this->_assert_owner($classId, $professorId);
        $this->repo->soft_delete($classId);
    }

    public function assert_owner($classId, $professorId) {
        $this->_assert_owner($classId, $professorId);
    }

    /** Lança 403 se $studentId não estiver matriculado (ativo) na turma $classId. */
    public function assert_student_member($classId, $studentId) {
        $studentIds = $this->enrollments->student_ids_in_class($classId);
        if (!in_array((int) $studentId, $studentIds, true)) {
            throw new Api_exception('FORBIDDEN', 'Acesso negado', 403);
        }
    }

    private function _assert_owner($classId, $professorId) {
        $class = $this->repo->find($classId);
        if (!$class || (int) $class['professor_id'] !== (int) $professorId) {
            throw new Api_exception('FORBIDDEN', 'Acesso negado', 403);
        }
    }
}
