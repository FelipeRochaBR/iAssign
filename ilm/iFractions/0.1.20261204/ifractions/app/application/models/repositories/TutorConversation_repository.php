<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * TutorConversation_repository — acesso a dados puro para as conversas do
 * Tutor IA (ia_fraction_conversations, ia_fraction_messages). Guarda também o
 * estado do diálogo pedagógico (hint_level/turn_count) que o grafo do
 * LangGraph em python/tutor_graph.py reconstrói a cada chamada — o serviço
 * Python é stateless, esta tabela é a fonte de verdade.
 */
class TutorConversation_repository extends CI_Model {

    public function find_by_session(string $sessionId): ?array {
        $row = $this->db->where('session_id', $sessionId)->get('ia_fraction_conversations')->row_array();
        return $row ?: null;
    }

    /**
     * Conversa ativa mais recente para um usuário (aluno OU professor — a
     * coluna student_id é users.id reusado, participant_role desambigua,
     * mesma convenção já usada no resto do sistema).
     */
    public function find_active(int $userId, string $participantRole, ?int $gameResultId): ?array {
        $this->db->where('student_id', $userId)->where('participant_role', $participantRole);
        $gameResultId === null
            ? $this->db->where('game_result_id', null)
            : $this->db->where('game_result_id', $gameResultId);
        $row = $this->db->order_by('updated_at', 'DESC')->limit(1)->get('ia_fraction_conversations')->row_array();
        return $row ?: null;
    }

    public function create(int $studentId, string $sessionId, ?int $gameResultId, string $participantRole = 'student'): int {
        $this->db->insert('ia_fraction_conversations', [
            'student_id'       => $studentId,
            'session_id'       => $sessionId,
            'game_result_id'   => $gameResultId,
            'participant_role' => $participantRole,
        ]);
        return $this->db->insert_id();
    }

    public function touch(int $conversationId): void {
        $this->db->where('id', $conversationId)->update('ia_fraction_conversations', [
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function update_dialogue_state(int $conversationId, int $hintLevel, int $turnCount): void {
        $this->db->where('id', $conversationId)->update('ia_fraction_conversations', [
            'hint_level' => $hintLevel,
            'turn_count' => $turnCount,
        ]);
    }

    public function save_message(int $conversationId, string $senderRole, string $message, string $messageType = 'question'): int {
        $this->db->insert('ia_fraction_messages', [
            'conversation_id' => $conversationId,
            'sender_role'     => $senderRole,
            'message'         => $message,
            'message_type'    => $messageType,
        ]);
        return $this->db->insert_id();
    }

    public function messages_for_conversation(int $conversationId, ?int $limit = null): array {
        $this->db->where('conversation_id', $conversationId)->order_by('created_at', 'ASC');
        if ($limit !== null) {
            $this->db->limit($limit);
        }
        return $this->db->get('ia_fraction_messages')->result_array();
    }

    /** @throws Api_exception se a conversa não existir ou não pertencer a este usuário. */
    public function assert_owned(int $conversationId, int $userId): array {
        $row = $this->db->where('id', $conversationId)->get('ia_fraction_conversations')->row_array();
        if (!$row || (int) $row['student_id'] !== $userId) {
            throw new Api_exception('FORBIDDEN', 'Conversa não encontrada ou não pertence a este usuário', 403);
        }
        return $row;
    }
}
