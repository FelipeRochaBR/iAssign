<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * FractionRag_service — RAG + engenharia de contexto do Tutor IA (PHP puro).
 *
 * Pipeline por mensagem do aluno:
 *   1. PERFIL     build_learner_profile(): domínio BKT por conceito, conceito
 *                 em foco, faixa de domínio, pré-requisitos frágeis, conceitos
 *                 fracos/dominados, taxa de erro no jogo e tipos de erro.
 *   2. RECUPERAÇÃO retrieve(): MaterialRag_service busca DIRETO na base, nos
 *                 excertos (ia_knowledge_chunks) dos PDFs de `didactic_materials`
 *                 — nada é importado nem anexado ao chat. BM25 sobre pergunta +
 *                 exercício + conceitos com dificuldade (erros recentes, pré-
 *                 requisitos frágeis), reforçado por tema/palavras-chave, idioma
 *                 e nível de dificuldade; 2ª busca só pelos conceitos se a
 *                 pergunta for genérica.
 *   IMAGENS       a figura do exercício chega ao Llama descrita em palavras
 *                 (er_describe_image, a partir dos valores gravados da jogada);
 *                 páginas de material que falam de figura são marcadas para o
 *                 tutor pedir ao aluno que as observe no link.
 *   3. CONTEXTO   build_system_prompt(): monta o prompt de sistema em seções
 *                 (papel, regras socráticas, perfil, estratégia, materiais,
 *                 exercício, nível de dica, idioma) com orçamento de tamanho.
 *
 * O LLM recebe só números já calculados aqui e excertos da tabela — nunca
 * calcula estatísticas nem inventa conteúdo fora dos materiais.
 */
class FractionRag_service {

    // Mesmo limiar de domínio usado em Neo4jKnowledgeGraph_service::MASTERY_THRESHOLD.
    const MASTERY_THRESHOLD = 0.95;
    const WEAK_THRESHOLD = 0.50;

    const MAX_HINT_LEVEL = 3;

    const LANGUAGE_NAMES = [
        'pt' => 'português do Brasil',
        'en' => 'English',
        'fr' => 'français',
        'es' => 'español',
        'it' => 'italiano',
    ];

    private $CI;
    private $materials;
    private $bkt;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->config->load('llphant', false, true);
        $this->CI->load->library('services/MaterialRag_service', null, 'ragMaterialSearch');
        $this->CI->load->model('repositories/Bkt_repository', 'ragBktRepo');
        $this->materials = $this->CI->ragMaterialSearch;
        $this->bkt = $this->CI->ragBktRepo;
    }

    /**
     * Executa as 3 etapas e devolve tudo o que o chamador precisa.
     * @param array $exercise ['description', 'concept_id', 'error_category', 'game_name'] (todos opcionais)
     */
    public function prepare(int $studentId, string $question, array $exercise, string $language, int $hintLevel): array {
        $profile   = $this->build_learner_profile($studentId, $exercise['concept_id'] ?? null, $exercise['game_name'] ?? null);
        $materials = $this->retrieve($profile, $question, $exercise, $language);
        $system    = $this->build_system_prompt($profile, $materials, $exercise, $language, $hintLevel);

        return [
            'system_prompt' => $system,
            'profile'       => $profile,
            'materials'     => $materials,
        ];
    }

    // ── 1. Perfil do aluno ──────────────────────────────────────────────────

    public function build_learner_profile(int $studentId, ?int $conceptId, ?string $gameName): array {
        $mastery = [];
        foreach ($this->bkt->mastery_for_student($studentId) as $m) {
            $mastery[(int) $m['concept_id']] = [
                'concept_id'    => (int) $m['concept_id'],
                'label'         => $m['label'],
                'level'         => (int) $m['level'],
                'p_know'        => round((float) $m['p_know'], 2),
                'opportunities' => (int) $m['opportunities'],
            ];
        }
        $practiced = array_filter($mastery, fn($m) => $m['opportunities'] > 0);

        // Conceitos em que o aluno apresentou dificuldade: erros nos últimos 30 dias (mais erros primeiro).
        $recentErrors = $this->_recent_errors_by_concept($studentId);
        $difficulty = [];
        foreach ($recentErrors as $cid => $n) {
            if (isset($mastery[$cid])) $difficulty[] = $mastery[$cid] + ['recent_errors' => $n];
        }

        // Conceito em foco: o do exercício; senão o com mais erros recentes; senão o praticado
        // com menor domínio; senão o 1º do grafo.
        if ((!$conceptId || !isset($mastery[$conceptId])) && $difficulty) {
            $conceptId = $difficulty[0]['concept_id'];
        }
        if (!$conceptId || !isset($mastery[$conceptId])) {
            $conceptId = null;
            if ($practiced) {
                $sorted = $practiced;
                usort($sorted, fn($a, $b) => $a['p_know'] <=> $b['p_know']);
                $conceptId = $sorted[0]['concept_id'];
            } elseif ($mastery) {
                $conceptId = array_key_first($mastery);
            }
        }
        $focus = $conceptId ? $mastery[$conceptId] : null;

        $weak = array_values(array_filter($practiced, fn($m) => $m['p_know'] < self::WEAK_THRESHOLD && $m['concept_id'] !== $conceptId));
        usort($weak, fn($a, $b) => $a['p_know'] <=> $b['p_know']);
        $strong = array_values(array_filter($practiced, fn($m) => $m['p_know'] >= self::MASTERY_THRESHOLD));

        $prerequisites = [];
        if ($conceptId) {
            foreach ($this->_prerequisite_ids($conceptId) as $pid) {
                if (isset($mastery[$pid])) $prerequisites[] = $mastery[$pid];
            }
        }
        $fragilePrereqs = array_values(array_filter($prerequisites, fn($p) => $p['p_know'] < self::MASTERY_THRESHOLD));

        $avg = $practiced ? array_sum(array_column($practiced, 'p_know')) / count($practiced) : null;

        return [
            'student_id'          => $studentId,
            'overall_level'       => $this->_overall_level($avg, count($practiced)),
            'avg_p_know'          => $avg !== null ? round($avg, 2) : null,
            'concepts_practiced'  => count($practiced),
            'focus_concept'       => $focus,
            'mastery_band'        => $focus ? $this->mastery_band($focus['p_know']) : 'reforco',
            'fragile_prerequisites' => $fragilePrereqs,
            'weak_concepts'       => array_slice($weak, 0, 3),
            'difficulty_concepts' => array_slice($difficulty, 0, 3),
            'strong_concepts'     => array_slice(array_column($strong, 'label'), 0, 5),
            'game_error_stats'    => $gameName ? $this->_game_error_stats($studentId, $gameName) : null,
            'error_categories'    => $this->_error_categories($studentId),
        ];
    }

    public function mastery_band(float $pKnow): string {
        if ($pKnow < self::WEAK_THRESHOLD) return 'reforco';
        if ($pKnow < self::MASTERY_THRESHOLD) return 'consolidacao';
        return 'aprofundamento';
    }

    // ── 2. Recuperação ──────────────────────────────────────────────────────

    /**
     * Busca DIRETA nos materiais guardados na base (didactic_materials → ia_knowledge_chunks):
     * nada é importado nem anexado ao chat. A consulta junta a pergunta (peso maior), o
     * exercício em discussão e os conceitos em que o aluno tem dificuldade (erros recentes e
     * pré-requisitos frágeis). Se a pergunta for genérica ("não entendi") e nada casar, faz
     * uma 2ª busca só pelos conceitos com dificuldade.
     */
    public function retrieve(array $profile, string $question, array $exercise, string $language): array {
        $concepts = array_values(array_unique(array_filter(array_merge(
            [$profile['focus_concept']['label'] ?? ''],
            array_column($profile['difficulty_concepts'] ?? [], 'label'),
            array_column($profile['fragile_prerequisites'] ?? [], 'label')
        ))));
        $queryParts = [$question, $question];
        if (!empty($exercise['description'])) $queryParts[] = $exercise['description'];
        $queryParts[] = implode(' ', array_slice($concepts, 0, 3));

        $opts = [
            'query'             => implode(' ', $queryParts),
            'focus_label'       => $profile['focus_concept']['label'] ?? '',
            'language'          => $language,
            'fallback_language' => $language === 'pt' ? 'en' : 'pt',
            'mastery_band'      => $profile['mastery_band'] ?? '',
            // Filtro por conceito do grafo: o do foco + pré-requisitos frágeis (RagPipeline_service)
            'concept_id'        => $profile['focus_concept']['concept_id'] ?? null,
            'prereq_ids'        => array_column($profile['fragile_prerequisites'] ?? [], 'concept_id'),
            'student_id'        => $profile['student_id'] ?? null,
            // Não entregar a resposta pronta: excertos com os mesmos números do exercício do aluno são descartados
            'exclude_numbers'   => $this->_fractions_in((string) ($exercise['description'] ?? '') . ' ' . $question),
        ];
        $found = $this->materials->search($opts);
        if (!$found && $concepts) {
            $found = $this->materials->search(['query' => implode(' ', $concepts) . ' frações'] + $opts);
        }
        return $found;
    }

    /** Frações escritas como a/b no texto (para excluir excertos com os mesmos números do exercício). */
    private function _fractions_in(string $text): array {
        return preg_match_all('/\b\d+\s*\/\s*\d+\b/u', $text, $m) ? array_values(array_unique($m[0])) : [];
    }

    /** O excerto fala de uma figura/desenho? (a figura do PDF não chega ao Llama, só o texto da página) */
    public static function mentions_figure(string $text): bool {
        return (bool) preg_match('/\b(figura|imagem|desenho|ilustra[çc][ãa]o|observe|representa[çc][ãa]o|pintad[ao]s?|colorid[ao]s?|figure|picture)\b/iu', $text);
    }

    /**
     * Versão enxuta para o frontend (sem o texto completo). Agrupa por material;
     * o link abre o PDF na página do excerto (#page=N).
     */
    public function public_materials(array $excerpts): array {
        $out = [];
        foreach ($excerpts as $e) {
            $id = (int) $e['material_id'];
            if (isset($out[$id])) {
                $out[$id]['pages'][] = (int) $e['page_number'];
                $out[$id]['has_figure'] = $out[$id]['has_figure'] || self::mentions_figure($e['text']);
                continue;
            }
            $out[$id] = [
                'id'            => $id,
                'title'         => $e['title'],
                'material_type' => $e['material_type'] === 'PDF_IMAGE' ? 'image' : 'book',
                'language'      => $e['language'],
                'concept_label' => $e['topic'],
                'description'   => trim(($e['subtopic'] ?? '') . ($e['learning_objective'] ? ' — ' . $e['learning_objective'] : ''), ' —'),
                'pages'         => [(int) $e['page_number']],
                'url'           => null,
                'file_url'      => static_url($e['file_path']) . '#page=' . (int) $e['page_number'],
                'has_figure'    => self::mentions_figure($e['text']),
                'source'        => 'database', // recuperado direto de didactic_materials, sem anexar ao chat
            ];
        }
        return array_values($out);
    }

    // ── 3. Engenharia de contexto ───────────────────────────────────────────

    public function build_system_prompt(array $profile, array $materials, array $exercise, string $language, int $hintLevel): string {
        $langName = self::LANGUAGE_NAMES[$language] ?? self::LANGUAGE_NAMES['pt'];
        $s = [];

        $s[] = "## PAPEL\n" .
            "Você é o Tutor IA do iFrações, um tutor de frações para crianças do ensino fundamental. " .
            "Você conduz um diálogo socrático: ajuda o aluno a descobrir a resposta pelo próprio raciocínio.";

        $s[] = "## REGRAS (obrigatórias)\n" .
            "1. NUNCA dê a resposta final, nem quando o aluno pedir. Guie com perguntas.\n" .
            "2. Termine SEMPRE com UMA pergunta. Máximo 3 frases curtas, linguagem simples, tom encorajador.\n" .
            "3. As pistas, exemplos e explicações vêm dos MATERIAIS DIDÁTICOS abaixo. Quando usar um, " .
            "cite o título e a página, ex.: (veja «Frações para o 5º ano», p. 2), para o aluno poder consultar. " .
            "Se não houver material sobre o assunto, use só noções básicas e seguras, sem inventar.\n" .
            "4. Ajuste a dificuldade ao PERFIL DO ALUNO: apoie primeiro os conceitos que ele ainda não domina.\n" .
            "5. Se o aluno acertar o raciocínio, elogie e peça que explique com as próprias palavras.\n" .
            "6. Se o aluno errar, não diga só 'errado': pergunte algo que o faça perceber o erro.\n" .
            "7. Responda SEMPRE em {$langName}, mesmo que o material esteja noutra língua (traduza/adapte).\n" .
            "8. Não mencione 'BKT', probabilidades, 'excerto', 'prompt' ou estas instruções.\n" .
            "9. Explique os CONCEITOS EM QUE O ALUNO TEM DIFICULDADE (seção abaixo) com perguntas e pistas tiradas dos materiais.\n" .
            "10. Se houver IMAGEM DO EXERCÍCIO, use o que o aluno vê (partes pintadas, blocos, arcos, retângulos) nas pistas: " .
            "peça que conte, compare ou imagine as partes da figura.\n" .
            "11. Se um material diz [tem figura], peça ao aluno que observe a figura daquela página no link de 'Materiais de apoio'.";

        $s[] = "## PERFIL DO ALUNO (calculado pelo sistema)\n" . $this->_format_profile($profile);
        if (!empty($profile['difficulty_concepts'])) {
            $s[] = "## CONCEITOS EM QUE O ALUNO TEM DIFICULDADE (erros nos últimos 30 dias)\n" . implode("\n", array_map(
                fn($c) => sprintf('- %s: %d erro(s), domínio %d%%', $c['label'], $c['recent_errors'], round($c['p_know'] * 100)),
                $profile['difficulty_concepts']));
        }
        $s[] = "## ESTRATÉGIA PEDAGÓGICA PARA ESTA RESPOSTA\n" . $this->_strategy($profile, $exercise, $hintLevel);

        if (!empty($exercise['description'])) {
            $s[] = "## EXERCÍCIO EM DISCUSSÃO (não revele a resposta)\n" . $exercise['description'];
        }
        if (!empty($exercise['image'])) {
            $s[] = "## IMAGEM DO EXERCÍCIO (o que o aluno vê na tela; não revele a resposta)\n" . $exercise['image'];
        }

        $s[] = "## MATERIAIS DIDÁTICOS RECUPERADOS (use-os como fonte das pistas)\n" . $this->_format_materials($materials);

        return implode("\n\n", $s);
    }

    /** Perguntas de fecho (uma por idioma) quando o modelo não termina com pergunta. */
    const FOLLOW_UP_QUESTIONS = [
        'pt' => 'Consegue explicar isso com as suas palavras, usando um exemplo?',
        'en' => 'Can you explain that in your own words, with an example?',
        'fr' => 'Peux-tu l\'expliquer avec tes propres mots, avec un exemple ?',
        'es' => '¿Puedes explicarlo con tus propias palabras, con un ejemplo?',
        'it' => 'Puoi spiegarlo con parole tue, con un esempio?',
    ];

    /**
     * Lembrete curto anexado à última mensagem do aluno (só para o LLM).
     * Repete as regras essenciais perto do fim do contexto, onde modelos
     * pequenos prestam mais atenção.
     */
    public function turn_reminder(string $language, int $hintLevel, bool $hasMaterials): string {
        $langName = self::LANGUAGE_NAMES[$language] ?? self::LANGUAGE_NAMES['pt'];
        $pista = $hasMaterials
            ? ($hintLevel >= 1
                ? 'dê UMA pista tirada dos materiais e cite o título e a página'
                : 'faça uma pergunta orientadora inspirada nos materiais')
            : 'faça uma pergunta orientadora simples';
        return "[Instrução ao tutor, não mostrar: responda em {$langName}, no máximo 3 frases; {$pista}; " .
               "NÃO dê a resposta final; TERMINE com uma pergunta ao aluno.]";
    }

    /**
     * Limpeza da resposta do modelo local: remove rótulos internos que o modelo
     * por vezes copia ([M1], "Material: [M2]") e garante o fecho socrático
     * (uma pergunta ao aluno).
     */
    public function postprocess_socratic(string $text, string $language): string {
        $text = preg_replace('/\[(?:Instru[cç][aã]o ao tutor)[^\]]*\]/iu', '', $text);
        $text = preg_replace('/\(\s*Material:\s*\[M\d+\][^)]*\)/u', '', $text);
        $text = preg_replace('/\[M\d+\]\s*/u', '', $text);
        $text = trim(preg_replace("/[ \t]+\n/u", "\n", $text));
        $text = preg_replace('/\n{3,}/u', "\n\n", $text);
        if ($text !== '' && mb_strpos($text, '?') === false) {
            $text .= "\n\n" . (self::FOLLOW_UP_QUESTIONS[$language] ?? self::FOLLOW_UP_QUESTIONS['pt']);
        }
        return $text;
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    private function _format_profile(array $p): string {
        $l = [];
        $l[] = "- Nível geral: {$p['overall_level']} ({$p['concepts_practiced']} conceito(s) praticado(s))";
        if ($p['focus_concept']) {
            $f = $p['focus_concept'];
            $l[] = sprintf('- Conceito em foco: %s — domínio %d%% (%s), %d tentativa(s)',
                $f['label'], round($f['p_know'] * 100), $this->_band_label($p['mastery_band']), $f['opportunities']);
        }
        if ($p['fragile_prerequisites']) {
            $l[] = '- Pré-requisitos ainda frágeis: ' . $this->_concept_list($p['fragile_prerequisites']);
        }
        if ($p['weak_concepts']) {
            $l[] = '- Outros conceitos com dificuldade: ' . $this->_concept_list($p['weak_concepts']);
        }
        if ($p['strong_concepts']) {
            $l[] = '- Já domina: ' . implode(', ', $p['strong_concepts']) . ' (use como ponto de apoio)';
        }
        if ($p['game_error_stats']) {
            $g = $p['game_error_stats'];
            $l[] = sprintf('- Neste jogo: %s%% de erros (%d de %d tentativas)', $g['rate'], $g['errors'], $g['total']);
        }
        if ($p['error_categories']) {
            $parts = [];
            foreach ($p['error_categories'] as $cat => $n) $parts[] = $this->_error_label($cat) . ": {$n}";
            $l[] = '- Tipos de erro nos últimos 90 dias: ' . implode(', ', $parts);
        }
        return implode("\n", $l);
    }

    private function _strategy(array $p, array $exercise, int $hintLevel): string {
        $l = [];
        switch ($p['mastery_band']) {
            case 'reforco':
                $l[] = '- Faixa REFORÇO: parta de representações concretas (barras, pizzas, objetos) e de números pequenos.';
                if ($p['fragile_prerequisites']) {
                    $l[] = '- Antes do conceito em foco, verifique com uma pergunta o pré-requisito frágil: '
                        . $p['fragile_prerequisites'][0]['label'] . '.';
                }
                break;
            case 'consolidacao':
                $l[] = '- Faixa CONSOLIDAÇÃO: peça para o aluno explicar o procedimento e justificar cada passo.';
                break;
            default:
                $l[] = '- Faixa APROFUNDAMENTO: desafie com generalizações, outro método ou um caso parecido mais difícil.';
        }

        switch ($exercise['error_category'] ?? $this->_dominant_error_category($p)) {
            case 'conceptual':
                $l[] = '- Erro conceitual: questione o significado (o que representa o numerador/denominador, o tamanho das partes).';
                break;
            case 'procedural':
                $l[] = '- Erro de procedimento: peça que descreva os passos que seguiu e encontre onde o caminho mudou.';
                break;
            case 'careless':
                $l[] = '- Erro de distração: peça que confira a resposta com uma estimativa ou com a barra de frações.';
                break;
        }

        $hintLevel = max(0, min(self::MAX_HINT_LEVEL, $hintLevel));
        $hints = [
            0 => 'Nível de dica 0: faça uma pergunta orientadora concreta, inspirada no material (ex.: uma representação para o aluno imaginar), sem dar a resposta.',
            1 => 'Nível de dica 1: dê UMA pista tirada de um material (ideia-chave ou representação), citando título e página.',
            2 => 'Nível de dica 2: use o material para indicar o próximo passo, sem fazer o cálculo pelo aluno.',
            3 => 'Nível de dica 3: mostre um exemplo PARECIDO do material (com outros números) e peça que aplique ao seu caso.',
        ];
        $l[] = '- ' . $hints[$hintLevel];
        return implode("\n", $l);
    }

    private function _format_materials(array $excerpts): string {
        if (!$excerpts) {
            return '(nenhum material didático indexado sobre este assunto)';
        }
        $maxChars = (int) ($this->CI->config->item('rag_excerpt_chars') ?: 650);
        $out = [];
        foreach ($excerpts as $i => $e) {
            // Remove o cabeçalho técnico "[título — p. N]" gravado na indexação.
            $content = preg_replace('/^\[[^\]]*\]\s*/u', '', $e['text']);
            $content = trim(preg_replace('/\s+/u', ' ', $content));
            if (mb_strlen($content) > $maxChars) {
                $content = mb_substr($content, 0, $maxChars) . '…';
            }
            $meta = ['p. ' . (int) $e['page_number'], 'idioma: ' . $e['language']];
            if ($e['topic'])             $meta[] = 'tema: ' . $e['topic'] . ($e['subtopic'] ? ' / ' . $e['subtopic'] : '');
            if ($e['difficulty_level']) $meta[] = 'nível: ' . $e['difficulty_level'];
            $figure = self::mentions_figure($e['text']) ? ' [tem figura]' : '';
            $out[] = sprintf("--- Material «%s», página %d%s (%s)\n%s", $e['title'], (int) $e['page_number'], $figure,
                implode(', ', array_slice($meta, 1)), $content);
        }
        return implode("\n\n", $out);
    }

    private function _prerequisite_ids(int $conceptId): array {
        $rows = $this->CI->db->select('source_node_id')
            ->where('target_node_id', $conceptId)
            ->order_by('weight', 'DESC')
            ->get('knowledge_graph_edges')->result_array();
        return array_map('intval', array_column($rows, 'source_node_id'));
    }

    private function _game_error_stats(int $studentId, string $gameName): ?array {
        $row = $this->CI->db->query(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN result IN ('error', 'timeout') THEN 1 ELSE 0 END) AS errors
             FROM game_results WHERE student_id = ? AND game_name = ?",
            [$studentId, $gameName]
        )->row_array();
        $total = (int) ($row['total'] ?? 0);
        if ($total === 0) return null;
        $errors = (int) $row['errors'];
        return ['total' => $total, 'errors' => $errors, 'rate' => round($errors * 100 / $total, 1)];
    }

    /** [concept_id => nº de erros] nos últimos 30 dias, pelo histórico do BKT (resposta já ligada ao conceito). */
    private function _recent_errors_by_concept(int $studentId): array {
        $rows = $this->CI->db->query(
            "SELECT concept_id, COUNT(*) AS n FROM bkt_mastery_history
              WHERE student_id = ? AND result <> 'hit' AND created_at >= (NOW() - INTERVAL 30 DAY)
              GROUP BY concept_id ORDER BY n DESC, MAX(created_at) DESC",
            [$studentId]
        )->result_array();
        $out = [];
        foreach ($rows as $r) $out[(int) $r['concept_id']] = (int) $r['n'];
        return $out;
    }

    private function _error_categories(int $studentId): array {
        $rows = $this->CI->db->query(
            "SELECT ep.error_category, COUNT(*) AS n
             FROM error_patterns ep
             JOIN game_results gr ON gr.id = ep.game_result_id
             WHERE gr.student_id = ? AND gr.created_at >= (NOW() - INTERVAL 90 DAY)
               AND ep.error_category IS NOT NULL
             GROUP BY ep.error_category
             ORDER BY n DESC",
            [$studentId]
        )->result_array();
        $out = [];
        foreach ($rows as $r) $out[$r['error_category']] = (int) $r['n'];
        return $out;
    }

    private function _dominant_error_category(array $profile): ?string {
        return $profile['error_categories'] ? array_key_first($profile['error_categories']) : null;
    }

    private function _overall_level(?float $avg, int $practiced): string {
        if ($avg === null || $practiced === 0) return 'iniciante (ainda sem tentativas registradas)';
        if ($avg < self::WEAK_THRESHOLD) return 'iniciante';
        if ($avg < 0.8) return 'em progresso';
        return 'avançado';
    }

    private function _concept_list(array $items): string {
        return implode(', ', array_map(fn($c) => sprintf('%s (%d%%)', $c['label'], round($c['p_know'] * 100)), $items));
    }

    private function _band_label(string $band): string {
        return ['reforco' => 'reforço', 'consolidacao' => 'consolidação', 'aprofundamento' => 'aprofundamento'][$band] ?? $band;
    }

    private function _error_label(string $cat): string {
        return ['conceptual' => 'conceitual', 'procedural' => 'procedimento', 'careless' => 'distração'][$cat] ?? $cat;
    }
}
