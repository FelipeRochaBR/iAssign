<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * GameResult_repository — acesso a dados puro sobre `game_results` e as
 * tabelas de log opcionais (`padroes_erro`, `progresso_etapa`) referenciadas
 * pelo sistema original mas ausentes do schema atual — falha graciosamente,
 * assim como o php/save.php original.
 */
class GameResult_repository extends CI_Model {

    public function create(array $data) {
        $this->db->insert('game_results', $data);
        return $this->db->insert_id();
    }

    public function stats_for_student($studentId) {
        $sql = "SELECT COUNT(*) as total_attempts,
                       SUM(CASE WHEN result = 'hit' THEN 1 ELSE 0 END) as total_hits,
                       SUM(CASE WHEN result = 'error' THEN 1 ELSE 0 END) as total_errors
                  FROM game_results WHERE student_id = ?";
        $row = $this->db->query($sql, [$studentId])->row_array();
        return $row ?: ['total_attempts' => 0, 'total_hits' => 0, 'total_errors' => 0];
    }

    public function performance_by_game($studentId) {
        $sql = "SELECT game_name, COUNT(*) as total,
                       SUM(CASE WHEN result = 'hit' THEN 1 ELSE 0 END) as hits
                  FROM game_results WHERE student_id = ?
                  GROUP BY game_name ORDER BY total DESC";
        return $this->db->query($sql, [$studentId])->result_array();
    }

    public function recent_activities($studentId, $limit) {
        $sql = "SELECT game_name, result, game_difficulty, operator, created_at
                  FROM game_results WHERE student_id = ?
                  ORDER BY created_at DESC LIMIT ?";
        return $this->db->query($sql, [$studentId, $limit])->result_array();
    }

    public function log_error_event($conn, $studentId, $etapa, $message, $details, $tipoErro, $origem) {
        $stmt = $conn->prepare("INSERT INTO `padroes_erro` (`student_id`, `etapa`, `tipo_erro`, `mensagem`, `detalhes`, `origem`) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt) return false;
        $stmt->bind_param('isssss', $studentId, $etapa, $tipoErro, $message, $details, $origem);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function log_progress_event($conn, $studentId, $etapa, $progresso, $status, $details, $gameName) {
        $stmt = $conn->prepare("INSERT INTO `progresso_etapa` (`student_id`, `game_name`, `etapa`, `progresso`, `status`, `detalhes`) VALUES (?, ?, ?, ?, ?, ?)");
        if (!$stmt) return false;
        $stmt->bind_param('ississ', $studentId, $gameName, $etapa, $progresso, $status, $details);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public function find($gameResultId) {
        $row = $this->db->where('id', $gameResultId)->get('game_results')->row_array();
        return $row ?: null;
    }

    public function find_owned_by_student($gameResultId, $studentId) {
        $sql = "SELECT id, game_name, operator, game_mode, game_difficulty, result, details
                  FROM game_results WHERE id = ? AND student_id = ? LIMIT 1";
        $row = $this->db->query($sql, [$gameResultId, $studentId])->row_array();
        return $row ?: null;
    }
}
