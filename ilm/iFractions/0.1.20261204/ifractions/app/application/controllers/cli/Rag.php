<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * cli/Rag — manutenção do RAG do Tutor IA pela linha de comando.
 *
 *   php app/index.php cli/rag indexar            indexa os materiais "pending"
 *   php app/index.php cli/rag indexar 7          (re)indexa o material 7
 *   php app/index.php cli/rag indexar todos      (re)indexa todos os materiais
 *   php app/index.php cli/rag vetores [7]        (re)gera só os embeddings (um material ou todos)
 *   php app/index.php cli/rag estado             resumo: materiais, excertos, vetores, OCR, modelo
 *   php app/index.php cli/rag buscar "metade"    testa a recuperação (use termos sem acento na URL)
 */
class Rag extends CI_Controller {

    public function __construct() {
        parent::__construct();
        if (!is_cli()) {
            show_404();
        }
        ifr_sync_db_timezone($this->db);
    }

    public function indexar($id = null) {
        $this->load->library('services/MaterialIndexer_service', null, 'indexer');
        if ($id === 'todos') {
            $ids = array_column($this->db->select('id')->order_by('id')->get('didactic_materials')->result_array(), 'id');
            foreach ($ids as $mid) {
                $this->_print((int) $mid, $this->indexer->index_material((int) $mid));
            }
            return;
        }
        $result = $id !== null
            ? [(int) $id => $this->indexer->index_material((int) $id)]
            : $this->indexer->index_pending(1000);
        if (!$result) {
            echo "Nenhum material pendente.\n";
            return;
        }
        foreach ($result as $mid => $r) $this->_print($mid, $r);
    }

    public function vetores($id = null) {
        $this->load->library('services/MaterialIndexer_service', null, 'indexer');
        $ids = $id !== null ? [(int) $id]
            : array_map('intval', array_column($this->db->select('id')->where('indexing_status', 'indexed')->order_by('id')->get('didactic_materials')->result_array(), 'id'));
        foreach ($ids as $mid) {
            $ok = $this->indexer->embed_material($mid);
            printf("#%d  vetores %s\n", $mid, $ok ? 'ok' : 'NÃO gerados (modelo indisponível?)');
        }
    }

    public function estado() {
        $this->load->library('Ocr_service', null, 'ocr');
        $q = function ($sql) { return $this->db->query($sql)->row_array(); };
        $m = $q("SELECT COUNT(*) total, SUM(indexing_status='indexed') indexed, SUM(indexing_status='pending') pending, SUM(indexing_status='error') err FROM didactic_materials");
        $c = $q("SELECT COUNT(*) n, SUM(concept_id IS NOT NULL) linked FROM ia_knowledge_chunks WHERE material_id IS NOT NULL");
        $v = $q("SELECT COUNT(*) n, MAX(model) model, MAX(dimensions) dim FROM chunk_embeddings");
        $r = $q("SELECT COUNT(*) n, SUM(abstained) ab FROM rag_queries");
        echo "Materiais: {$m['total']} (indexados {$m['indexed']}, pendentes {$m['pending']}, com erro {$m['err']})\n";
        echo "Excertos:  {$c['n']} (ligados a conceitos: {$c['linked']})\n";
        echo "Vetores:   {$v['n']}" . ($v['n'] ? " ({$v['model']}, {$v['dim']} dim)" : '') . "\n";
        echo "Consultas registadas: {$r['n']} (abstenções: " . (int) $r['ab'] . ")\n";
        $o = $this->ocr->status();
        echo 'OCR:       ' . ($o['available'] ? 'disponível' : 'indisponível') . " — tesseract: " . ($o['tesseract'] ?: '-') . " | pdftoppm: " . ($o['pdftoppm'] ?: '-') . "\n";
    }

    public function buscar($query = '') {
        $this->load->library('services/MaterialRag_service', null, 'rag');
        $found = $this->rag->search(['query' => urldecode($query), 'language' => 'pt', 'limit' => 5, 'source' => 'cli']);
        foreach ($found as $r) {
            printf("%.2f  «%s» p.%d [%s]  %s\n", $r['score'], $r['title'], $r['page_number'], $r['chunk_type'],
                mb_substr(preg_replace('/\s+/u', ' ', $r['text']), 0, 110));
        }
        $l = $this->rag->last();
        printf("-- candidatos: %d | vetorial: %s | abstenção: %s | %d ms\n", $l['candidates'], $l['vector'] ? 'sim' : 'não', $l['abstained'] ? 'sim' : 'não', $l['latency_ms'] ?? 0);
    }

    /** Explicação de uma página (a mesma do clique no menu de materiais): php app/index.php cli/rag explicar 12 5 */
    public function explicar($id = 0, $page = 1) {
        $this->load->library('services/TutorIa_service', null, 'tis');
        $r = $this->tis->explain_page(1, (int) $id, (int) $page, 'pt');
        echo $r['response'] . "\n";
    }

    /** Testa o OCR numa página de um material: php app/index.php cli/rag ocr 13 1 */
    public function ocr($id = 0, $page = 1) {
        $m = $this->db->where('id', (int) $id)->get('didactic_materials')->row_array();
        if (!$m) { echo "Material não encontrado.\n"; return; }
        $this->load->library('Ocr_service', null, 'ocr');
        $t0 = microtime(true);
        $r = $this->ocr->ocr_pdf(FCPATH . '../' . $m['file_path'], $m['language'], [(int) $page]);
        $res = $r[(int) $page] ?? null;
        if (!$res) { echo "Sem resultado.\n"; return; }
        printf("Página %d de «%s»: confiança %.1f%%, %d caracteres, %.1f s\n---\n%s\n", $page, $m['title'], $res['confidence'], mb_strlen($res['text']), microtime(true) - $t0, mb_substr($res['text'], 0, 500));
    }

    /** Simula a busca do tutor para um aluno (perfil BKT + conceito em foco): php app/index.php cli/rag tutor 5 "como somar" */
    public function tutor($studentId = 0, $question = '') {
        $this->load->library('services/KnowledgeRetriever_service', null, 'kr');
        $this->load->library('services/FractionRag_service', null, 'fr');
        $profile = $this->fr->build_learner_profile((int) $studentId, null, null);
        echo 'Conceito em foco: ' . ($profile['focus_concept']['label'] ?? '(nenhum)') . ' | faixa: ' . ($profile['mastery_band'] ?? '-') . "\n";
        $ex = $this->kr->retrieve($profile, urldecode((string) $question) ?: ($profile['focus_concept']['label'] ?? 'frações'), null, 'pt');
        foreach ($ex as $r) {
            printf("%.2f  «%s» p.%d [%s]\n", $r['score'], $r['title'], $r['page_number'], $r['chunk_type']);
        }
        foreach ($this->kr->digest($ex, 140) as $d) echo "  · $d\n";
    }

    private function _print(int $mid, array $r): void {
        printf("#%d  %-8s  %3d excerto(s), %3d página(s), OCR %d, vetores %s  %s\n",
            $mid, $r['status'], $r['chunk_count'], $r['pages'], $r['ocr_pages'] ?? 0, !empty($r['embedded']) ? 'sim' : 'não', $r['error'] ?? '');
    }
}
