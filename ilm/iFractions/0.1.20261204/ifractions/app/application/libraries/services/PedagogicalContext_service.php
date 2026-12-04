<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/domain/ExerciseReconstructor.php';

/**
 * PedagogicalContext_service — "Pedagogical Context Builder" do tutor socrático (engenharia de contexto).
 *
 * Combina, a cada mensagem, o que o sistema sabe do aluno (StudentContext_service), o conhecimento
 * recuperado pelo RAG (KnowledgeRetriever_service) e a estratégia pedagógica adequada ao momento:
 *
 *   dados do estudante + histórico de erros + tentativas anteriores + nível de compreensão
 *   + conhecimento de apoio (privado) + estratégia  →  prompt de sistema do LLaMA
 *
 * Escada socrática (hint_level): 0 perguntas orientadoras · 1 pistas conceptuais · 2 exemplos práticos ·
 * 3 explicação pedagógica completa — sempre sem entregar a resposta do exercício. Depois de cada resposta
 * do aluno a estratégia se ajusta pela avaliação do raciocínio (insuficiente / parcial / total).
 *
 * Também escolhe as FIGURAS (do exercício errado, do jogo ou, opcionalmente, externas) — sempre com
 * legenda e pergunta orientadora — e filtra da resposta qualquer menção a documentos/páginas/links.
 */
class PedagogicalContext_service {

    const MAX_HINT_LEVEL = 3;
    /** Versão do prompt pedagógico (config/prompts/tutor_v8.php); gravada em tutor_events e eval_runs. */
    const PROMPT_VERSION = 'tutor_v8';

    private $CI;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->config->load('tutor_visuals', false, true);
        $this->CI->config->load('tutor_figure_texts', false, true);
        $this->CI->load->library('services/FractionRag_service', null, 'pcRag'); // garante a classe (constantes de idioma)
    }

    // ── Prompt do tutor ──────────────────────────────────────────────────────

    /**
     * @param array  $ctx       StudentContext_service::build()
     * @param string[] $knowledge KnowledgeRetriever_service::digest() (privado)
     * @param array  $state     ['hint_level' => int, 'turn_count' => int, 'understanding' => ?string (da última resposta),
     *                           'opening' => bool, 'has_visual' => bool, 'overcome' => bool]
     */
    public function build_system_prompt(array $ctx, array $knowledge, string $language, array $state, array $gameKnowledge = []): string {
        $lang = FractionRag_service::LANGUAGE_NAMES[$language] ?? FractionRag_service::LANGUAGE_NAMES['pt'];
        $concept = $ctx['concept']['label'];
        $s = [];

        // Instruções fixas versionadas em config/prompts/<versão>.php (papel, escopo e regras)
        $this->CI->config->load('prompts/' . self::PROMPT_VERSION, false, true);
        $repl = ['{concept}' => $concept, '{lang}' => $lang];
        $s[] = $this->CI->config->item('tutor_prompt_role');
        $s[] = strtr($this->CI->config->item('tutor_prompt_scope'), $repl);
        $s[] = strtr($this->CI->config->item('tutor_prompt_rules'), $repl);

        $s[] = "## ALUNO (contexto individual, calculado pelo sistema)\n" . $this->_format_student($ctx);
        $s[] = "## ERROS DO ALUNO NESTE CONCEITO (ainda não superados)\n" . $this->_format_errors($ctx);
        if ($ctx['history']) {
            $s[] = "## TENTATIVAS ANTERIORES (avaliação do raciocínio do aluno, da mais antiga à mais recente)\n" .
                implode(' → ', array_map(fn($h) => $this->_understanding_label($h['understanding']), $ctx['history']));
        }
        $s[] = "## ESTRATÉGIA PEDAGÓGICA PARA ESTA RESPOSTA\n" . $this->_strategy($ctx, $state);
        if ($gameKnowledge) {
            $s[] = "## O JOGO QUE O ALUNO JOGOU (como funciona; use o cenário e as figuras dele para ensinar, sem citar documentação)\n" .
                implode("\n\n", array_map(fn($g) => $g['text'], $gameKnowledge));
        }
        $s[] = "## CONHECIMENTO DE APOIO (privado: não cite nem mostre; use para explicar)\n" .
            ($knowledge ? implode("\n\n", array_map(fn($k, $i) => '(' . ($i + 1) . ') ' . $k, $knowledge, array_keys($knowledge))) : '(sem conteúdo específico: use só noções básicas e seguras de frações, sem inventar)');

        return implode("\n\n", $s);
    }

    /** Lembrete curto colado à última mensagem do aluno (modelos pequenos esquecem regras longas). */
    public function turn_reminder(string $language, array $state): string {
        $lang = FractionRag_service::LANGUAGE_NAMES[$language] ?? FractionRag_service::LANGUAGE_NAMES['pt'];
        $u = $state['understanding'] ?? null;
        $step = $state['opening']
            ? 'faça a abertura em 4 blocos (Conceito, Antes de começar, Explicação, Exemplo) e termine com UMA pergunta para o aluno aplicar; até 8 frases curtas'
            : ($u === 'total' ? 'confirme o acerto e proponha um exercício parecido, com outros números, para verificar'
                : ($u === 'parcial' ? 'reconheça a parte certa e faça UMA pergunta sobre o que falta'
                    : 'dê UMA pista mais concreta (um exemplo simples) e uma pergunta'));
        return "[Instrução ao tutor, não mostrar: responda em {$lang}, " . ($state['opening'] ? '' : 'no máximo 4 frases; ') . "{$step}; NÃO dê a resposta final; " .
               "NÃO cite materiais, páginas nem links; TERMINE com uma pergunta.]";
    }

    /** Prompt da avaliação do raciocínio do aluno (resposta curta em JSON). */
    public function assessment_prompt(string $concept, string $tutorQuestion, string $studentAnswer): array {
        $system = "Você avalia o raciocínio de um aluno do ensino fundamental sobre o conceito «{$concept}». " .
            "Responda APENAS com JSON: {\"understanding\":\"total|parcial|insuficiente\",\"reason\":\"uma frase curta\"}. " .
            "total = explica corretamente com as próprias palavras; parcial = acerta parte da ideia ou o resultado sem justificar; " .
            "insuficiente = errado, vago, copiado da pergunta ou 'não sei'.";
        $user = "Pergunta do tutor: {$tutorQuestion}\nResposta do aluno: {$studentAnswer}";
        return [$system, $user];
    }

    // ── Limpeza da resposta ──────────────────────────────────────────────────

    /**
     * Apaga qualquer referência a documentos (título, página, link, "segundo o livro…") e garante o fecho
     * socrático (termina com pergunta).
     * @param string[] $sourceTitles títulos/autores dos documentos recuperados
     */
    public function sanitize(string $text, string $language, array $sourceTitles = []): string {
        $text = preg_replace('/\[(?:Instru[cç][aã]o ao tutor)[^\]]*\]/iu', '', $text);
        $text = preg_replace('/\[M\d+\]\s*/u', '', $text);
        foreach ($sourceTitles as $t) {
            if (mb_strlen($t) >= 4) $text = preg_replace('/' . preg_quote($t, '/') . '/iu', '', $text);
        }
        // (veja «Título», p. 2) · (Material: …) · (fonte: …)
        $text = preg_replace('/\((?:[^()]*\b(?:veja|ver|consulte|conforme|segundo|fonte|material|livro|p\.|pág\.?|página|page|source|book)\b[^()]*)\)/iu', '', $text);
        $text = preg_replace('/\b(?:p\.|pp\.|pág\.|págs\.|página|páginas|page|pages)\s*\d+(?:\s*[-–,e]\s*\d+)*/iu', '', $text);
        $text = preg_replace('~https?://\S+|www\.\S+~iu', '', $text);
        $text = preg_replace('/(?:segundo|de acordo com|conforme|no|do)\s+(?:o\s+|a\s+)?(?:livro|material|texto|manual|documento|pdf|excerto|trecho)\b[^.?!]*[,.]?/iu', '', $text);
        $text = preg_replace('/«[^»]{3,}»/u', '', $text);
        $text = trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/[ \t]+\n/u", "\n", $text)));
        $text = preg_replace('/\n{3,}/u', "\n\n", $text);
        $text = preg_replace('/\s+([,.;:?!])/u', '$1', $text);
        // Socrático = UMA pergunta por vez: modelos pequenos emendam várias; fica só até a primeira
        $firstQ = mb_strpos($text, '?');
        if ($firstQ !== false && mb_strrpos($text, '?') > $firstQ) {
            $text = trim(mb_substr($text, 0, $firstQ + 1));
        }
        if ($text !== '' && mb_strpos($text, '?') === false) {
            $text .= "\n\n" . (FractionRag_service::FOLLOW_UP_QUESTIONS[$language] ?? FractionRag_service::FOLLOW_UP_QUESTIONS['pt']);
        }
        return $text;
    }

    // ── Figuras ──────────────────────────────────────────────────────────────

    /** Grupo pedagógico do conceito (basic, sum, equiv, times, divide, plane, mixed). */
    public function concept_group(string $label): string {
        $map = $this->CI->config->item('tutor_concept_groups') ?: [];
        return $map[$label] ?? 'basic';
    }

    /**
     * Figuras de apoio (o aluno olha para compreender e responder), cada uma com legenda e pergunta orientadora:
     *   exercise  a figura do exercício que ele errou, SEM a resposta (js/tutor-figures.js → renderTutorExercise)
     *   concept   figura do conceito no estilo do livro (partes iguais, barras, círculos, faixas, fita, plano),
     *             com números de exemplo diferentes dos do exercício (renderTutorFigure)
     *   image     imagem do jogo em que ele errou (assets/img/info_box), modo A/B
     *   external  imagem de fonte externa https (opcional, config tutor_external_visuals)
     * @return array<int, array{kind:string, caption:string, question:string, visual_data?:array, spec?:array, src?:string, source?:string}>
     */
    public function visuals_for(array $ctx, string $language, int $turn): array {
        $group = $this->concept_group($ctx['concept']['label']);
        $texts = $this->CI->config->item('tutor_visual_texts')[$group] ?? $this->CI->config->item('tutor_visual_texts')['basic'];
        [$caption, $question] = $texts[$language] ?? $texts['pt'];
        $exTexts = $this->CI->config->item('tutor_exercise_texts');
        [$exCaption, $exQuestion] = $exTexts[$language] ?? $exTexts['pt'];
        $out = [];
        $errors = $ctx['errors'];
        $row = $errors ? $errors[$turn % count($errors)] : null; // varia entre os erros recentes a cada visita

        // 1. A figura do exercício que o aluno errou
        if ($row) {
            $visual = er_parse([
                'game_name' => $row['game_name'], 'game_mode' => $row['game_mode'], 'operator' => $row['operator'],
                'game_difficulty' => $row['game_difficulty'], 'details' => $row['details'],
            ]);
            if ($visual) {
                [$c, $q] = $this->figure_texts($this->_exercise_key($visual), $language, $this->_exercise_vars($visual), [$exCaption, $exQuestion]);
                $out[] = ['kind' => 'exercise', 'caption' => $c, 'question' => $q, 'visual_data' => $visual];
            }
        }
        // 2. A figura do conceito, no estilo do livro (sempre há uma)
        $examples = $this->CI->config->item('tutor_concept_examples')[$group] ?? [];
        if ($examples) {
            $spec = $examples[$turn % count($examples)];
            [$c, $q] = $this->figure_texts('concept_' . $spec['type'], $language, $this->_concept_vars($spec), [$caption, $question]);
            $out[] = ['kind' => 'concept', 'caption' => $c, 'question' => $q, 'spec' => $spec];
        }
        // 3. Imagem do JOGO em que o aluno errou (modo A/B); sem imagem própria, a do tema do conceito
        $byGame = $this->CI->config->item('tutor_game_images_by_game') ?: [];
        $images = [];
        if ($row && isset($byGame[$row['game_name']])) {
            $g = $byGame[$row['game_name']];
            $images = [$g[$row['game_mode'] === 'b' ? 'b' : 'a'] ?? reset($g)];
        }
        $images = $images ?: ($this->CI->config->item('tutor_game_images')[$group] ?? []);
        if ($images) {
            $src = $images[$turn % count($images)];
            if (is_file(FCPATH . '../' . $src)) {
                $imgKey = ($row && isset($byGame[$row['game_name']])) ? 'image_' . $row['game_name'] : 'image_generic';
                [$c, $q] = $this->figure_texts($imgKey, $language, [], [$caption, $question]);
                $out[] = ['kind' => 'image', 'caption' => $c, 'question' => $q, 'src' => static_url($src)];
            }
        }
        // 4. Fontes externas (opcional, só https)
        foreach ($this->CI->config->item('tutor_external_visuals') ?: [] as $ext) {
            if (($ext['group'] ?? '') === $group && preg_match('~^https://~i', (string) ($ext['src'] ?? ''))) {
                $out[] = ['kind' => 'external', 'caption' => $caption, 'question' => $question, 'src' => $ext['src'], 'source' => $ext['source'] ?? ''];
            }
        }
        return array_slice($out, 0, 3);
    }
    // ── Descrição pedagógica própria de cada figura ─────────────────────────

    /**
     * [explicação, pergunta] da figura, a partir de config/tutor_figure_texts.php, com os valores da figura
     * no lugar dos marcadores {x}. Sem texto para a chave: usa $fallback (legenda do grupo do conceito).
     */
    public function figure_texts(string $key, string $language, array $vars, array $fallback): array {
        $all = $this->CI->config->item('tutor_figure_texts') ?: [];
        $pair = $all[$key][$language] ?? ($all[$key]['pt'] ?? null);
        if (!$pair) return $fallback;
        $map = [];
        foreach ($vars as $k => $v) $map['{' . $k . '}'] = (string) $v;
        return [strtr($pair[0], $map), strtr($pair[1], $map)];
    }

    private function _exercise_key(array $v): string {
        $type = (string) ($v['type'] ?? '');
        if ($type === 'fraction_division' || $type === 'coordinate_plane') {
            return 'exercise_' . $type . '_' . (($v['game_mode'] ?? 'a') === 'b' ? 'b' : 'a');
        }
        return 'exercise_' . $type;
    }

    private function _exercise_vars(array $v): array {
        $f = fn($x) => isset($x['num'], $x['den']) ? $this->_frac((int) $x['num'], (int) $x['den']) : '';
        switch ($v['type'] ?? '') {
            case 'fraction_product':
                return ['a' => $f($v['factor_a'] ?? []), 'b' => $f($v['factor_b'] ?? [])];
            case 'fraction_division':
                return ['a' => $f($v['dividend'] ?? []), 'c' => $f($v['divisor'] ?? []), 'n' => (int) ($v['groups'] ?? 0)];
            case 'coordinate_plane':
                return ['den' => (int) ($v['denominator'] ?? 1), 'xt' => $v['target']['x_text'] ?? '', 'yt' => $v['target']['y_text'] ?? ''];
            case 'mixed_conversion':
                return ['n' => (int) ($v['improper']['num'] ?? 0), 'd' => (int) ($v['improper']['den'] ?? 1)];
            case 'bars_sum':
                return ['dens' => implode(', ', array_map(fn($d) => '1/' . (int) $d, (array) ($v['denominators'] ?? [])))];
            case 'bars_equivalence':
                return ['a' => $f($v['bar_a'] ?? []), 'b' => $f($v['bar_b'] ?? [])];
        }
        return [];
    }

    private function _concept_vars(array $s): array {
        $f = fn($x) => $this->_frac((int) $x['n'], (int) $x['d']);
        switch ($s['type']) {
            case 'parts': return ['den' => $s['den'], 'num' => $s['num']];
            case 'sum':
                $common = (int) ($s['a']['d'] * $s['b']['d'] / $this->_gcd((int) $s['a']['d'], (int) $s['b']['d']));
                return ['a' => $f($s['a']), 'b' => $f($s['b']), 'common' => $common];
            case 'equiv': return ['a' => $f($s['a']), 'b' => $f($s['b'])];
            case 'area': return ['a' => $f($s['a']), 'c' => $f($s['c']), 'total' => $s['a']['d'] * $s['c']['d']];
            case 'ribbon': return ['a' => $f($s['a']), 'c' => $f($s['c'])];
            case 'plane': return ['den' => $s['den'], 'xs' => $this->_frac((int) $s['x'], (int) $s['den']), 'ys' => $this->_frac((int) $s['y'], (int) $s['den'])];
            case 'mixed': return ['n' => $s['n'], 'd' => $s['d'], 'whole' => intdiv((int) $s['n'], (int) $s['d']), 'rest' => (int) $s['n'] % (int) $s['d']];
        }
        return [];
    }

    /** Fração em texto, simplificada; inteiro quando o denominador é 1. */
    private function _frac(int $n, int $d): string {
        if ($d <= 1) return (string) $n;
        $g = $this->_gcd(abs($n), $d);
        $n = intdiv($n, $g);
        $d = intdiv($d, $g);
        return $d === 1 ? (string) $n : $n . '/' . $d;
    }

    private function _gcd(int $a, int $b): int {
        while ($b) { [$a, $b] = [$b, $a % $b]; }
        return $a ?: 1;
    }
    // ── Internos ─────────────────────────────────────────────────────────────

    private function _format_student(array $ctx): string {
        $p = $ctx['profile'];
        $l = ["- Nível geral: {$p['overall_level']} ({$p['concepts_practiced']} conceito(s) praticado(s))"];
        if ($p['focus_concept']) {
            $f = $p['focus_concept'];
            $l[] = sprintf('- Conceito em estudo: %s — domínio %d%% (%s)', $f['label'], round($f['p_know'] * 100), $this->_band_label($p['mastery_band']));
        }
        if ($p['fragile_prerequisites']) {
            $l[] = '- Pré-requisitos ainda frágeis: ' . implode(', ', array_map(fn($c) => sprintf('%s (%d%%)', $c['label'], round($c['p_know'] * 100)), $p['fragile_prerequisites']));
        }
        if ($p['strong_concepts']) $l[] = '- Já domina (use como apoio): ' . implode(', ', $p['strong_concepts']);
        $l[] = sprintf('- Erros ainda não superados neste conceito: %d; tentativas de superação: %d', $ctx['concept']['errors'], $ctx['concept']['attempts']);
        $l[] = '- Erros já superados no total: ' . $ctx['overcome'];
        return implode("\n", $l);
    }

    private function _format_errors(array $ctx): string {
        if (!$ctx['errors']) return '(sem detalhe das jogadas)';
        $l = [];
        foreach ($ctx['errors'] as $i => $e) {
            $desc = trim(preg_replace('/\s+/u', ' ', (string) $e['description']));
            $l[] = sprintf('- Erro %d (%s%s): %s', $i + 1, $this->_category_label($e['error_category']),
                $e['status'] === 'em_aprendizagem' ? ', em aprendizagem' : '', mb_substr($desc, 0, 320));
        }
        return implode("\n", $l) . "\n(Os valores exatos da resposta correta não devem ser revelados.)";
    }

    private function _strategy(array $ctx, array $state): string {
        $l = [];
        $hint = max(0, min(self::MAX_HINT_LEVEL, (int) $state['hint_level']));
        $u = $state['understanding'] ?? null;

        if (!empty($state['overcome'])) {
            return "- O aluno demonstrou domínio: parabenize com entusiasmo, resuma em UMA frase o que ele aprendeu (com as suas palavras) e diga que esse erro foi superado. " .
                "Sem pergunta de dificuldade: convide-o a escolher outro assunto ou a jogar de novo.";
        }
        if (!empty($state['opening'])) {
            $l[] = '- ABERTURA: apresente-se em uma frase curta, diga que vão entender juntos o erro em «' . $ctx['concept']['label'] . '» e faça uma pergunta orientadora sobre o que o aluno viu/pensou no exercício.';
        } elseif ($u === 'total') {
            $l[] = '- O aluno raciocinou bem: confirme, peça que explique a ideia com as próprias palavras OU proponha um exercício semelhante (outros números) para verificar se compreendeu.';
        } elseif ($u === 'parcial') {
            $l[] = '- Compreensão PARCIAL: reconheça o que está certo e faça UMA pergunta focada exatamente no ponto que falta.';
        } elseif ($u === 'insuficiente') {
            $l[] = '- Compreensão INSUFICIENTE: volte ao concreto (barras, pizza, objetos) com um exemplo simples e uma pergunta mais fácil.';
        }
        $hints = [
            0 => 'Nível 0 (perguntas orientadoras): só perguntas que estimulem o raciocínio; nenhuma explicação ainda.',
            1 => 'Nível 1 (pistas conceptuais): dê UMA pista sobre a ideia-chave do conceito, sem resolver o exercício.',
            2 => 'Nível 2 (exemplo prático): mostre um exemplo PARECIDO com outros números e peça que o aluno aplique ao seu caso.',
            3 => 'Nível 3 (explicação pedagógica): explique o conceito com clareza, passo a passo, mas sem dar o resultado do exercício do aluno.',
        ];
        $l[] = '- ' . $hints[$hint];

        switch ($ctx['errors'][0]['error_category'] ?? null) {
            case 'conceptual': $l[] = '- Erro conceitual: questione o significado (o que representam numerador e denominador, o tamanho das partes).'; break;
            case 'procedural': $l[] = '- Erro de procedimento: peça que descreva os passos que seguiu e ache onde o caminho mudou.'; break;
            case 'careless':   $l[] = '- Erro de distração: peça que confira com uma estimativa ou com a figura.'; break;
        }
        if (!empty($state['has_visual'])) $l[] = '- Há uma FIGURA ao lado da sua mensagem: use-a na pergunta.';
        return implode("\n", $l);
    }

    private function _understanding_label(string $u): string {
        return ['total' => 'total', 'parcial' => 'parcial', 'insuficiente' => 'insuficiente'][$u] ?? $u;
    }

    private function _category_label(?string $c): string {
        return ['conceptual' => 'conceitual', 'procedural' => 'de procedimento', 'careless' => 'de distração'][$c] ?? 'a classificar';
    }

    private function _band_label(string $b): string {
        return ['reforco' => 'reforço', 'consolidacao' => 'consolidação', 'aprofundamento' => 'aprofundamento'][$b] ?? $b;
    }
}
