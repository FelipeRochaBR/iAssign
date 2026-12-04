<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * ErrorRecoveryAttempt_repository — acesso a dados puro sobre
 * `error_recovery_attempts`, que fecha o ciclo do chatbot socrático: uma
 * linha 'pending' é criada quando a conversa avança o suficiente
 * (TutorIa_service::chat()) e resolvida para 'recovered'/'not_recovered'
 * quando o aluno joga de novo o mesmo jogo/operador (GameResult_service::save()
 * / Save.php).
 */
class ErrorRecoveryAttempt_repository extends CI_Model {

    public function create($errorPatternId, $conversationId) {
        $this->db->insert('error_recovery_attempts', [
            'error_pattern_id' => $errorPatternId,
            'conversation_id'  => $conversationId,
            'status'           => 'pending',
        ]);
        return $this->db->insert_id();
    }

    /** Já existe alguma tentativa (pending ou resolvida) registrada para esta conversa? */
    public function exists_for_conversation($conversationId) {
        return (bool) $this->db->where('conversation_id', $conversationId)
            ->count_all_results('error_recovery_attempts');
    }

    /**
     * Tentativa pendente mais recente do aluno para o mesmo jogo/operador —
     * usada ao gravar um novo game_results para saber se ele fecha o ciclo de
     * alguma recuperação em andamento.
     */
    public function find_pending_for_student_game($studentId, $gameName, $operator) {
        $row = $this->db->select('era.*')
            ->from('error_recovery_attempts era')
            ->join('error_patterns ep', 'ep.id = era.error_pattern_id')
            ->join('game_results gr', 'gr.id = ep.game_result_id')
            ->where('gr.student_id', $studentId)
            ->where('gr.game_name', $gameName)
            ->where('gr.operator', $operator)
            ->where('era.status', 'pending')
            ->order_by('era.created_at', 'DESC')
            ->limit(1)
            ->get()
            ->row_array();
        return $row ?: null;
    }

    public function resolve($id, $retryGameResultId, $status) {
        $this->db->where('id', $id)->update('error_recovery_attempts', [
            'retry_game_result_id' => $retryGameResultId,
            'status'                => $status,
            'resolved_at'           => date('Y-m-d H:i:s'),
        ]);
        $affected = $this->db->affected_rows();
        // Acertou ao tentar de novo no jogo: o erro passa a "superado" (estado de aprendizagem do tutor socrático)
        if ($status === 'recovered') {
            $this->db->query(
                "UPDATE error_patterns ep JOIN error_recovery_attempts era ON era.error_pattern_id = ep.id
                    SET ep.status = 'superado', ep.resolved_at = NOW()
                  WHERE era.id = ? AND ep.status <> 'superado'",
                [(int) $id]
            );
        }
        return $affected;
    }

    /** Status mais recente por error_pattern_id — usado na lista de "Exercícios para Revisar". */
    public function latest_status_by_error_pattern($errorPatternId) {
        $row = $this->db->select('status')
            ->where('error_pattern_id', $errorPatternId)
            ->order_by('created_at', 'DESC')
            ->limit(1)
            ->get('error_recovery_attempts')
            ->row_array();
        return $row ? $row['status'] : null;
    }
}
