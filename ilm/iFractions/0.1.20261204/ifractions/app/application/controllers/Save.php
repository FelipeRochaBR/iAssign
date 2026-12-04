<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/domain/ErrorClassifier.php';

/**
 * Save — porta php/save.php.
 *
 * Chamado pelo JS dos jogos a cada exercício concluído. Resposta em TEXTO
 * PLANO (não JSON) — igual ao
 * original — porque o JS do jogo só verifica response.ok / response.text(),
 * nunca faz JSON.parse() na resposta.
 *
 * Requer apenas uma sessão válida (qualquer papel), sem escopo de role —
 * mesmo comportamento do save.php original.
 */
class Save extends Auth_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/Bkt_service', null, 'bktService');
    }

    public function index() {
        $auth = $this->check_authentication();
        if (!$auth) {
            $this->output->set_status_header(401)->set_output('Not authenticated');
            $this->output->_display();
            exit;
        }

        $student_id = (int) $auth['user_id'];
        $conn = $this->db->conn_id;

        $game_name  = substr($this->input->get_post('line_game') ?? 'unknown', 0, 50);
        $game_mode  = substr($this->input->get_post('line_mode') ?? '', 0, 20);
        $operator   = substr($this->input->get_post('line_oper') ?? '', 0, 10);
        $difficulty = (int) ($this->input->get_post('line_leve') ?? 1);
        $result_raw = $this->input->get_post('line_resu') ?? 'false';
        $time_spent = (int) ($this->input->get_post('line_time') ?? 0);
        $details    = substr($this->input->get_post('line_deta') ?? '', 0, 500);
        $language   = substr($this->input->get_post('line_lang') ?? '', 0, 10);
        $host_ip    = $this->input->ip_address();

        $result = ($result_raw === 'true') ? 'hit' : 'error';

        $stmt = $conn->prepare(
            "INSERT INTO game_results
             (student_id, game_name, game_mode, game_difficulty, operator, result, time_spent, details, language, host_ip)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param(
            "issississs",
            $student_id, $game_name, $game_mode, $difficulty,
            $operator, $result, $time_spent,
            $details, $language, $host_ip
        );

        if ($stmt->execute()) {
            $gameResultId = $conn->insert_id;

            $stageName   = $game_name ?: 'unknown';
            $percentage  = ($result === 'hit') ? 100 : (($result === 'timeout') ? 25 : 0);
            $status      = ($result === 'hit') ? 'completed' : (($result === 'timeout') ? 'timeout' : 'error');
            $detailsText = $details !== '' ? $details : 'Resultado salvo pelo jogo';

            $this->log_progress_event($conn, $student_id, $stageName, $percentage, $status, $detailsText, $game_name);

            if ($result !== 'hit') {
                $errorType = ($result === 'timeout') ? 'timeout' : 'game_error';
                $errorMessage = ($result === 'timeout')
                    ? 'Tempo esgotado na etapa do jogo'
                    : 'Resposta incorreta registrada na etapa do jogo';
                $this->log_error_event($conn, $student_id, $stageName, $errorMessage, $detailsText, $errorType, 'save.php');

                ec_classify_and_store($conn, $gameResultId);
            }

            // BKT: atualiza P(L) do aluno na habilidade do exercício, acerto ou erro.
            $conceptId = ec_map_concept_id($conn, $game_name, $operator);
            $bktResult = null;
            if ($conceptId !== null) {
                $bktResult = $this->bktService->update($student_id, $conceptId, $result, $gameResultId);
            }

            // Neo4j: mirror-write da tentativa/domínio (camada pedagógica adicional, em
            // paralelo ao MySQL). Nunca deve derrubar a gravação principal — silencioso.
            if ($conceptId !== null) {
                try {
                    if (!isset($this->neo4jKg)) {
                        $this->load->library('services/Neo4jKnowledgeGraph_service', null, 'neo4jKg');
                    }
                    $this->neo4jKg->recordAttempt([
                        'alunoId' => $student_id, 'tentativaId' => $gameResultId, 'conceitoId' => $conceptId,
                        'gameName' => $game_name, 'operador' => $operator, 'dificuldade' => $difficulty,
                        'resultado' => $result, 'dataHora' => date('c'),
                        'erro' => $result !== 'hit' ? $this->get_error_info($conn, $gameResultId) : null,
                    ]);
                    if ($bktResult) {
                        $this->neo4jKg->updateMastery($student_id, $conceptId, $bktResult['p_know_before'], $bktResult['p_know_after']);
                    }
                } catch (\Throwable $e) {
                    log_message('error', 'Neo4j mirror-write falhou (game_result_id=' . $gameResultId . '): ' . $e->getMessage());
                }
            }

            // Exercício adaptativo pendente com esta configuração? Conta a tentativa (acerto conclui).
            try {
                if (!isset($this->graphKtSave)) $this->load->library('services/GraphKt_service', null, 'graphKtSave');
                $this->graphKtSave->register_game_attempt((int) $student_id, (string) $game_name, (string) $operator, (int) $difficulty, $result, (int) $gameResultId, (string) $game_mode);
            } catch (\Throwable $e) {
                log_message('error', 'Exercício adaptativo não atualizado (game_result_id=' . $gameResultId . '): ' . $e->getMessage());
            }

            // Fecha o ciclo do chatbot socrático: se o aluno tinha uma tentativa de
            // recuperação pendente para este mesmo jogo/operador, esta nova jogada resolve.
            $this->resolve_pending_recovery($conn, $student_id, $game_name, $operator, $gameResultId, $result);

            $stmt->close();
            $this->output->set_output('Saved.');
            $this->output->_display();
            exit;
        }

        $errorMessage = 'Erro ao salvar resultado de jogo';
        $this->log_error_event($conn, $student_id, $game_name, $errorMessage, $details, 'save_game_result', 'save.php');
        $stmt->close();
        $this->output->set_status_header(500)->set_output('Error saving result.');
        $this->output->_display();
        exit;
    }

    /**
     * Grava em `padroes_erro` — tabela referenciada pelo sistema original mas
     * ausente do schema atual; falha graciosamente (mesmo comportamento de
     * php/save.php: $stmt é false, retorna sem quebrar o fluxo principal).
     */
    private function log_error_event($conn, $studentId, $etapa, $message, $details, $tipoErro, $origem) {
        $stmt = $conn->prepare(
            "INSERT INTO `padroes_erro` (`student_id`, `etapa`, `tipo_erro`, `mensagem`, `detalhes`, `origem`) VALUES (?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('isssss', $studentId, $etapa, $tipoErro, $message, $details, $origem);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    /**
     * Grava em `progresso_etapa` — mesma situação de log_error_event() acima
     * (tabela ausente do schema atual, falha graciosamente).
     */
    private function log_progress_event($conn, $studentId, $etapa, $progresso, $status, $details, $gameName) {
        $stmt = $conn->prepare(
            "INSERT INTO `progresso_etapa` (`student_id`, `game_name`, `etapa`, `progresso`, `status`, `detalhes`) VALUES (?, ?, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ississ', $studentId, $gameName, $etapa, $progresso, $status, $details);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    /** error_patterns recém-classificado por ec_classify_and_store(), para o mirror-write no Neo4j. */
    private function get_error_info($conn, $gameResultId): ?array {
        $stmt = $conn->prepare('SELECT error_type, error_category, description FROM error_patterns WHERE game_result_id = ?');
        $stmt->bind_param('i', $gameResultId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        return [
            'erroId' => $row['error_type'], 'tipo' => $row['error_type'],
            'categoria' => $row['error_category'], 'descricao' => $row['description'],
        ];
    }

    /**
     * Espelha ErrorRecoveryAttempt_repository::find_pending_for_student_game()/resolve()
     * em mysqli puro, para o mesmo comportamento no caminho ao vivo dos jogos (esta
     * classe não usa o padrão de repository CI3 em nenhum outro lugar).
     */
    private function resolve_pending_recovery($conn, $studentId, $gameName, $operator, $newGameResultId, $result) {
        $stmt = $conn->prepare(
            "SELECT era.id
               FROM error_recovery_attempts era
               JOIN error_patterns ep ON ep.id = era.error_pattern_id
               JOIN game_results gr ON gr.id = ep.game_result_id
              WHERE gr.student_id = ? AND gr.game_name = ? AND gr.operator = ? AND era.status = 'pending'
              ORDER BY era.created_at DESC
              LIMIT 1"
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('iss', $studentId, $gameName, $operator);
        $stmt->execute();
        $stmt->bind_result($pendingId);
        $found = $stmt->fetch();
        $stmt->close();

        if (!$found) {
            return;
        }

        $status = ($result === 'hit') ? 'recovered' : 'not_recovered';
        $update = $conn->prepare(
            "UPDATE error_recovery_attempts SET retry_game_result_id = ?, status = ?, resolved_at = NOW() WHERE id = ?"
        );
        if (!$update) {
            return;
        }
        $update->bind_param('isi', $newGameResultId, $status, $pendingId);
        $update->execute();
        $update->close();
    }
}
