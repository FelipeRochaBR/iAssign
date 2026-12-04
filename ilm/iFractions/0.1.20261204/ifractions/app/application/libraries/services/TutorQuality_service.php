<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * TutorQuality_service — dados do painel "Qualidade do tutor" (tutor-ia.html, só professor/direção/admin).
 *
 *   overview()  última execução da avaliação (6 métricas + metas), histórico, estado do índice, estatísticas do RAG
 *               e qualidade pedagógica REAL das respostas do tutor (tutor_events)
 *   traces()    rastreabilidade: de onde veio cada recuperação (material, página, pontuações) — uso interno;
 *               o aluno nunca vê título/página dentro da resposta.
 */
class TutorQuality_service {

    private $CI;

    public function __construct() {
        $this->CI =& get_instance();
    }

    public function overview(): array {
        $db = $this->CI->db;
        $runs = $db->select('id, mode, llm_model, embedding_model, prompt_version, summary_json, passed, started_at, finished_at')
            ->order_by('id', 'DESC')->limit(8)->get('eval_runs')->result_array();
        foreach ($runs as &$r) { $r['summary'] = json_decode((string) $r['summary_json'], true) ?: null; unset($r['summary_json']); }
        unset($r);

        $q = function ($sql) use ($db) { return $db->query($sql)->row_array() ?: []; };
        $mat = $q("SELECT COUNT(*) materials, SUM(indexing_status='indexed') indexed, SUM(indexing_status='error') errors, SUM(indexing_status='pending') pending FROM didactic_materials");
        $chk = $q("SELECT COUNT(*) chunks, SUM(concept_id IS NOT NULL) linked, SUM(chunk_type='definition') definitions, SUM(chunk_type='worked_example') examples, SUM(chunk_type='exercise') exercises FROM ia_knowledge_chunks WHERE material_id IS NOT NULL");
        $vec = $q("SELECT COUNT(*) vectors, MAX(model) model, MAX(dimensions) dimensions FROM chunk_embeddings");
        $ocrPages = (int) ($q("SELECT COUNT(*) n FROM material_pages WHERE extraction_method = 'ocr'")['n'] ?? 0);

        $rag = $q("SELECT COUNT(*) queries, COALESCE(SUM(abstained),0) abstained, ROUND(AVG(latency_ms)) avg_latency_ms,
                          COALESCE(SUM(filters_json LIKE '%\"vector\":true%'),0) with_vector
                     FROM rag_queries WHERE source = 'tutor' AND created_at >= (NOW() - INTERVAL 30 DAY)");
        $src = $q("SELECT COUNT(*) used,
                          COALESCE(SUM(k.concept_id IS NOT NULL AND q.concept_id IS NOT NULL AND k.concept_id = q.concept_id),0) on_concept,
                          COALESCE(SUM(q.concept_id IS NOT NULL),0) with_concept
                     FROM rag_query_results r JOIN rag_queries q ON q.id = r.query_id JOIN ia_knowledge_chunks k ON k.id = r.chunk_id
                    WHERE q.source = 'tutor' AND r.used_in_prompt = 1 AND q.created_at >= (NOW() - INTERVAL 30 DAY)");
        $ped = $q("SELECT COUNT(*) turns, COALESCE(SUM(safety IS NOT NULL AND safety <> ''),0) safety_flags,
                          COALESCE(SUM(numeric_ok = 0),0) numeric_wrong, COALESCE(SUM(numeric_ok IS NOT NULL),0) numeric_checked,
                          ROUND(AVG(rag_confidence), 2) rag_confidence, ROUND(AVG(latency_ms)) avg_latency_ms
                     FROM tutor_events WHERE created_at >= (NOW() - INTERVAL 30 DAY)");

        $this->CI->load->library('Ocr_service', null, 'qOcr');
        $set = $q("SELECT COUNT(*) total, COALESCE(SUM(kind='answerable'),0) answerable, COALESCE(SUM(kind='unanswerable'),0) unanswerable, COALESCE(SUM(reviewed=1),0) reviewed FROM eval_questions");

        return [
            'latest'  => $runs[0] ?? null,
            'history' => array_map(function ($r) { return ['id' => (int) $r['id'], 'mode' => $r['mode'], 'passed' => $r['passed'] === null ? null : (bool) $r['passed'],
                                                         'started_at' => $r['started_at'], 'accuracy' => $r['summary']['accuracy'] ?? null,
                                                         'retrieval' => $r['summary']['retrieval'] ?? null, 'abstention' => $r['summary']['abstention'] ?? null,
                                                         'consistency' => $r['summary']['consistency'] ?? null]; }, $runs),
            'dataset' => array_map('intval', $set),
            'index'   => ['materials' => array_map('intval', $mat), 'chunks' => array_map('intval', $chk), 'vectors' => $vec,
                          'ocr_pages' => $ocrPages, 'ocr_available' => $this->CI->qOcr->available(), 'vector_search' => 'PHP (cosseno com pré-filtro)'],
            'rag'     => ['queries' => (int) ($rag['queries'] ?? 0), 'abstained' => (int) ($rag['abstained'] ?? 0), 'with_vector' => (int) ($rag['with_vector'] ?? 0),
                          'avg_latency_ms' => (int) ($rag['avg_latency_ms'] ?? 0),
                          'source_relevance' => ($src['with_concept'] ?? 0) > 0 ? round($src['on_concept'] / $src['with_concept'], 3) : null],
            'pedagogy' => ['turns' => (int) ($ped['turns'] ?? 0), 'safety_flags' => (int) ($ped['safety_flags'] ?? 0),
                           'pedagogy_score' => ($ped['turns'] ?? 0) > 0 ? round(1 - $ped['safety_flags'] / $ped['turns'], 3) : null,
                           'numeric_checked' => (int) ($ped['numeric_checked'] ?? 0), 'numeric_wrong' => (int) ($ped['numeric_wrong'] ?? 0),
                           'math_ok' => ($ped['numeric_checked'] ?? 0) > 0 ? round(1 - $ped['numeric_wrong'] / $ped['numeric_checked'], 3) : null,
                           'rag_confidence' => $ped['rag_confidence'] !== null ? (float) $ped['rag_confidence'] : null,
                           'avg_latency_ms' => (int) ($ped['avg_latency_ms'] ?? 0)],
            'targets' => EvalMetrics::TARGETS,
        ];
    }

    /** Últimas recuperações com os excertos devolvidos (rastreabilidade). */
    public function traces(int $limit = 25): array {
        $limit = max(1, min(100, $limit));
        $qs = $this->CI->db->select('id, session_id, student_id, query, rewritten_query, concept_id, language, abstained, candidates, latency_ms, source, created_at')
            ->order_by('id', 'DESC')->limit($limit)->get('rag_queries')->result_array();
        if (!$qs) return [];
        $ids = array_column($qs, 'id');
        $rows = $this->CI->db->query(
            "SELECT r.query_id, r.rank_position, r.score_bm25, r.score_vector, r.score_rerank, r.score_final, r.used_in_prompt,
                    k.id chunk_id, k.page_number, k.chunk_type, m.title, m.language
               FROM rag_query_results r JOIN ia_knowledge_chunks k ON k.id = r.chunk_id JOIN didactic_materials m ON m.id = k.material_id
              WHERE r.query_id IN (" . implode(',', array_map('intval', $ids)) . ") ORDER BY r.query_id, r.rank_position")->result_array();
        $by = [];
        foreach ($rows as $r) $by[$r['query_id']][] = $r;
        foreach ($qs as &$q) { $q['results'] = $by[$q['id']] ?? []; $q['abstained'] = (bool) $q['abstained']; }
        unset($q);
        return $qs;
    }
}
