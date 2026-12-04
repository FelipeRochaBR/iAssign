<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Enrollment_service — regras de negócio de matrículas.
 */
class Enrollment_service {

    private $CI;
    private $repo;
    private $classService;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->model('repositories/Enrollment_repository', 'enrollments');
        $this->repo = $this->CI->enrollments;
        $this->CI->load->library('services/Class_service', null, 'classService');
        $this->classService = $this->CI->classService;
    }

    public function list_students($professorId, $classId) {
        $this->classService->assert_owner($classId, $professorId);
        return $this->repo->list_students_in_class($classId);
    }

    public function available_students($professorId, $classId) {
        $this->classService->assert_owner($classId, $professorId);
        return $this->repo->list_available_students($classId);
    }

    public function enroll($professorId, $classId, array $studentIds) {
        $this->classService->assert_owner($classId, $professorId);

        $studentIds = array_values(array_filter(array_map('intval', $studentIds), fn($id) => $id > 0));
        if (empty($studentIds)) {
            throw new Api_exception('VALIDATION_ERROR', 'Nenhum aluno selecionado para matrícula', 422);
        }

        $enrolled = $this->repo->enroll_students($classId, $studentIds);
        if ($enrolled === 0) {
            throw new Api_exception('CONFLICT', 'Nenhum aluno foi matriculado. Eles já podem estar inscritos ou há erro no envio.', 409);
        }
        return ['enrolled' => $enrolled];
    }

    public function transfer($professorId, $enrollmentId, $newClassId) {
        if ($enrollmentId <= 0 || $newClassId <= 0) {
            throw new Api_exception('VALIDATION_ERROR', 'Matrícula e turma de destino são obrigatórias', 422);
        }

        $enrollment = $this->repo->find($enrollmentId);
        if (!$enrollment) {
            throw new Api_exception('NOT_FOUND', 'Matrícula não encontrada', 404);
        }

        $this->classService->assert_owner($enrollment['class_id'], $professorId);
        $this->classService->assert_owner($newClassId, $professorId);

        if ((int) $enrollment['class_id'] === $newClassId) {
            throw new Api_exception('VALIDATION_ERROR', 'O aluno já está matriculado nessa turma', 422);
        }
        if ($this->repo->destination_has_enrollment($newClassId, $enrollment['student_id'])) {
            throw new Api_exception('CONFLICT', 'O aluno já está matriculado na turma de destino', 409);
        }

        $this->repo->transfer($enrollmentId, $newClassId);
    }

    public function remove($enrollmentId) {
        if ($enrollmentId <= 0) {
            throw new Api_exception('VALIDATION_ERROR', 'Ação não permitida', 422);
        }
        $this->repo->soft_remove($enrollmentId);
    }
}
