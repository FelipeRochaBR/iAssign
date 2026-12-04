<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/domain/ExerciseReconstructor.php';
require_once APPPATH . 'libraries/domain/ErrorClassifier.php';

/**
 * GameResult_service — regra de negócio de "salvar resultado de jogo"
 * (equivalente a php/save.php) e das consultas de desempenho do aluno.
 */
class GameResult_service {

    private $CI;
    private $repo;
    private $bktService;
    private $recoveryRepo;
    private $neo4jKg;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->model('repositories/GameResult_repository', 'gameResults');
        $this->repo = $this->CI->gameResults;
        $this->CI->load->library('services/Bkt_service', null, 'bktService');
        $this->bktService = $this->CI->bktService;
        $this->CI->load->model('repositories/ErrorRecoveryAttempt_repository', 'gameResultsRecoveryRepo');
        $this->recoveryRepo = $this->CI->gameResultsRecoveryRepo;
    }

    public function save($studentId, array $input, $hostIp) {
        $gameName  = substr($input['line_game'] ?? 'unknown', 0, 50);
        $gameMode  = substr($input['line_mode'] ?? '', 0, 20);
        $operator  = substr($input['line_oper'] ?? '', 0, 10);
        $difficulty = (int) ($input['line_leve'] ?? 1);
        $resultRaw = $input['line_resu'] ?? 'false';
        $timeSpent = (int) ($input['line_time'] ?? 0);
        $details   = substr($input['line_deta'] ?? '', 0, 500);
        $language  = substr($input['line_lang'] ?? '', 0, 10);

        $result = ($resultRaw === 'true') ? 'hit' : 'error';

        $gameResultId = $this->repo->create([
            'student_id'      => $studentId,
            'game_name'       => $gameName,
            'game_mode'       => $gameMode,
            'game_difficulty' => $difficulty,
            'operator'        => $operator,
            'result'          => $result,
            'time_spent'      => $timeSpent,
            'details'         => $details,
            'language'        => $language,
            'host_ip'         => $hostIp,
        ]);

        $conn = $this->CI->db->conn_id;
        $stageName   = $gameName ?: 'unknown';
        $percentage  = ($result === 'hit') ? 100 : (($result === 'timeout') ? 25 : 0);
        $status      = ($result === 'hit') ? 'completed' : (($result === 'timeout') ? 'timeout' : 'error');
        $detailsText = $details !== '' ? $details : 'Resultado salvo pelo jogo';

        $this->repo->log_progress_event($conn, $studentId, $stageName, $percentage, $status, $detailsText, $gameName);

        if ($result !== 'hit') {
            $errorType = ($result === 'timeout') ? 'timeout' : 'game_error';
            $errorMessage = ($result === 'timeout')
                ? 'Tempo esgotado na etapa do jogo'
                : 'Resposta incorreta registrada na etapa do jogo';
            $this->repo->log_error_event($conn, $studentId, $stageName, $errorMessage, $detailsText, $errorType, 'api/v1/game-results');

            ec_classify_and_store($conn, $gameResultId);
        }

        // BKT: atualiza P(L) do aluno na habilidade do exercício, acerto ou erro.
        $conceptId = ec_map_concept_id($conn, $gameName, $operator);
        $bktResult = null;
        if ($conceptId !== null) {
            $bktResult = $this->bktService->update($studentId, $conceptId, $result, $gameResultId);
        }

        // Neo4j: mirror-write da tentativa/domínio (camada pedagógica adicional, em
        // paralelo ao MySQL). Nunca deve derrubar a gravação principal — silencioso.
        if ($conceptId !== null) {
            try {
                if (!$this->neo4jKg) {
                    $this->CI->load->library('services/Neo4jKnowledgeGraph_service', null, 'gameResultsNeo4jKg');
                    $this->neo4jKg = $this->CI->gameResultsNeo4jKg;
                }
                $this->neo4jKg->recordAttempt([
                    'alunoId' => $studentId, 'tentativaId' => $gameResultId, 'conceitoId' => $conceptId,
                    'gameName' => $gameName, 'operador' => $operator, 'dificuldade' => $difficulty,
                    'resultado' => $result, 'dataHora' => date('c'),
                    'erro' => $result !== 'hit' ? $this->_get_error_info($conn, $gameResultId) : null,
                ]);
                if ($bktResult) {
                    $this->neo4jKg->updateMastery($studentId, $conceptId, $bktResult['p_know_before'], $bktResult['p_know_after']);
                }
            } catch (\Throwable $e) {
                log_message('error', 'Neo4j mirror-write falhou (game_result_id=' . $gameResultId . '): ' . $e->getMessage());
            }
        }

        // Exercício adaptativo pendente com esta configuração? Conta a tentativa (acerto conclui).
        try {
            if (!isset($this->CI->graphKtGr)) $this->CI->load->library('services/GraphKt_service', null, 'graphKtGr');
            $this->CI->graphKtGr->register_game_attempt((int) $studentId, (string) $gameName, (string) $operator, (int) $difficulty, $result, (int) $gameResultId, (string) $gameMode);
        } catch (\Throwable $e) {
            log_message('error', 'Exercício adaptativo não atualizado (game_result_id=' . $gameResultId . '): ' . $e->getMessage());
        }

        // Fecha o ciclo do chatbot socrático: se o aluno tinha uma tentativa de
        // recuperação pendente para este mesmo jogo/operador, esta nova jogada resolve.
        $pendingRecovery = $this->recoveryRepo->find_pending_for_student_game($studentId, $gameName, $operator);
        if ($pendingRecovery) {
            $this->recoveryRepo->resolve(
                (int) $pendingRecovery['id'], $gameResultId, $result === 'hit' ? 'recovered' : 'not_recovered'
            );
        }

        return ['game_result_id' => $gameResultId, 'result' => $result];
    }

    public function stats($studentId) {
        $stats = $this->repo->stats_for_student($studentId);
        return [
            'total_attempts' => (int) ($stats['total_attempts'] ?? 0),
            'total_hits'     => (int) ($stats['total_hits'] ?? 0),
            'total_errors'   => (int) ($stats['total_errors'] ?? 0),
        ];
    }

    public function performance_by_game($studentId) {
        return $this->repo->performance_by_game($studentId);
    }

    public function recent_activities($studentId, $limit) {
        return $this->repo->recent_activities($studentId, $limit);
    }

    public function wrong_exercises($studentId, $limit) {
        $conn = $this->CI->db->conn_id;
        $placeholders = implode(',', array_fill(0, count(EC_SUPPORTED_GAMES), '?'));
        $query = "SELECT gr.id, gr.game_name, gr.operator, gr.game_mode, gr.game_difficulty,
                         gr.result, gr.details, gr.created_at,
                         ep.id AS error_pattern_id, ep.concept_id, ep.error_category, kgn.label AS concept_label
                  FROM game_results gr
                  LEFT JOIN error_patterns ep ON ep.game_result_id = gr.id
                  LEFT JOIN knowledge_graph_nodes kgn ON kgn.id = ep.concept_id
                  WHERE gr.student_id = ?
                    AND gr.result IN ('error', 'timeout')
                    AND gr.game_name IN ($placeholders)
                  ORDER BY gr.created_at DESC
                  LIMIT ?";
        $types = 'i' . str_repeat('s', count(EC_SUPPORTED_GAMES)) . 'i';
        $params = array_merge([$studentId], EC_SUPPORTED_GAMES, [$limit]);

        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        $exercises = [];
        while ($row = $result->fetch_assoc()) {
            $exercises[] = [
                'id'               => (int) $row['id'],
                'game_name'        => $row['game_name'],
                'operator'         => $row['operator'],
                'game_difficulty'  => (int) $row['game_difficulty'],
                'result'           => $row['result'],
                'created_at'       => $row['created_at'],
                'description'      => er_describe($row),
                'concept_label'    => $row['concept_label'],
                'error_category'   => $row['error_category'],
                'recovery_status'  => $row['error_pattern_id'] !== null
                    ? $this->recoveryRepo->latest_status_by_error_pattern((int) $row['error_pattern_id'])
                    : null,
            ];
        }
        return $exercises;
    }

    /** error_patterns recém-classificado por ec_classify_and_store(), para o mirror-write no Neo4j. */
    private function _get_error_info($conn, $gameResultId): ?array {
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
}
