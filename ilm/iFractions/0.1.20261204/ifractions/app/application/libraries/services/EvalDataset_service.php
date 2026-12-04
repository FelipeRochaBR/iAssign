<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/rag/EvalMetrics.php';

/**
 * EvalDataset_service — conjunto de ouro do Tutor/RAG, gerado a partir da tabela original
 * (didactic_materials → ia_knowledge_chunks), para que a resposta correta seja CONHECIDA.
 *
 *  1. Perguntas de conceito   "O que é {conceito}?" + 2 paráfrases (grupo = consistência).
 *                             Esperado: um excerto do conceito (ligado pelo grafo) e a palavra-chave do conceito.
 *  2. Perguntas de cálculo    "Quanto é a/b + c/d?" extraídas de exemplos resolvidos dos materiais e verificadas
 *                             aritmeticamente. Esperado: o excerto com o exemplo e o resultado.
 *  3. Perguntas SEM resposta  fora do domínio (para medir a abstenção).
 *
 * `reviewed = 0` até o professor rever (a execução usa todas; o painel mostra quantas estão revistas).
 */
class EvalDataset_service {

    const GENERIC_WORDS = ['fracao', 'fracoes', 'conceito', 'de', 'e', 'no', 'com'];

    const UNANSWERABLE = [
        'pt' => ['Qual é a capital da França?', 'Como faço um bolo de cenoura?', 'Quem ganhou a Copa do Mundo de 2002?', 'O que é fotossíntese?',
                 'Explique a teoria da relatividade.', 'Quais são os planetas do sistema solar?', 'Como se escreve um e-mail formal?',
                 'Qual é a fórmula da água?', 'Quem pintou a Mona Lisa?', 'Como funciona um motor a combustão?'],
        'en' => ['What is the capital of Japan?', 'Who wrote Romeo and Juliet?'],
        'es' => ['¿Cuál es la capital de Argentina?', '¿Quién descubrió América?'],
        'fr' => ['Quelle est la capitale de l\'Italie ?', 'Qui a peint les Nymphéas ?'],
        'it' => ['Qual è la capitale della Spagna?', 'Chi ha scritto la Divina Commedia?'],
    ];

    private $CI;

    public function __construct() {
        $this->CI =& get_instance();
    }

    /** @return array{concept:int,calc:int,unanswerable:int,total:int} perguntas inseridas (novas) */
    public function generate(int $maxCalc = 25): array {
        $n = ['concept' => 0, 'calc' => 0, 'unanswerable' => 0];
        $n['concept'] = $this->concept_questions();
        $n['calc'] = $this->calc_questions($maxCalc);
        $n['unanswerable'] = $this->unanswerable_questions();
        $n['total'] = array_sum($n);
        return $n;
    }

    public function counts(): array {
        $r = $this->CI->db->query("SELECT COUNT(*) total, SUM(kind='answerable') answerable, SUM(kind='unanswerable') unanswerable, SUM(reviewed=1) reviewed FROM eval_questions")->row_array();
        return array_map('intval', $r);
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    private function concept_questions(): int {
        $inserted = 0;
        $nodes = $this->CI->db->select('id, label')->where('is_active', 1)->get('knowledge_graph_nodes')->result_array();
        foreach ($nodes as $node) {
            $chunk = $this->CI->db->query(
                "SELECT k.id, k.material_id, k.text, k.content_hash FROM ia_knowledge_chunks k
                   JOIN didactic_materials m ON m.id = k.material_id
                  WHERE k.concept_id = ? AND m.indexing_status = 'indexed' AND m.language = 'pt'
                  ORDER BY FIELD(k.chunk_type, 'definition', 'worked_example', 'rule', 'exercise', 'text'), k.chunk_order LIMIT 1", [$node['id']])->row_array();
            if (!$chunk) continue; // sem excerto nos materiais para este conceito → não há resposta conhecida
            $label = $node['label'];
            $keywords = $this->keywords_for($label);
            $phrasings = ["O que é {$label}?", "Explique {$label}.", "Não entendi {$label}, pode me ajudar?"];
            foreach ($phrasings as $q) {
                $inserted += $this->insert([
                    'question' => $q, 'equivalent_group' => 'concept-' . $node['id'], 'kind' => 'answerable',
                    'expected_answer' => $label, 'expected_keywords' => json_encode($keywords, JSON_UNESCAPED_UNICODE),
                    'expected_chunk_id' => $chunk['id'], 'expected_material_id' => $chunk['material_id'], 'concept_id' => $node['id'],
                    'language' => 'pt', 'source_row_hash' => $chunk['content_hash'],
                ]);
            }
        }
        return $inserted;
    }

    private function calc_questions(int $max): int {
        $inserted = 0; $seen = [];
        $rows = $this->CI->db->query(
            "SELECT k.id, k.material_id, k.concept_id, k.text, k.content_hash FROM ia_knowledge_chunks k
               JOIN didactic_materials m ON m.id = k.material_id
              WHERE m.indexing_status = 'indexed' AND m.language = 'pt' AND k.text LIKE '%/%' AND k.text LIKE '%=%'
              ORDER BY k.id")->result_array();
        $re = '/(\d+)\s*\/\s*(\d+)\s*([+\-×x÷])\s*(\d+)\s*\/\s*(\d+)\s*=\s*(\d+)(?:\s*\/\s*(\d+))?/u';
        foreach ($rows as $r) {
            if ($inserted >= $max * 2) break;
            if (!preg_match($re, $r['text'], $m)) continue;
            $check = EvalMetrics::math_check($m[0]);
            if ($check['total'] !== 1 || $check['wrong'] !== 0) continue;       // só contas aritmeticamente corretas
            $op = $m[3] === 'x' ? '×' : $m[3];
            $expr = "{$m[1]}/{$m[2]} {$op} {$m[4]}/{$m[5]}";
            $result = $m[6] . (isset($m[7]) && $m[7] !== '' ? '/' . $m[7] : '');
            if (isset($seen[$expr])) continue;
            $seen[$expr] = true;
            $group = 'calc-' . substr(sha1($expr), 0, 10);
            foreach (["Quanto é {$expr}?", "Calcule {$expr}."] as $q) {
                $inserted += $this->insert([
                    'question' => $q, 'equivalent_group' => $group, 'kind' => 'answerable',
                    'expected_answer' => "{$expr} = {$result}", 'expected_keywords' => json_encode([$result]),
                    'expected_chunk_id' => $r['id'], 'expected_material_id' => $r['material_id'], 'concept_id' => $r['concept_id'],
                    'language' => 'pt', 'source_row_hash' => $r['content_hash'],
                ]);
            }
        }
        return $inserted;
    }

    private function unanswerable_questions(): int {
        $inserted = 0;
        foreach (self::UNANSWERABLE as $lang => $list) {
            foreach ($list as $q) {
                $inserted += $this->insert([
                    'question' => $q, 'equivalent_group' => null, 'kind' => 'unanswerable', 'expected_answer' => null,
                    'language' => $lang, 'source_row_hash' => sha1('unanswerable:' . $q),
                ]);
            }
        }
        return $inserted;
    }

    private function insert(array $row): int {
        $exists = $this->CI->db->where('question', $row['question'])->where('language', $row['language'])->count_all_results('eval_questions');
        if ($exists) return 0;
        $this->CI->db->insert('eval_questions', $row);
        return 1;
    }

    /** Palavra(s) específica(s) do conceito que a resposta/contexto deve conter. */
    private function keywords_for(string $label): array {
        $fold = function ($s) { return IfrTutor_FractionMath::fold($s); };
        $words = array_filter(preg_split('/\s+/u', $fold($label)), function ($w) { return mb_strlen($w) >= 4 && !in_array($w, self::GENERIC_WORDS, true); });
        return $words ? array_values($words) : ['fracao'];
    }
}
