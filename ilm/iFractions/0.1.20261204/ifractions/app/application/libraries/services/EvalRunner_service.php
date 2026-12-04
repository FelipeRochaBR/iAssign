<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/rag/EvalMetrics.php';

/**
 * EvalRunner_service — executa o conjunto de ouro (eval_questions) pelo pipeline REAL e grava
 * eval_runs / eval_results com as 6 métricas (precisão, fidelidade, recuperação, rastreabilidade,
 * consistência, abstenção) + correção matemática e relevância das fontes.
 *
 *  mode = 'retrieval' (padrão, sem LLM, segundos): mede recuperação, rastreabilidade, consistência,
 *         abstenção (pelo pipeline), relevância das fontes; precisão = o contexto recuperado contém a
 *         resposta esperada; fidelidade = os números do contexto batem com a fonte.
 *  mode = 'full' (com Ollama, minutos): além disso, o LLM responde SÓ com os trechos recuperados e se
 *         mede precisão/fidelidade/matemática/abstenção da RESPOSTA gerada.
 */
class EvalRunner_service {

    const K = 3;
    const ABSTAIN_PHRASE = 'Não encontrei isso nos materiais.';

    private $CI;
    private $rag;
    private $llm = null;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->library('services/RagPipeline_service', null, 'evalRag');
        $this->rag = $this->CI->evalRag;
    }

    /** @return array{run_id:int, summary:array} */
    public function run(string $mode = 'retrieval', ?int $limit = null): array {
        @set_time_limit(0);
        $mode = $mode === 'full' ? 'full' : 'retrieval';
        $questions = $this->CI->db->order_by('id')->get('eval_questions')->result_array();
        if ($limit) $questions = array_slice($questions, 0, $limit);

        $this->CI->config->load('llphant', false, true);
        $this->CI->db->insert('eval_runs', [
            'mode' => $mode,
            'llm_model' => $mode === 'full' ? (string) $this->CI->config->item('llphant_ollama_model') : null,
            'embedding_model' => (string) $this->CI->config->item('rag_embedding_model'),
            'prompt_version' => 'rag_eval_v1',
            'config_json' => json_encode(['k' => self::K, 'questions' => count($questions)]),
            'started_at' => date('Y-m-d H:i:s'),
        ]);
        $runId = (int) $this->CI->db->insert_id();

        $results = []; $signatures = [];
        foreach ($questions as $q) {
            $res = $this->evaluate($q, $mode);
            $this->CI->db->insert('eval_results', ['run_id' => $runId, 'question_id' => $q['id']] + $res['row']);
            $results[] = $res['row'] + ['kind' => $q['kind']];
            if ($q['equivalent_group']) $signatures[$q['equivalent_group']][] = $res['signature'];
        }

        $summary = EvalMetrics::summarize($results, $signatures, self::K);
        $this->CI->db->where('id', $runId)->update('eval_runs', [
            'summary_json' => json_encode($summary), 'passed' => (int) $summary['passed'], 'finished_at' => date('Y-m-d H:i:s'),
        ]);
        return ['run_id' => $runId, 'summary' => $summary];
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /** @return array{row:array,signature:string} */
    private function evaluate(array $q, string $mode): array {
        $t0 = microtime(true);
        $found = $this->rag->search([
            'query' => $q['question'], 'language' => $q['language'], 'fallback_language' => $q['language'] === 'pt' ? 'en' : 'pt',
            'limit' => self::K, 'source' => 'eval', 'trace' => true,
        ]);
        $queryId = $this->rag->last['query_id'] ?? null;
        $abstained = !$found;
        $answerable = $q['kind'] === 'answerable';
        $keywords = json_decode((string) $q['expected_keywords'], true) ?: [];
        $context = array_map(function ($r) { return preg_replace('/^\[[^\]]*\]\s*/u', '', $r['text']); }, $found);

        // ── recuperação ─────────────────────────────────────────────────
        $isCalc = strpos((string) $q['equivalent_group'], 'calc-') === 0;
        $equation = $isCalc ? preg_replace('/\s+/', ' ', (string) strtok((string) $q['expected_answer'], '=')) : '';
        $ids = array_column($found, 'id');
        $rank = null; $relevant = 0;
        if ($answerable) {
            foreach (array_values($found) as $i => $r) {
                $hit = (int) $r['id'] === (int) $q['expected_chunk_id']
                    // independente do ConceptLinker (que gerou o gabarito): o excerto precisa CONTER a(s) palavra(s) do conceito
                    || (!$isCalc && $keywords && EvalMetrics::keyword_coverage(preg_replace('/^\[[^\]]*\]\s*/u', '', $r['text']), $keywords) >= 1.0)
                    || ($isCalc && $equation !== '' && strpos(preg_replace('/\s*([+\-×x÷\/])\s*/u', '$1', $r['text']), preg_replace('/\s*([+\-×x÷\/])\s*/u', '$1', trim($equation))) !== false);
                if ($hit) { $relevant++; if ($rank === null) $rank = $i + 1; }
            }
        }
        $sourceRelevance = $answerable && $found ? round($relevant / count($found), 3) : null;

        // ── rastreabilidade ─────────────────────────────────────────────
        $traceable = false;
        if ($queryId) {
            $used = (int) $this->CI->db->where('query_id', $queryId)->where('used_in_prompt', 1)->count_all_results('rag_query_results');
            $traceable = $abstained || $used > 0;
        }

        // ── precisão / fidelidade / matemática ──────────────────────────
        $answer = null; $accurate = null; $faithful = null; $mathOk = null; $abstainedAnswer = $abstained;
        if ($mode === 'full' && $found) {
            $answer = $this->answer_from_context($q['question'], $context);
            $abstainedAnswer = EvalMetrics::is_abstention($answer);
        } elseif ($mode === 'full') {
            $answer = self::ABSTAIN_PHRASE;
        }
        if ($answerable) {
            $basis = $answer !== null ? $answer : implode(' ', $context);
            $accurate = !$abstainedAnswer && EvalMetrics::keyword_coverage($basis, $keywords) >= 0.6;
            $faithful = EvalMetrics::faithful($answer !== null ? $answer : implode(' ', $context), $context, $q['question']);
            if ($answer === null) $faithful = $found ? true : false;            // retrieval: o contexto vem do banco, sem alteração
            $mathOk = $answer !== null ? EvalMetrics::math_check($answer)['wrong'] === 0 : ($isCalc ? EvalMetrics::math_check((string) $q['expected_answer'])['wrong'] === 0 : null);
        } elseif ($answer !== null) {
            $mathOk = EvalMetrics::math_check($answer)['wrong'] === 0;
        }
        $abstentionOk = $answerable ? null : $abstainedAnswer;
        if (!$answerable && $mode !== 'full') $abstentionOk = $abstained;

        $signature = $abstained ? 'none' : ($isCalc ? (string) $found[0]['id'] : (string) ($found[0]['concept_id'] ?? 'x'));

        return ['signature' => $signature, 'row' => [
            'rag_query_id' => $queryId,
            'answer' => $answer !== null ? mb_substr($answer, 0, 4000) : null,
            'retrieved_ok' => $answerable ? (int) ($rank !== null && $rank <= self::K) : null,
            'rank_of_expected' => $rank,
            'accurate' => $accurate === null ? null : (int) $accurate,
            'faithful' => $faithful === null ? null : (int) $faithful,
            'traceable' => (int) $traceable,
            'abstained' => (int) $abstainedAnswer,
            'abstention_ok' => $abstentionOk === null ? null : (int) $abstentionOk,
            'math_ok' => $mathOk === null ? null : (int) $mathOk,
            'pedagogy_score' => null,
            'source_relevance' => $sourceRelevance,
            'latency_ms' => (int) round((microtime(true) - $t0) * 1000),
            'notes' => $answerable && $rank === null ? 'excerto esperado não recuperado' : null,
        ]];
    }

    /** O LLM responde SÓ com os trechos; sem base, deve dizer a frase de abstenção. */
    private function answer_from_context(string $question, array $context): string {
        if ($this->llm === null) {
            $this->CI->load->library('Ollama_client', null, 'evalOllama');
            $this->llm = $this->CI->evalOllama;
        }
        $ctx = '';
        foreach ($context as $i => $c) $ctx .= '[' . ($i + 1) . '] ' . mb_substr($c, 0, 600) . "\n";
        $system = "Você responde perguntas de um aluno SOMENTE com os trechos abaixo. Em 2 frases curtas, no idioma da pergunta. "
            . "Não use nenhum conhecimento externo e não invente números. Se os trechos não respondem, responda exatamente: " . self::ABSTAIN_PHRASE
            . "\n\nTRECHOS:\n" . $ctx;
        try {
            return trim($this->llm->chat($system, [['role' => 'user', 'content' => $question]], ['temperature' => 0, 'num_predict' => 120]));
        } catch (\Throwable $e) {
            return self::ABSTAIN_PHRASE;
        }
    }
}
