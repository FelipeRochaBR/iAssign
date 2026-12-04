<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

/**
 * StudentContext_service — "Student Context Manager" do tutor socrático.
 *
 * Lê os erros registados em `error_patterns` (cada linha = um erro numa jogada, já ligado ao
 * aluno, à turma e ao conceito) e monta o contexto individual do estudante:
 *   - quais conceitos ainda NÃO foram superados (estado pendente / em_aprendizagem);
 *   - o histórico de tentativas de superação (contagem + última avaliação do raciocínio);
 *   - o perfil de domínio (BKT) via FractionRag_service::build_learner_profile.
 *
 * É também o guarda do escopo: o tutor só ensina conceitos que constam dos erros do aluno
 * (assert_concept_in_scope) — perguntas fora desse âmbito são recusadas pelo backend.
 *
 * Estados de error_patterns.status: pendente → em_aprendizagem → superado. O estado só sobe;
 * "superado" mantém a linha (histórico de tentativas e da evolução) e guarda resolved_at.
 */
class StudentContext_service {

    const MASTERY_THRESHOLD = 0.95; // mesmo limiar do BKT/Graph KT: conceito dominado

    private $CI;
    private $db;
    private $rag;

    public function __construct() {
        $this->CI =& get_instance();
        $this->db = $this->CI->db;
        $this->CI->load->library('services/FractionRag_service', null, 'ctxRag');
        $this->rag = $this->CI->ctxRag;
    }

    /**
     * Erros de conceitos que o aluno já domina (BKT ≥ 0,95) passam a "superado": o jogo e o BKT
     * também fazem o aluno superar erros, não só o chat.
     */
    public function sync_mastered(int $studentId): void {
        $this->db->query(
            "UPDATE error_patterns ep
               JOIN bkt_student_mastery m ON m.student_id = ep.student_id AND m.concept_id = ep.concept_id
                SET ep.status = 'superado', ep.resolved_at = COALESCE(ep.resolved_at, NOW())
              WHERE ep.student_id = ? AND ep.status <> 'superado' AND m.p_know >= ?",
            [$studentId, self::MASTERY_THRESHOLD]
        );
    }

    /**
     * Conceitos com erros ainda não superados, do mais frequente/recente para o menos.
     * @return array<int, array{concept_id:int, label:string, status:string, errors:int, attempts:int,
     *                          understanding:?string, categories:string[], last_error_at:string}>
     */
    /** Perfil do aluno sem conceito em foco (perguntas livres sobre a disciplina). */
    public function general_profile(int $studentId): array {
        return $this->rag->build_learner_profile($studentId, null, null);
    }

    /**
     * Garante que TODO erro do aluno esteja em error_patterns (a lista «Erros para superar» vem daqui):
     *   1. jogadas erradas/timeout que nunca foram classificadas (falha na gravação, jogo anterior ao classificador);
     *   2. erros gravados sem conceito (o nó do grafo não existia na hora) → mapeia de novo.
     * Idempotente e limitado (até 300 jogadas por chamada); roda uma vez por aluno por requisição.
     */
    public function backfill_errors(int $studentId): void {
        static $done = [];
        if (isset($done[$studentId])) return;
        $done[$studentId] = true;
        $conn = $this->db->conn_id;
        if (!($conn instanceof mysqli)) return;
        require_once APPPATH . 'libraries/domain/ErrorClassifier.php';
        try {
            $games = "'" . implode("','", EC_SUPPORTED_GAMES) . "'";
            $rows = $this->db->query(
                "SELECT gr.id FROM game_results gr
                  LEFT JOIN error_patterns ep ON ep.game_result_id = gr.id
                 WHERE gr.student_id = ? AND gr.result <> 'hit' AND ep.id IS NULL AND gr.game_name IN ($games)
                 ORDER BY gr.id DESC LIMIT 300",
                [$studentId]
            )->result_array();
            foreach ($rows as $r) ec_classify_and_store($conn, (int) $r['id']);

            $orphans = $this->db->query(
                "SELECT ep.id, gr.game_name, gr.operator FROM error_patterns ep JOIN game_results gr ON gr.id = ep.game_result_id
                  WHERE ep.student_id = ? AND ep.concept_id IS NULL LIMIT 300",
                [$studentId]
            )->result_array();
            foreach ($orphans as $o) {
                $cid = ec_map_concept_id($conn, $o['game_name'], $o['operator']);
                if ($cid) $this->db->where('id', (int) $o['id'])->update('error_patterns', ['concept_id' => $cid]);
            }
        } catch (\Throwable $e) {
            log_message('error', 'backfill_errors: ' . $e->getMessage());
        }
    }

    public function pending_concepts(int $studentId): array {
        $this->backfill_errors($studentId);
        $this->sync_mastered($studentId);
        $rows = $this->db->query(
            "SELECT ep.concept_id, n.label,
                    COUNT(*) AS errors,
                    SUM(ep.status = 'em_aprendizagem') AS learning,
                    MAX(ep.attempt_count) AS attempts,
                    MAX(gr.created_at) AS last_error_at,
                    GROUP_CONCAT(DISTINCT ep.error_category) AS categories,
                    SUBSTRING_INDEX(GROUP_CONCAT(ep.understanding ORDER BY ep.last_attempt_at DESC), ',', 1) AS understanding
               FROM error_patterns ep
               JOIN knowledge_graph_nodes n ON n.id = ep.concept_id
               LEFT JOIN game_results gr ON gr.id = ep.game_result_id
              WHERE ep.student_id = ? AND ep.status <> 'superado' AND ep.concept_id IS NOT NULL
              GROUP BY ep.concept_id, n.label
              ORDER BY errors DESC, last_error_at DESC",
            [$studentId]
        )->result_array();

        return array_map(function ($r) {
            return [
                'concept_id'    => (int) $r['concept_id'],
                'label'         => $r['label'],
                'status'        => ((int) $r['learning'] > 0 || (int) $r['attempts'] > 0) ? 'em_aprendizagem' : 'pendente',
                'errors'        => (int) $r['errors'],
                'attempts'      => (int) $r['attempts'],
                'understanding' => $r['understanding'] !== '' ? $r['understanding'] : null,
                'categories'    => $r['categories'] ? explode(',', $r['categories']) : [],
                'last_error_at' => $r['last_error_at'],
            ];
        }, $rows);
    }

    /** Quantos erros o aluno já superou (para a mensagem de progresso). */
    public function overcome_count(int $studentId): int {
        return (int) $this->db->where('student_id', $studentId)->where('status', 'superado')->count_all_results('error_patterns');
    }

    /**
     * O conceito pedido pertence aos erros pendentes deste aluno? Se não, 403.
     * @return array a entrada de pending_concepts() desse conceito
     */
    public function assert_concept_in_scope(int $studentId, int $conceptId): array {
        foreach ($this->pending_concepts($studentId) as $c) {
            if ($c['concept_id'] === $conceptId) return $c;
        }
        throw new Api_exception('OUT_OF_SCOPE', 'Este conceito não está entre os erros registados para você. O tutor só ajuda com as suas dificuldades.', 403);
    }

    /** Conceito (dos erros do aluno) pedido de um exercício errado específico, ou null. */
    public function concept_of_game_result(int $studentId, int $gameResultId): ?int {
        $row = $this->db->select('concept_id')->where('student_id', $studentId)->where('game_result_id', $gameResultId)
            ->get('error_patterns')->row_array();
        return $row && $row['concept_id'] !== null ? (int) $row['concept_id'] : null;
    }

    /**
     * Texto livre do aluno → qual dos conceitos pendentes ele quer estudar (pelas palavras do
     * rótulo e por palavras-chave comuns). Null se nada casar com certeza.
     */
    public function match_concept_from_text(int $studentId, string $text, ?array $pending = null): ?int {
        $pending = $pending ?? $this->pending_concepts($studentId);
        if (!$pending) return null;
        if (count($pending) === 1) return $pending[0]['concept_id'];

        $hay = $this->_fold($text);
        $keywords = [
            'adicao' => 'Adição de Frações', 'soma' => 'Adição de Frações', 'somar' => 'Adição de Frações', 'juntar' => 'Adição de Frações',
            'subtracao' => 'Subtração de Frações', 'subtrair' => 'Subtração de Frações', 'tirar' => 'Subtração de Frações',
            'equivalen' => 'Equivalência de Frações', 'igual' => 'Equivalência de Frações', 'compar' => 'Comparação de Frações',
            'multiplic' => 'Multiplicação de Frações', 'vezes' => 'Multiplicação de Frações',
            'divis' => 'Divisão de Frações', 'dividir' => 'Divisão de Frações', 'repartir' => 'Divisão de Frações',
            'plano' => 'Frações no Plano', 'coordenada' => 'Frações no Plano', 'tesouro' => 'Frações no Plano',
            'misto' => 'Frações Mistas', 'improp' => 'Frações Mistas', 'chocolate' => 'Frações Mistas',
            'numerador' => 'Numerador', 'denominador' => 'Denominador', 'mmc' => 'MMC e Denominador Comum',
        ];
        $byLabel = [];
        foreach ($pending as $c) $byLabel[$c['label']] = $c['concept_id'];
        foreach ($keywords as $needle => $label) {
            if (strpos($hay, $needle) !== false && isset($byLabel[$label])) return $byLabel[$label];
        }
        foreach ($pending as $c) {
            foreach (preg_split('/\s+/', $this->_fold($c['label'])) as $w) {
                if (strlen($w) >= 5 && strpos($hay, $w) !== false) return $c['concept_id'];
            }
        }
        return null;
    }

    /**
     * Contexto individual para o conceito escolhido: perfil BKT, erros recentes do conceito (com a
     * jogada que os originou) e o resumo das tentativas anteriores.
     */
    public function build(int $studentId, int $conceptId): array {
        $concept = $this->assert_concept_in_scope($studentId, $conceptId);
        $profile = $this->rag->build_learner_profile($studentId, $conceptId, null);

        $errors = $this->db->query(
            "SELECT ep.id, ep.game_result_id, ep.error_category, ep.description, ep.status, ep.attempt_count, ep.understanding,
                    gr.game_name, gr.game_mode, gr.operator, gr.game_difficulty, gr.details, gr.created_at
               FROM error_patterns ep JOIN game_results gr ON gr.id = ep.game_result_id
              WHERE ep.student_id = ? AND ep.concept_id = ? AND ep.status <> 'superado'
              ORDER BY gr.created_at DESC LIMIT 5",
            [$studentId, $conceptId]
        )->result_array();

        $history = $this->db->query(
            "SELECT m.understanding, m.created_at
               FROM ia_fraction_messages m JOIN ia_fraction_conversations c ON c.id = m.conversation_id
              WHERE c.student_id = ? AND c.concept_id = ? AND m.sender_role = 'student' AND m.understanding IS NOT NULL
              ORDER BY m.created_at DESC LIMIT 6",
            [$studentId, $conceptId]
        )->result_array();

        return [
            'concept'  => $concept,
            'profile'  => $profile,
            'errors'   => $errors,
            'history'  => array_reverse($history), // do mais antigo para o mais recente
            'overcome' => $this->overcome_count($studentId),
        ];
    }

    /**
     * Regista uma tentativa de superação do conceito: soma a tentativa em todos os erros ainda
     * abertos do conceito, guarda a avaliação e sobe o estado (pendente → em_aprendizagem).
     */
    public function register_attempt(int $studentId, int $conceptId, string $understanding): void {
        $this->db->query(
            "UPDATE error_patterns
                SET attempt_count = attempt_count + 1, understanding = ?, last_attempt_at = NOW(),
                    status = IF(status = 'pendente', 'em_aprendizagem', status)
              WHERE student_id = ? AND concept_id = ? AND status <> 'superado'",
            [$understanding, $studentId, $conceptId]
        );
    }

    /** O aluno demonstrou domínio: todos os erros abertos do conceito passam a "superado" (histórico mantido). */
    public function mark_overcome(int $studentId, int $conceptId): int {
        $this->db->query(
            "UPDATE error_patterns SET status = 'superado', understanding = 'total', resolved_at = NOW()
              WHERE student_id = ? AND concept_id = ? AND status <> 'superado'",
            [$studentId, $conceptId]
        );
        return (int) $this->db->affected_rows();
    }

    private function _fold(string $s): string {
        $s = mb_strtolower($s);
        return strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c']);
    }
}
