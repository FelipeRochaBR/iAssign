<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/rag/DocumentCleaner.php';
require_once APPPATH . 'libraries/rag/SemanticChunker.php';
require_once APPPATH . 'libraries/rag/ConceptLinker.php';
require_once APPPATH . 'libraries/rag/RankFusion.php';

/**
 * MaterialIndexer_service — Engenharia de dados / documental / indexação do RAG do Tutor IA.
 *
 *   didactic_materials.file_path (PDF)
 *     1. extract   Pdf_text_extractor → texto por página            → material_pages.raw_text
 *     2. ocr       Ocr_service (Tesseract) nas páginas sem texto     → material_pages (extraction_method = ocr)
 *     3. clean     DocumentCleaner (cabeçalhos/rodapés, hifenização) → material_pages.clean_text
 *     4. chunk     SemanticChunker (estrutura: exemplo/definição/exercício…) → ia_knowledge_chunks
 *     5. graph     ConceptLinker liga excertos aos conceitos do grafo → ia_knowledge_chunks.concept_id + material_concepts
 *     6. embed     Ollama (nomic-embed-text) → vetores normalizados  → chunk_embeddings
 *   Cada etapa fica registada em indexing_jobs; o resultado final em didactic_materials.indexing_status.
 *
 * Cada excerto leva um cabeçalho com título/tema/subtema para que a busca lexical também encontre o material
 * pelo assunto. Nunca lança exceção: o resultado fica no próprio material.
 */
class MaterialIndexer_service {

    const MIN_TEXT_CHARS = 40;   // abaixo disto o PDF é considerado sem texto (digitalizado)
    const EMPTY_PAGE_CHARS = 15;

    private $CI;
    private $pdf;
    private $ollama;
    private $ocr = null;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->config->load('llphant', false, true);
        $this->CI->load->library('Pdf_text_extractor', null, 'ragPdf');
        $this->CI->load->library('Ollama_client', null, 'ragOllama');
        $this->CI->load->library('Rag_text');
        $this->pdf = $this->CI->ragPdf;
        $this->ollama = $this->CI->ragOllama;
    }

    /**
     * Indexa (ou reindexa) um material.
     * @return array{status:string, chunk_count:int, error:?string, pages:int, ocr_pages:int, embedded:bool}
     */
    public function index_material(int $materialId): array {
        @set_time_limit(0);
        $material = $this->CI->db->where('id', $materialId)->get('didactic_materials')->row_array();
        if (!$material) {
            return ['status' => 'error', 'chunk_count' => 0, 'error' => 'Material não encontrado', 'pages' => 0, 'ocr_pages' => 0, 'embedded' => false];
        }

        try {
            // 1. extract
            $job = $this->job_start($materialId, 'extract');
            $raw = $this->pdf->pages(FCPATH . '../' . $material['file_path']);
            $rawChars = array_sum(array_map('mb_strlen', $raw));
            $this->job_done($job, ['pages' => count($raw), 'chars' => $rawChars]);

            // 2. ocr (só PDF digitalizado, ou PDF praticamente sem texto)
            $method = array_fill_keys(array_keys($raw), 'native');
            $conf = [];
            $needOcr = $material['material_type'] === 'PDF_IMAGE' || $rawChars < self::MIN_TEXT_CHARS;
            if ($needOcr) {
                $empty = array_keys(array_filter($raw, function ($t) { return mb_strlen(trim($t)) < self::EMPTY_PAGE_CHARS; }));
                if ($empty) {
                    $job = $this->job_start($materialId, 'ocr');
                    $ocr = $this->ocr();
                    if ($ocr->available()) {
                        try {
                            $res = $ocr->ocr_pdf(FCPATH . '../' . $material['file_path'], (string) $material['language'], $empty);
                            foreach ($res as $n => $r) {
                                if (mb_strlen(trim($r['text'])) >= self::EMPTY_PAGE_CHARS) {
                                    $raw[$n] = $r['text']; $method[$n] = 'ocr'; $conf[$n] = $r['confidence'];
                                }
                            }
                            $this->job_done($job, ['ocr_pages' => count($res), 'avg_conf' => $conf ? round(array_sum($conf) / count($conf), 1) : null]);
                        } catch (\Throwable $e) {
                            $this->job_done($job, [], 'error', $e->getMessage());
                        }
                    } else {
                        $this->job_done($job, [], 'skipped', 'Tesseract/Poppler não instalados');
                    }
                }
            }
            $totalChars = array_sum(array_map('mb_strlen', $raw));
            if ($totalChars < self::MIN_TEXT_CHARS) {
                $msg = $material['material_type'] === 'PDF_IMAGE'
                    ? 'PDF digitalizado sem camada de texto: instale o Tesseract + Poppler (OCR) ou envie uma versão com texto reconhecido.'
                    : 'Não foi encontrado texto no PDF. Se for digitalizado, marque-o como "PDF imagem" para usar OCR.';
                return $this->_finish($materialId, 'error', 0, $msg, count($raw), 0, false);
            }

            // 3. clean
            $job = $this->job_start($materialId, 'clean');
            $clean = DocumentCleaner::clean_pages($raw);
            $this->store_pages($materialId, $raw, $clean, $method, $conf);
            $this->job_done($job, ['chars_before' => $totalChars, 'chars_after' => array_sum(array_map('mb_strlen', $clean))]);

            // 4. chunk
            $job = $this->job_start($materialId, 'chunk');
            $chunks = SemanticChunker::chunk($clean, ['target' => (int) ($this->CI->config->item('rag_chunk_chars') ?: 900)]);
            if (!$chunks) {
                $this->job_done($job, [], 'error', 'Nenhum excerto gerado');
                return $this->_finish($materialId, 'error', 0, 'O texto extraído não gerou excertos utilizáveis.', count($raw), 0, false);
            }
            $this->job_done($job, ['chunks' => count($chunks), 'types' => array_count_values(array_column($chunks, 'chunk_type'))]);

            // 5. graph (conceitos) + gravação
            $job = $this->job_start($materialId, 'graph');
            $ids = $this->store_chunks($material, $chunks);
            $linked = $this->link_concepts($material, $chunks, $ids);
            $this->job_done($job, ['linked_chunks' => $linked]);

            // 6. embed
            $embedded = $this->embed_material($materialId);
            $ocrPages = count(array_filter($method, function ($m) { return $m === 'ocr'; }));
            return $this->_finish($materialId, 'indexed', count($chunks), null, count($raw), $ocrPages, $embedded);
        } catch (\Throwable $e) {
            log_message('error', "Indexação do material {$materialId}: " . $e->getMessage());
            return $this->_finish($materialId, 'error', 0, mb_substr($e->getMessage(), 0, 480), 0, 0, false);
        }
    }

    /** Indexa todos os materiais em estado pending (uso: CLI / botão "indexar pendentes"). */
    public function index_pending(int $limit = 20): array {
        $ids = array_column($this->CI->db->select('id')->where('indexing_status', 'pending')
            ->order_by('id')->limit($limit)->get('didactic_materials')->result_array(), 'id');
        $out = [];
        foreach ($ids as $id) {
            $out[(int) $id] = $this->index_material((int) $id);
        }
        return $out;
    }

    /**
     * (Re)gera só os vetores de um material (sem reler o PDF). Devolve false se não houver modelo/servidor.
     * Vetores guardados normalizados em chunk_embeddings (cosseno = produto escalar).
     */
    public function embed_material(int $materialId): bool {
        $model = (string) $this->CI->config->item('rag_embedding_model');
        if ($model === '') return false;
        $job = $this->job_start($materialId, 'embed');
        $rows = $this->CI->db->select('id, text')->where('material_id', $materialId)->order_by('chunk_order')->get('ia_knowledge_chunks')->result_array();
        if (!$rows) { $this->job_done($job, [], 'skipped', 'sem excertos'); return false; }

        $vectors = [];
        foreach (array_chunk($rows, 16) as $batch) {
            $vecs = $this->ollama->embed(array_map(function ($r) { return mb_substr($r['text'], 0, 2000); }, $batch), $model);
            if ($vecs === null) {
                $this->job_done($job, [], 'skipped', "modelo {$model} indisponível no Ollama (ollama pull {$model})");
                return false;
            }
            foreach ($batch as $i => $r) $vectors[$r['id']] = RankFusion::normalize_vector($vecs[$i]);
        }

        $this->CI->db->trans_start();
        $this->CI->db->query('DELETE e FROM chunk_embeddings e JOIN ia_knowledge_chunks k ON k.id = e.chunk_id WHERE k.material_id = ?', [$materialId]);
        foreach ($vectors as $chunkId => $v) {
            $this->CI->db->insert('chunk_embeddings', [
                'chunk_id' => $chunkId, 'model' => $model, 'dimensions' => count($v),
                'vector' => json_encode(array_map(function ($x) { return round($x, 6); }, $v)),
            ]);
        }
        $this->CI->db->trans_complete();
        $this->job_done($job, ['vectors' => count($vectors), 'model' => $model]);
        return (bool) $this->CI->db->trans_status();
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    private function ocr() {
        if ($this->ocr === null) {
            $this->CI->load->library('Ocr_service', null, 'ragOcr');
            $this->ocr = $this->CI->ragOcr;
        }
        return $this->ocr;
    }

    private function store_pages(int $materialId, array $raw, array $clean, array $method, array $conf): void {
        $this->CI->db->where('material_id', $materialId)->delete('material_pages');
        foreach ($raw as $n => $text) {
            $c = (string) ($clean[$n] ?? '');
            $this->CI->db->insert('material_pages', [
                'material_id' => $materialId, 'page_number' => $n,
                'raw_text' => $text, 'clean_text' => $c,
                'extraction_method' => $method[$n] ?? 'native',
                'ocr_confidence' => $conf[$n] ?? null,
                'has_figure' => (int) (bool) preg_match('/\b(figura|fig\.|desenho|ilustra[cç][aã]o|figure|diagram)\b/iu', $c),
                'char_count' => mb_strlen($c), 'content_hash' => sha1($c),
            ]);
        }
    }

    /** @return array<int,int> índice do excerto => id gravado */
    private function store_chunks(array $m, array $chunks): array {
        // Cabeçalho repetido em cada excerto: dá contexto ao LLM e ao BM25.
        $header = $m['title'];
        if ($m['topic'])    $header .= ' — ' . $m['topic'];
        if ($m['subtopic']) $header .= ' / ' . $m['subtopic'];

        $materialId = (int) $m['id'];
        $ids = [];
        $this->CI->db->trans_start();
        $this->CI->db->where('material_id', $materialId)->delete('ia_knowledge_chunks'); // cascade: vetores e ligações
        foreach ($chunks as $i => $c) {
            $this->CI->db->insert('ia_knowledge_chunks', [
                'source_key'   => "material:{$materialId}:{$i}",
                'material_id'  => $materialId,
                'page_number'  => $c['page_number'],
                'page_to'      => $c['page_to'],
                'chunk_order'  => $i,
                'chunk_type'   => $c['chunk_type'],
                'language'     => $m['language'],
                'difficulty'   => $m['difficulty_level'],
                'numbers_json' => $c['numbers'] ? json_encode($c['numbers']) : null,
                'token_count'  => $c['token_count'],
                'content_hash' => $c['content_hash'],
                'text'         => mb_substr("[{$header} — p. {$c['page_number']}]\n" . $c['text'], 0, 20000),
            ]);
            $ids[$i] = (int) $this->CI->db->insert_id();
        }
        $this->CI->db->trans_complete();
        if (!$this->CI->db->trans_status()) {
            throw new RuntimeException('Falha ao gravar os excertos na base de dados');
        }
        return $ids;
    }

    /** Liga cada excerto (e o material) aos conceitos do grafo. @return int excertos ligados */
    private function link_concepts(array $m, array $chunks, array $ids): int {
        $nodes = $this->CI->db->select('id, label')->where('is_active', 1)->get('knowledge_graph_nodes')->result_array();
        $concepts = array_column($nodes, 'label', 'id');
        if (!$concepts) return 0;

        $this->CI->db->where('material_id', $m['id'])->where('source', 'auto')->delete('material_concepts');
        $linked = 0;
        // Metadados do material (tema, subtema, palavras-chave) ligam o material inteiro
        $metaText = implode(' ', [$m['title'], $m['topic'], $m['subtopic'], $m['keywords'], $m['learning_objective']]);
        foreach (ConceptLinker::link($metaText, $concepts, 3) as $cid => $w) {
            $this->CI->db->insert('material_concepts', ['material_id' => $m['id'], 'chunk_id' => null, 'concept_id' => $cid, 'weight' => $w, 'source' => 'auto']);
        }
        foreach ($chunks as $i => $c) {
            $links = ConceptLinker::link($c['text'], $concepts, 2);
            if (!$links) continue;
            $linked++;
            $first = true;
            foreach ($links as $cid => $w) {
                if ($first) {
                    $this->CI->db->where('id', $ids[$i])->update('ia_knowledge_chunks', ['concept_id' => $cid]);
                    $first = false;
                }
                $this->CI->db->insert('material_concepts', ['material_id' => $m['id'], 'chunk_id' => $ids[$i], 'concept_id' => $cid, 'weight' => $w, 'source' => 'auto']);
            }
        }
        return $linked;
    }

    private function job_start(int $materialId, string $stage): int {
        $this->CI->db->insert('indexing_jobs', [
            'material_id' => $materialId, 'stage' => $stage, 'status' => 'running', 'started_at' => date('Y-m-d H:i:s'),
        ]);
        return (int) $this->CI->db->insert_id();
    }

    private function job_done(int $jobId, array $stats = [], string $status = 'done', ?string $error = null): void {
        $this->CI->db->where('id', $jobId)->update('indexing_jobs', [
            'status' => $status, 'finished_at' => date('Y-m-d H:i:s'),
            'error' => $error !== null ? mb_substr($error, 0, 480) : null,
            'stats_json' => $stats ? json_encode($stats, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }

    private function _finish(int $id, string $status, int $total, ?string $error, int $pages, int $ocrPages, bool $embedded): array {
        if ($status === 'error') {
            $this->CI->db->where('material_id', $id)->delete('ia_knowledge_chunks');
        }
        $this->CI->db->where('id', $id)->update('didactic_materials', [
            'indexing_status' => $status,
            'chunk_count'     => $total,
            'indexing_error'  => $error,
            'indexed_at'      => date('Y-m-d H:i:s'),
        ]);
        return ['status' => $status, 'chunk_count' => $total, 'error' => $error, 'pages' => $pages, 'ocr_pages' => $ocrPages, 'embedded' => $embedded];
    }
}
