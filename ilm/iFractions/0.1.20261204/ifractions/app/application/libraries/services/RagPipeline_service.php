<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/rag/RankFusion.php';
require_once APPPATH . 'libraries/rag/SemanticChunker.php';
require_once APPPATH . 'libraries/rag/ConceptLinker.php';

/**
 * RagPipeline_service — Engenharia RAG + Recuperação de Informação do Tutor IA.
 *
 *   1. consulta     pergunta + conceito em foco → termos (com sinónimos) e consulta reescrita
 *   2. pré-filtro   SQL: só excertos de materiais indexados; candidatos = top BM25 ∪ excertos do conceito
 *                   (e dos seus pré-requisitos frágeis) — só os VETORES dos candidatos são lidos
 *   3. híbrida      BM25 (lexical) + cosseno (vetorial, vetores normalizados) fundidos por RRF
 *   4. reranking    pontuação final = relevância + metadados (conceito, idioma, nível, tipo de excerto)
 *                   + cobertura/proximidade dos termos (+ opcional: nota do LLM)
 *   5. diversidade  MMR + no máximo N excertos por material
 *   6. abstenção    nada acima do limiar → devolve vazio e marca `abstained` (o tutor não inventa)
 *   7. rastro       rag_queries / rag_query_results (uso interno e painel do professor; nunca vai ao aluno)
 *
 * Índice vetorial: MariaDB 10.4 não tem VECTOR e não há Qdrant → cosseno em PHP com pré-filtro
 * (Vector_store = chunk_embeddings). Sem embeddings, a busca segue só lexical.
 */
class RagPipeline_service {

    const BM25_K1 = 1.2;
    const BM25_B  = 0.75;
    const MAX_PER_MATERIAL = 2;
    const MIN_SCORE = 1.0;          // abaixo disto o excerto não vai ao LLM
    const CANDIDATES = 40;          // candidatos que chegam ao reranking
    const VECTOR_WEIGHT = 3.0;      // cosseno (0–1) → mesma escala do BM25
    const BAND_TO_LEVEL = ['reforco' => 'basic', 'consolidacao' => 'intermediate', 'aprofundamento' => 'advanced'];

    private $CI;
    private $ollama;
    /** @var array diagnóstico da última chamada (consulta, candidatos, tempos) */
    public $last = [];

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->config->load('llphant', false, true);
        $this->CI->load->library('Rag_text');
        $this->CI->load->library('Ollama_client', null, 'ragOllama');
        $this->ollama = $this->CI->ragOllama;
    }

    /**
     * @param array $opts query, focus_label, concept_id, prereq_ids[], language, fallback_language, mastery_band,
     *                    limit (1–8), per_material, exclude_numbers[] (frações do exercício do aluno: não entregar a resposta),
     *                    student_id, session_id, source (tutor|eval|cli), trace (bool), llm_rerank (bool)
     * @return array lista de excertos com metadados do material e 'score' (compatível com o MaterialRag_service antigo)
     */
    public function search(array $opts): array {
        $t0 = microtime(true);
        $query    = trim((string) ($opts['query'] ?? ''));
        $focus    = trim((string) ($opts['focus_label'] ?? ''));
        $language = (string) ($opts['language'] ?? 'pt');
        $fallback = (string) ($opts['fallback_language'] ?? 'pt');
        $band     = (string) ($opts['mastery_band'] ?? '');
        $limit    = max(1, min(8, (int) ($opts['limit'] ?? ($this->CI->config->item('rag_top_k') ?: 3))));
        $perMax   = max(1, (int) ($opts['per_material'] ?? self::MAX_PER_MATERIAL));
        $conceptId = !empty($opts['concept_id']) ? (int) $opts['concept_id'] : null;
        $prereqIds = array_map('intval', (array) ($opts['prereq_ids'] ?? []));
        $exclude   = array_map([$this, 'norm_fraction'], (array) ($opts['exclude_numbers'] ?? []));

        $terms = Rag_text::query_terms($query . ' ' . $focus);
        $rewritten = trim($focus . ' ' . implode(' ', array_keys(array_filter($terms, function ($w) { return $w >= 1.0; }))));
        $this->last = ['query' => $query, 'rewritten' => $rewritten, 'candidates' => 0, 'abstained' => false, 'vector' => false];
        if (!$terms) return $this->finish($opts, [], [], $t0, $rewritten);

        // Porta do domínio: sem conceito/foco vindos do tutor, a pergunta tem de ser sobre frações/matemática
        // (termo do vocabulário ou fração escrita). Senão o tutor se abstém em vez de forçar um excerto qualquer.
        if (!$conceptId && $focus === '' && !ConceptLinker::in_domain($query)) {
            $this->last["reason"] = "fora_do_dominio";
            return $this->finish($opts, [], [], $t0, $rewritten);
        }
        // Conceito inferido da pergunta (quando o chamador não informou): filtro/reforço por conceito do grafo
        if (!$conceptId) {
            $linked = ConceptLinker::link($query . " " . $focus, $this->concept_labels(), 1);
            if ($linked) { $conceptId = (int) array_key_first($linked); $this->last["inferred_concept"] = $conceptId; }
        }

        // ── 2. pré-filtro: corpus dos materiais indexados ───────────────────
        $rows = $this->CI->db->query(
            "SELECT k.id, k.material_id, k.page_number, k.chunk_order, k.chunk_type, k.concept_id, k.numbers_json, k.text,
                    m.title, m.author, m.language, m.file_path, m.material_type, m.topic, m.subtopic,
                    m.school_level, m.difficulty_level, m.learning_objective, m.keywords
               FROM ia_knowledge_chunks k
               JOIN didactic_materials m ON m.id = k.material_id
              WHERE m.indexing_status = 'indexed'"
        )->result_array();
        if (!$rows) return $this->finish($opts, [], [], $t0, $rewritten);

        // BM25 sobre todo o corpus (estatísticas globais corretas)
        $docTf = []; $docLen = []; $docTokens = []; $df = [];
        foreach ($rows as $i => $r) {
            $tokens = Rag_text::tokens($r['text']);
            $docTokens[$i] = $tokens;
            $docLen[$i] = count($tokens);
            $docTf[$i] = array_count_values($tokens);
            foreach ($terms as $t => $_) if (isset($docTf[$i][$t])) $df[$t] = ($df[$t] ?? 0) + 1;
        }
        $n = count($rows);
        $avgLen = max(1, array_sum($docLen) / $n);
        $bm25 = [];
        foreach ($rows as $i => $r) {
            $s = 0.0;
            foreach ($terms as $t => $w) {
                $f = $docTf[$i][$t] ?? 0;
                if (!$f) continue;
                $idf = log(1 + ($n - $df[$t] + 0.5) / ($df[$t] + 0.5));
                $s += $w * $idf * ($f * (self::BM25_K1 + 1)) / ($f + self::BM25_K1 * (1 - self::BM25_B + self::BM25_B * $docLen[$i] / $avgLen));
            }
            $bm25[$i] = $s;
        }

        // Conceitos em foco: o do exercício + pré-requisitos frágeis
        $focusSet = array_filter(array_merge($conceptId ? [$conceptId] : [], $prereqIds));
        $conceptIdx = [];
        if ($focusSet) {
            foreach ($rows as $i => $r) if ($r['concept_id'] && in_array((int) $r['concept_id'], $focusSet, true)) $conceptIdx[] = $i;
        }

        // candidatos = top BM25 ∪ excertos do conceito (pré-filtro por conceito)
        arsort($bm25);
        $cand = array_slice(array_keys(array_filter($bm25, function ($s) { return $s > 0; })), 0, self::CANDIDATES);
        $cand = array_values(array_unique(array_merge($cand, array_slice($conceptIdx, 0, 200))));

        // ── 3. vetorial só nos candidatos ───────────────────────────────────
        $vec = $this->vector_scores($query . ' ' . $focus, $rows, $cand);
        $this->last['vector'] = $vec !== null;

        // RRF entre o ranking lexical e o vetorial (seleção do que entra no reranking)
        $rankings = ['bm25' => array_values(array_filter(array_keys($bm25), function ($i) use ($bm25, $cand) { return in_array($i, $cand, true) && $bm25[$i] > 0; }))];
        if ($vec) { arsort($vec); $rankings['vector'] = array_keys($vec); }
        $fused = RankFusion::rrf($rankings, ['bm25' => 1.0, 'vector' => 1.0]);
        $pool = array_slice(array_keys($fused), 0, self::CANDIDATES);
        $this->last['candidates'] = count($pool);

        // ── 4. reranking ────────────────────────────────────────────────────
        $wantType = $this->wanted_type($query);
        $preferredLevel = self::BAND_TO_LEVEL[$band] ?? null;
        $focusTerms = $focus !== '' ? array_flip(Rag_text::tokens($focus)) : [];
        $scored = [];
        foreach ($pool as $i) {
            $r = $rows[$i];
            if ($exclude && $this->same_numbers($r['numbers_json'], $exclude)) continue; // não entregar a resposta pronta

            $relevance = $bm25[$i] + (isset($vec[$i]) ? max(0.0, $vec[$i]) * self::VECTOR_WEIGHT : 0.0);

            $metaSet = array_flip(Rag_text::tokens(implode(' ', [$r['topic'], $r['subtopic'], $r['keywords']])));
            $metaHits = 0.0;
            foreach ($terms as $t => $w) if (isset($metaSet[$t])) $metaHits += $w;
            $focusHit = 0;
            foreach ($focusTerms as $t => $_) if (isset($metaSet[$t])) { $focusHit = 1; break; }
            if ($relevance <= 0 && $metaHits <= 0) continue;

            $boost = min(2.0, 0.6 * $metaHits) + 1.0 * $focusHit;
            if ($r['language'] === $language)      $boost += 0.8;
            elseif ($r['language'] === $fallback)  $boost += 0.3;
            if ($preferredLevel && $r['difficulty_level'] === $preferredLevel) $boost += 0.5;
            if ($r['concept_id'] && $conceptId && (int) $r['concept_id'] === $conceptId) $boost += 1.0;
            elseif ($r['concept_id'] && in_array((int) $r['concept_id'], $prereqIds, true)) $boost += 0.5;
            if ($wantType && $r['chunk_type'] === $wantType) $boost += 0.6;
            elseif (in_array($r['chunk_type'], ['definition', 'worked_example'], true)) $boost += 0.2;

            [$rerank, $hits, $nOrig] = $this->rerank_score($terms, $docTokens[$i], $docTf[$i]);
            // Abstenção: o excerto precisa casar pelo menos min(2, nº de termos) termos ORIGINAIS da pergunta
            // (um único termo solto, como "bolo" em "receita de bolo", não basta) — salvo similaridade vetorial alta.
            if ($hits < min(2, $nOrig) && ($vec[$i] ?? 0) < 0.65) continue;
            $final = $relevance + $boost + $rerank;
            if ($final < self::MIN_SCORE) continue;

            $row = $r;
            $row['score'] = round($final, 3);
            $row['_bm25'] = round($bm25[$i], 3);
            $row['_vector'] = isset($vec[$i]) ? round($vec[$i], 4) : 0;
            $row['_rerank'] = round($rerank, 3);
            $row['_tokens'] = $docTokens[$i];
            $scored[] = $row;
        }
        usort($scored, function ($a, $b) { return $b['score'] <=> $a['score']; });

        // opcional: LLM reordena os melhores (custa tempo em CPU → desligado por padrão)
        if (($opts['llm_rerank'] ?? (bool) $this->CI->config->item('rag_llm_rerank')) && count($scored) > 1) {
            $scored = $this->llm_rerank($query, $scored);
        }

        // ── 5. diversidade ──────────────────────────────────────────────────
        $items = [];
        foreach ($scored as $k => $r) $items[] = ['id' => $k, 'score' => $r['score'], 'tokens' => array_slice(array_keys(array_count_values($r['_tokens'])), 0, 60)];
        $order = RankFusion::mmr($items, count($items), 0.75);
        $out = []; $perMaterial = [];
        foreach ($order as $k) {
            $r = $scored[$k];
            $mid = (int) $r['material_id'];
            if (($perMaterial[$mid] ?? 0) >= $perMax) continue;
            $perMaterial[$mid] = ($perMaterial[$mid] ?? 0) + 1;
            $out[] = $r;
            if (count($out) >= $limit) break;
        }
        return $this->finish($opts, $out, $scored, $t0, $rewritten);
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /** @return array<int,string> id => rótulo dos conceitos ativos do grafo (cache por requisição) */
    private function concept_labels(): array {
        static $labels = null;
        if ($labels === null) {
            $labels = array_column($this->CI->db->select("id, label")->where("is_active", 1)->get("knowledge_graph_nodes")->result_array(), "label", "id");
        }
        return $labels;
    }

    /** Cosseno (produto escalar de vetores normalizados) só para os candidatos; null se não houver vetores/modelo. */
    private function vector_scores(string $query, array $rows, array $cand): ?array {
        $model = (string) $this->CI->config->item('rag_embedding_model');
        if ($model === '' || $query === '' || !$cand) return null;
        $ids = [];
        foreach ($cand as $i) $ids[$rows[$i]['id']] = $i;
        $stored = $this->CI->db->select('chunk_id, vector')->where('model', $model)
            ->where_in('chunk_id', array_keys($ids))->get('chunk_embeddings')->result_array();
        if (!$stored) return null;
        $q = $this->ollama->embed([$query], $model);
        if (!$q || empty($q[0])) return null;
        $qv = RankFusion::normalize_vector($q[0]);
        $out = [];
        foreach ($stored as $s) {
            $v = json_decode($s['vector'], true);
            if (is_array($v)) $out[$ids[$s['chunk_id']]] = RankFusion::dot($qv, $v);
        }
        return $out ?: null;
    }

    /** Cobertura dos termos originais, bigramas adjacentes e densidade — barato e determinístico. */
    private function rerank_score(array $terms, array $tokens, array $tf): array {
        $orig = array_keys(array_filter($terms, function ($w) { return $w >= 1.0; }));
        if (!$orig) return [0.0, 0, 0];
        $hit = 0;
        foreach ($orig as $t) if (isset($tf[$t])) $hit++;
        $coverage = $hit / count($orig);

        $bigrams = 0;
        $pos = array_flip($orig);
        for ($i = 0, $len = count($tokens) - 1; $i < $len; $i++) {
            if (isset($pos[$tokens[$i]]) && isset($pos[$tokens[$i + 1]]) && $tokens[$i] !== $tokens[$i + 1]) {
                if (++$bigrams >= 3) break;
            }
        }
        return [1.5 * $coverage + 0.25 * $bigrams, $hit, count($orig)];
    }

    /** O tipo de excerto que a pergunta pede ("o que é" → definição, "exemplo" → exemplo resolvido…). */
    private function wanted_type(string $q): ?string {
        $n = Rag_text::normalize($q);
        if (preg_match('/\b(o que e|que e|what is|defin|qu est ce|que es|cos e)\b/', $n)) return 'definition';
        if (preg_match('/\b(exemplo|example|ejemplo|exemple|esempio)\b/', $n)) return 'worked_example';
        if (preg_match('/\b(exercicio|atividade|pratic|exercise|ejercicio|exercice|esercizio)\b/', $n)) return 'exercise';
        return null;
    }

    private function norm_fraction(string $f): string {
        return preg_replace('/\s*\/\s*/', '/', trim($f));
    }

    /** O excerto usa os mesmos números do exercício do aluno (≥ 2 em comum)? Então não serve como exemplo de apoio. */
    private function same_numbers(?string $json, array $exclude): bool {
        if (!$json || !$exclude) return false;
        $nums = json_decode($json, true) ?: [];
        return count(array_intersect($nums, $exclude)) >= 2;
    }

    /** Nota 0–3 do LLM para cada um dos 6 melhores (JSON); em falha mantém a ordem original. */
    private function llm_rerank(string $query, array $scored): array {
        $top = array_slice($scored, 0, 6);
        $list = '';
        foreach ($top as $i => $r) $list .= $i . ': ' . mb_substr(preg_replace('/\s+/u', ' ', preg_replace('/^\[[^\]]*\]\s*/u', '', $r['text'])), 0, 300) . "\n";
        try {
            $resp = $this->ollama->chat(
                'Você avalia relevância. Responda SÓ com JSON {"0":n,"1":n,...}, n de 0 (irrelevante) a 3 (responde diretamente) para a pergunta.',
                [['role' => 'user', 'content' => "Pergunta: {$query}\n\nTrechos:\n{$list}"]],
                ['temperature' => 0, 'num_predict' => 60], 'json');
            $notes = json_decode($resp, true);
            if (!is_array($notes)) return $scored;
            foreach ($top as $i => &$r) $r['score'] = round($r['score'] + 0.5 * (float) ($notes[(string) $i] ?? 0), 3);
            unset($r);
            $rest = array_slice($scored, 6);
            usort($top, function ($a, $b) { return $b['score'] <=> $a['score']; });
            return array_merge($top, $rest);
        } catch (\Throwable $e) {
            return $scored;
        }
    }

    /** Regista o rastro (interno) e limpa campos auxiliares. */
    private function finish(array $opts, array $out, array $scored, float $t0, string $rewritten): array {
        $abstained = !$out;
        $this->last['abstained'] = $abstained;
        $this->last['latency_ms'] = (int) round((microtime(true) - $t0) * 1000);
        $this->last['query_id'] = null;

        if (($opts['trace'] ?? true) && (bool) ($this->CI->config->item('rag_trace') ?? true)) {
            try {
                $this->CI->db->insert('rag_queries', [
                    'session_id' => isset($opts['session_id']) ? mb_substr((string) $opts['session_id'], 0, 100) : null,
                    'student_id' => $opts['student_id'] ?? null,
                    'query' => mb_substr((string) ($opts['query'] ?? ''), 0, 2000),
                    'rewritten_query' => mb_substr($rewritten, 0, 2000),
                    'concept_id' => $opts['concept_id'] ?? null,
                    'language' => $opts['language'] ?? null,
                    'filters_json' => json_encode(['band' => $opts['mastery_band'] ?? null, 'prereq' => $opts['prereq_ids'] ?? [], 'vector' => $this->last['vector']]),
                    'abstained' => (int) $abstained,
                    'candidates' => $this->last['candidates'],
                    'latency_ms' => $this->last['latency_ms'],
                    'source' => $opts['source'] ?? 'tutor',
                ]);
                $qid = (int) $this->CI->db->insert_id();
                $this->last['query_id'] = $qid;
                $usedIds = array_column($out, 'id');
                $rank = 0;
                foreach (array_slice($scored ?: $out, 0, 12) as $r) {
                    $rank++;
                    $this->CI->db->insert('rag_query_results', [
                        'query_id' => $qid, 'chunk_id' => $r['id'], 'rank_position' => $rank,
                        'score_bm25' => $r['_bm25'] ?? 0, 'score_vector' => $r['_vector'] ?? 0,
                        'score_rerank' => $r['_rerank'] ?? 0, 'score_final' => $r['score'],
                        'used_in_prompt' => (int) in_array($r['id'], $usedIds, true),
                    ]);
                }
            } catch (\Throwable $e) {
                log_message('error', 'rag trace: ' . $e->getMessage());
            }
        }
        foreach ($out as &$r) { unset($r['_tokens'], $r['_bm25'], $r['_vector'], $r['_rerank'], $r['numbers_json']); }
        unset($r);
        return $out;
    }
}
