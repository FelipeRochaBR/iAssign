<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

/**
 * GraphKtAdvisor_service — inteligência pedagógica socrática com o Llama
 * (Ollama local, config/llphant.php → llama3.2:3b), interpretando o que o BKT
 * e o Graph KT (GraphKt_service) já calcularam:
 *
 *   for_student()   feedback individual (aluno) ou recomendações de intervenção (professor)
 *   explain_error() explica um erro de forma socrática, a partir da raiz no grafo
 *   exercise()      gera um exercício novo de frações no nível certo, com perguntas-guia
 *   for_class()     recomendações para a turma (gargalos, agrupamentos, ordem de revisão)
 *
 * O modelo NUNCA calcula nem decide domínio: recebe números prontos e deve
 * distinguir "domínio medido" de "indício do grafo". Respostas em cache em
 * llm_diagnostics (kind = 'graph_kt') enquanto o estado não mudar.
 */
class GraphKtAdvisor_service {

    const CACHE_HOURS = 24;

    const LANGS = ['pt' => 'português do Brasil', 'en' => 'English', 'fr' => 'français', 'es' => 'español', 'it' => 'italiano'];

    private $CI;
    private $lang = 'português do Brasil';

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->library('services/GraphKt_service', null, 'graphKt');
        $this->CI->load->library('Ollama_client', null, 'gktOllama');
    }

    public function set_language(?string $code): void {
        $this->lang = self::LANGS[$code ?? 'pt'] ?? self::LANGS['pt'];
    }

    private function _rules(): string {
        return "Responda em {$this->lang}. Use SOMENTE os dados fornecidos (calculados por Bayesian Knowledge Tracing e por um grafo de pré-requisitos); não invente números nem conceitos. "
             . "'dominio_medido' vem de respostas do próprio aluno; 'indicio_grafo' é só uma suspeita — nunca diga que o aluno domina algo que só tem indício.";
    }

    /** @param string $audience 'student' | 'professor' */
    public function for_student(int $studentId, string $audience, bool $force = false): array {
        $state = $this->CI->graphKt->student_state($studentId);
        $ctx = $this->_student_context($state);
        $system = $audience === 'student'
            ? "Você é um tutor socrático de frações, gentil e encorajador, falando com um estudante do ensino fundamental. " . $this->_rules() . "\n"
              . "Em até 5 frases curtas: valorize o que já vai bem; aponte a lacuna principal e por que ela importa; proponha os 2 próximos passos concretos; "
              . "termine com UMA pergunta que faça o aluno pensar (sem dar a resposta). Não use termos técnicos (BKT, probabilidade, grafo)."
            : "Você é um assistente pedagógico que apoia um professor de matemática (frações). " . $this->_rules() . "\n"
              . "Em até 6 tópicos curtos: diagnóstico (com a raiz provável dos erros e o tipo de evidência), risco, intervenção para a próxima aula, "
              . "atividade e nível recomendados, e como verificar se a intervenção funcionou.";
        return $this->_cached_generate('student', $studentId, 'feedback_' . $audience, $system, $ctx, $force);
    }

    public function explain_error(int $studentId, int $conceptId, bool $force = false): array {
        $state = $this->CI->graphKt->student_state($studentId);
        $diag = null;
        foreach ($state['diagnosticos'] as $d) if ((int) $d['concept_id'] === $conceptId) $diag = $d;
        if (!$diag) {
            throw new Api_exception('NOT_FOUND', 'Não há erros recentes neste conceito para explicar.', 404);
        }
        $ctx = [
            'conceito_com_erro' => $diag['label'],
            'erros_ultimos_30_dias' => $diag['erros_30d'] ?? null,
            'conclusao_do_sistema' => $diag['veredito'],
            'raiz_provavel' => $diag['raiz'] ? ['conceito' => $diag['raiz']['label'], 'tipo_evidencia' => $diag['raiz']['evidencia'] === 'direta' ? 'dominio_medido' : 'indicio_grafo',
                                               'valor_%' => (int) round($diag['raiz']['valor'] * 100)] : null,
            'caminho_de_pre_requisitos' => implode(' → ', $diag['caminho']),
        ];
        $system = "Você é um tutor socrático de frações falando com um estudante do ensino fundamental. " . $this->_rules() . "\n"
                . "Explique o erro em até 4 frases simples, ligando-o ao conceito-base (raiz provável), SEM dar respostas prontas. "
                . "Depois faça 2 perguntas curtas e encadeadas que levem o aluno a descobrir sozinho a ideia que falta.";
        return $this->_cached_generate('student', $studentId, 'erro_' . $conceptId, $system, $ctx, $force);
    }

    /**
     * Diagnóstico pedagógico da IA para os erros de UM conceito (Análise de erros).
     * O Llama recebe a análise já calculada (GraphKt_service::error_analysis) e só
     * interpreta: diagnóstico + recomendações para superar a dificuldade.
     * @param string $audience 'student' | 'professor'
     */
    public function error_concept(int $studentId, int $conceptId, string $audience, bool $force = false): array {
        $analysis = $this->CI->graphKt->error_analysis($studentId);
        $a = null;
        foreach ($analysis['conceitos'] as $c) if ((int) $c['concept_id'] === $conceptId) $a = $c;
        if (!$a || !$a['erros']) {
            throw new Api_exception('NOT_FOUND', 'Não há erros registrados neste conceito para analisar.', 404);
        }
        $pct = function ($x) { return $x === null ? null : (int) round($x * 100); };
        $ctx = [
            'conceito' => $a['label'],
            'respostas' => $a['respostas'], 'acertos' => $a['acertos'], 'erros' => $a['erros'],
            'taxa_erro_%' => $pct($a['taxa_erro']), 'dominio_medido_%' => $pct($a['dominio']),
            'maior_sequencia_de_erros' => $a['sequencia_max_erros'],
            'erros_recorrentes' => array_map(function ($r) { return "{$r['jogo']} · {$r['operacao']} · nível {$r['nivel']}: {$r['erros']} erros"; }, $a['recorrentes']),
            'tipos_de_dificuldade' => array_map(function ($t) { return "{$t['label']} ({$t['n']})"; }, $a['tipos']),
            'relacao_com_pre_requisitos' => $a['relacao_pre_requisitos'] ? [
                'conclusao_do_sistema' => $a['relacao_pre_requisitos']['veredito'],
                'raiz_provavel' => $a['relacao_pre_requisitos']['raiz'],
                'caminho' => implode(' → ', $a['relacao_pre_requisitos']['caminho']),
            ] : null,
            'pre_requisitos' => array_map(function ($p) use ($pct) {
                return $p['label'] . ': ' . ($p['dominio'] !== null ? 'dominio_medido ' . $pct($p['dominio']) . '%' : ($p['estimativa'] !== null ? 'indicio_grafo ' . $pct($p['estimativa']) . '%' : 'sem dados'));
            }, $a['pre_requisitos']),
        ];
        $system = ($audience === 'student'
            ? "Você é um tutor de frações, gentil e encorajador, falando com um estudante do ensino fundamental. Não use termos técnicos (BKT, probabilidade, grafo). "
            : "Você é um assistente pedagógico que apoia um professor de matemática (frações). ")
            . $this->_rules() . "\n"
            . "Escreva duas partes, com estes títulos exatos:\n"
            . "Diagnóstico: até 3 frases explicando o que os erros mostram (tipo de dificuldade e se a raiz está num pré-requisito).\n"
            . "Recomendações: 3 passos concretos e curtos para superar a dificuldade, em lista com '-'. Não dê respostas de exercícios.";
        return $this->_cached_generate('student', $studentId, 'analise_erro_' . $conceptId . '_' . $audience, $system, $ctx, $force);
    }

    /** Exercício novo (não guardado em cache — cada pedido gera outro). */
    public function exercise(int $studentId, ?int $conceptId = null): array {
        $state = $this->CI->graphKt->student_state($studentId);
        $byId = array_column($state['conceitos'], null, 'concept_id');
        if (!$conceptId) {
            $conceptId = $state['proxima_atividade']['concept_id'] ?? ($state['proximos_passos'][0]['concept_id'] ?? null);
        }
        $c = $conceptId ? ($byId[$conceptId] ?? null) : null;
        if (!$c) {
            throw new Api_exception('NOT_FOUND', 'Conceito não encontrado para gerar exercício.', 404);
        }
        $val = $c['dominio'] ?? $c['efetivo'];
        $nivel = $val < 0.5 ? 1 : ($val < 0.8 ? 2 : 3);
        $nivelTxt = ['', 'fácil', 'médio', 'desafiador'][$nivel];

        // 1) O SISTEMA gera a conta e a resposta (aritmética exata de frações).
        $prob = $this->_build_problem($conceptId, $c['label'], $nivel);

        // 2) O Llama só veste a conta com um contexto do cotidiano e pistas socráticas.
        $parts = ['enunciado' => $prob['enunciado'], 'pistas' => $prob['pistas']];
        $model = null;
        try {
            // O modelo NÃO reescreve a conta (já trocou "2/5 = ?/30" por "2/5 = 30/x" num teste):
            // escreve só uma frase de contexto, que vai ANTES da conta exata, e as pistas.
            $system = "Você é um tutor socrático de frações para o ensino fundamental. Responda em {$this->lang}.\n"
                    . "Recebe uma conta JÁ PRONTA, que será mostrada ao aluno exatamente como está. "
                    . "Escreva uma frase curta de situação do cotidiano que introduza essa conta, SEM nenhum número, e duas perguntas-guia. "
                    . "Nas perguntas, use só as frações que aparecem na conta, escritas como 3/4 (nunca LaTeX nem decimais). NÃO dê a resposta. "
                    . "Responda EXATAMENTE neste formato:\nCONTEXTO: <frase sem números>\nPISTA 1: <pergunta que ajuda a começar>\nPISTA 2: <pergunta que leva mais perto, sem revelar o resultado>";
            $text = $this->_chat($system, ['conceito' => $c['label'], 'conta' => $prob['enunciado'], 'nivel' => $nivelTxt], 220, 0.6);
            $llm = $this->_parse_sections($text);

            $baseFracs = $this->_fractions($prob['enunciado']);
            $ans = $prob['resposta'];
            $safe = function (string $t) use ($baseFracs, $ans, $prob) {
                if (array_diff($this->_fractions($t), $baseFracs)) return false;            // fração que não está no problema
                if (!ctype_digit($ans) && strpos($t, $ans) !== false) return false;          // vazou a resposta
                if (ctype_digit($ans) && !in_array($ans, $this->_numbers($prob['enunciado']), true)
                    && in_array($ans, $this->_numbers($t), true)) return false;              // número que só a resposta tem
                return true;
            };
            $used = false;
            if ($llm['enunciado'] !== '' && !preg_match('/\d/', $llm['enunciado'])) {
                $parts['enunciado'] = rtrim($llm['enunciado']) . ' ' . $prob['enunciado'];
                $used = true;
            }
            foreach (array_slice($llm['pistas'], 0, 2) as $i => $pista) {
                if (trim($pista) !== '' && $safe($pista)) { $parts['pistas'][$i] = $pista; $used = true; }
            }
            if ($used) $model = $this->CI->gktOllama->model_name();
        } catch (\Throwable $e) {
            log_message('info', 'Graph KT exercício sem Llama: ' . $e->getMessage());
        }

        return ['conceito' => $c['label'], 'concept_id' => $conceptId, 'nivel' => $nivelTxt,
                'enunciado' => $parts['enunciado'], 'pistas' => $parts['pistas'],
                'resposta' => $prob['resposta'] . ($prob['explicacao'] ? ' — ' . $prob['explicacao'] : ''),
                'model' => $model ?: 'gerador do sistema',
                'aviso' => 'Números e resposta calculados pelo sistema' . ($model ? '; contexto e pistas escritos pelo Llama.' : '.')];
    }

    private function _numbers(string $t): array { preg_match_all('/\d+/', $t, $m); return array_unique($m[0]); }
    private function _fractions(string $t): array { preg_match_all('/\d+\s*\/\s*\d+/', $t, $m); return array_unique(array_map(function ($f) { return preg_replace('/\s+/', '', $f); }, $m[0])); }

    private function _parse_sections(string $text): array {
        $parts = ['enunciado' => '', 'pistas' => []];
        foreach (preg_split('/\r?\n/', $text) as $line) {
            $line = trim(str_replace(['**', '*'], '', $line));
            if (preg_match('/^(CONTEXTO|CONTEXT|CONTESTO|EXERC[IÍ]CIO|EXERCISE|EJERCICIO|ESERCIZIO|PROBLEMA)\s*:\s*(.*)$/iu', $line, $m)) { $parts['enunciado'] = $m[2]; $cur = 'e'; }
            elseif (preg_match('/^(PISTA|HINT|INDICE|INDIZIO)\s*\d*\s*:\s*(.*)$/iu', $line, $m)) { $parts['pistas'][] = $m[2]; $cur = 'p'; }
            elseif ($line !== '' && isset($cur)) {
                if ($cur === 'p') $parts['pistas'][count($parts['pistas']) - 1] .= ' ' . $line; else $parts['enunciado'] .= ' ' . $line;
            }
        }
        return $parts;
    }

    // ─── Gerador determinístico de exercícios (a matemática é do sistema) ────

    private function _gcd(int $a, int $b): int { return $b === 0 ? abs($a) : $this->_gcd($b, $a % $b); }
    private function _lcm(int $a, int $b): int { return intdiv($a * $b, $this->_gcd($a, $b)); }
    private function _frac(int $n, int $d): string {
        $g = $this->_gcd($n, $d) ?: 1; $n = intdiv($n, $g); $d = intdiv($d, $g);
        return $d === 1 ? (string) $n : "{$n}/{$d}";
    }
    private function _pick(array $a) { return $a[array_rand($a)]; }

    /** Denominadores por nível: 1 = iguais; 2 = um múltiplo do outro; 3 = diferentes. */
    private function _two_fracs(int $nivel, bool $sub = false): array {
        $b = $this->_pick([2, 3, 4, 5, 6, 8]);
        $d = $nivel === 1 ? $b : ($nivel === 2 ? $b * $this->_pick([2, 3]) : $this->_pick(array_values(array_diff([3, 4, 5, 6, 7], [$b]))));
        $a = random_int(1, $b - 1); $c = random_int(1, max(1, $d - 1));
        if ($sub && $a * $d < $c * $b) { [$a, $b, $c, $d] = [$c, $d, $a, $b]; }
        if ($sub && $a * $d === $c * $b) { if ($c > 1) { $c--; } elseif ($a < $b - 1) { $a++; } } // evita resultado 0
        return [$a, $b, $c, $d];
    }

    /** @return array{enunciado:string, resposta:string, explicacao:string, pistas:string[]} */
    private function _build_problem(int $id, string $label, int $nivel): array {
        $l = mb_strtolower($label);
        if (strpos($l, 'adição') !== false || strpos($l, 'subtração') !== false) {
            $sub = strpos($l, 'subtração') !== false;
            [$a, $b, $c, $d] = $this->_two_fracs($nivel, $sub);
            $m = $this->_lcm($b, $d);
            $num = $sub ? $a * intdiv($m, $b) - $c * intdiv($m, $d) : $a * intdiv($m, $b) + $c * intdiv($m, $d);
            $op = $sub ? '−' : '+';
            return ['enunciado' => "Calcule {$a}/{$b} {$op} {$c}/{$d}.", 'resposta' => $this->_frac($num, $m),
                    'explicacao' => $b === $d ? "mesmo denominador: opera-se só os numeradores" : "denominador comum {$m}: " . ($a * intdiv($m, $b)) . "/{$m} {$op} " . ($c * intdiv($m, $d)) . "/{$m} = {$num}/{$m}",
                    'pistas' => [$b === $d ? 'Os pedaços têm o mesmo tamanho?' : 'Os pedaços têm o mesmo tamanho? Como deixá-los iguais?', 'Depois de ter o mesmo denominador, o que acontece com os numeradores?']];
        }
        if (strpos($l, 'equivalência') !== false) {
            $b = $this->_pick([2, 3, 4, 5]); $a = random_int(1, $b - 1); $k = $nivel === 1 ? 2 : ($nivel === 2 ? 3 : $this->_pick([4, 5, 6]));
            return ['enunciado' => "Complete para que as frações sejam equivalentes: {$a}/{$b} = ?/" . ($b * $k) . ".", 'resposta' => (string) ($a * $k),
                    'explicacao' => "o denominador foi multiplicado por {$k}, então o numerador também: {$a} × {$k}",
                    'pistas' => ['Por quanto o denominador foi multiplicado?', 'Se dividimos cada pedaço em mais partes, quantas partes temos agora?']];
        }
        if (strpos($l, 'comparação') !== false) {
            [$a, $b, $c, $d] = $this->_two_fracs(max(2, $nivel));
            if ($a * $d === $c * $b) $c = $c < $d - 1 ? $c + 1 : $c - 1; // d ≥ 3 aqui, então c continua ≥ 1
            $big = $a * $d > $c * $b ? "{$a}/{$b}" : "{$c}/{$d}";
            return ['enunciado' => "Qual é maior: {$a}/{$b} ou {$c}/{$d}?", 'resposta' => $big,
                    'explicacao' => "com denominador comum " . $this->_lcm($b, $d) . ": " . ($a * intdiv($this->_lcm($b, $d), $b)) . " contra " . ($c * intdiv($this->_lcm($b, $d), $d)),
                    'pistas' => ['Dá para comparar pedaços de tamanhos diferentes diretamente?', 'Escreva as duas frações com o mesmo denominador.']];
        }
        if (strpos($l, 'mmc') !== false || strpos($l, 'denominador comum') !== false) {
            $b = $this->_pick([2, 3, 4, 6]); $d = $this->_pick(array_values(array_diff([3, 4, 5, 6, 8], [$b])));
            return ['enunciado' => "Qual é o menor denominador comum de 1/{$b} e 1/{$d}?", 'resposta' => (string) $this->_lcm($b, $d),
                    'explicacao' => "o menor múltiplo comum de {$b} e {$d}", 'pistas' => ["Liste os múltiplos de {$b}.", "Qual é o primeiro que também é múltiplo de {$d}?"]];
        }
        if (strpos($l, 'mistas') !== false) {
            $d = $this->_pick([2, 3, 4, 5]); $w = random_int(1, 3); $r = random_int(1, $d - 1); $n = $w * $d + $r;
            return ['enunciado' => "Escreva {$n}/{$d} como número misto.", 'resposta' => "{$w} e {$r}/{$d}",
                    'explicacao' => "{$n} ÷ {$d} = {$w}, resto {$r}", 'pistas' => ["Quantos inteiros cabem em {$n}/{$d}?", 'O que sobra depois de tirar os inteiros?']];
        }
        if (strpos($l, 'multiplicação') !== false || strpos($l, 'divisão') !== false) {
            $div = strpos($l, 'divisão') !== false;
            $a = random_int(1, 4); $b = $this->_pick([2, 3, 4, 5]); $c = random_int(1, 4); $d = $this->_pick([2, 3, 4, 5]);
            $res = $div ? $this->_frac($a * $d, $b * $c) : $this->_frac($a * $c, $b * $d);
            return ['enunciado' => "Calcule {$a}/{$b} " . ($div ? '÷' : '×') . " {$c}/{$d}.", 'resposta' => $res,
                    'explicacao' => $div ? "multiplica-se pelo inverso: {$a}/{$b} × {$d}/{$c}" : 'numerador × numerador e denominador × denominador',
                    'pistas' => $div ? ['Dividir por uma fração é o mesmo que multiplicar por quê?', 'Qual é o inverso da segunda fração?'] : ['O que significa tomar uma fração DE outra fração?', 'O que acontece com os numeradores? E com os denominadores?']];
        }
        if (strpos($l, 'porcentagem') !== false) {
            $d = $this->_pick([2, 4, 5, 10, 20, 25]); $n = random_int(1, $d - 1);
            return ['enunciado' => "Quanto é {$n}/{$d} em porcentagem?", 'resposta' => (100 * $n / $d) . '%',
                    'explicacao' => "escrevendo com denominador 100: " . ($n * 100 / $d) . "/100", 'pistas' => ["Por quanto multiplicar {$d} para chegar a 100?", 'Faça o mesmo com o numerador.']];
        }
        if (strpos($l, 'plano') !== false) {
            $d = $this->_pick([2, 3, 4, 5]); $n = random_int($d + 1, 3 * $d - 1); if ($n % $d === 0) $n++;
            $lo = intdiv($n, $d);
            return ['enunciado' => "Na reta numérica, entre quais números inteiros fica {$n}/{$d}?", 'resposta' => "entre {$lo} e " . ($lo + 1),
                    'explicacao' => "{$n}/{$d} = {$lo} e " . ($n % $d) . "/{$d}", 'pistas' => ["Quantos {$d}/{$d} (inteiros) cabem em {$n}/{$d}?", 'Sobra alguma parte?']];
        }
        // Conceito de fração, numerador, denominador, unitárias, próprias
        $d = $this->_pick([3, 4, 5, 6, 8]); $n = strpos($l, 'unitária') !== false ? 1 : random_int(1, $d - 1);
        if (strpos($l, 'numerador') !== false) {
            return ['enunciado' => "Uma pizza foi cortada em {$d} pedaços iguais e você comeu {$n}. Qual é o numerador da fração que você comeu?", 'resposta' => (string) $n,
                    'explicacao' => "a fração é {$n}/{$d}; o numerador conta as partes tomadas", 'pistas' => ['Em quantas partes a pizza foi dividida?', 'Quantas dessas partes você comeu?']];
        }
        if (strpos($l, 'denominador') !== false) {
            return ['enunciado' => "Uma barra de chocolate foi dividida em {$d} partes iguais e você comeu {$n}. Qual é o denominador da fração que você comeu?", 'resposta' => (string) $d,
                    'explicacao' => "a fração é {$n}/{$d}; o denominador diz em quantas partes o inteiro foi dividido", 'pistas' => ['Em quantas partes iguais o chocolate foi dividido?', 'Esse número fica em cima ou embaixo da fração?']];
        }
        return ['enunciado' => "Um bolo foi dividido em {$d} partes iguais e você comeu {$n}. Que fração do bolo você comeu?", 'resposta' => "{$n}/{$d}",
                'explicacao' => "{$n} partes de um total de {$d}", 'pistas' => ['Em quantas partes iguais o bolo foi dividido?', 'Quantas você comeu? Onde cada número fica na fração?']];
    }

    /** \frac{a}{b} → a/b, remove $…$ e comandos LaTeX simples (o painel mostra texto puro). */
    private function _plain_math(string $t): string {
        $t = preg_replace('/\\\\d?frac\s*\{([^{}]*)\}\s*\{([^{}]*)\}/', '$1/$2', $t);
        $t = str_replace(['\\times', '\\cdot', '\\div', '\\(', '\\)', '\\[', '\\]'], ['×', '·', '÷', '', '', '', ''], $t);
        return str_replace('$', '', $t);
    }

    public function for_class(?int $classId, array $studentIds, bool $force = false): array {
        $state = $this->CI->graphKt->class_state($studentIds);
        $ctx = [
            'alunos' => $state['total_alunos'],
            'modelo_do_grafo_validado' => $state['validacao']['validado'],
            'gargalos' => array_map(function ($g) {
                return ['conceito' => $g['label'], 'media_%' => (int) round($g['media'] * 100), 'abaixo' => $g['abaixo'] . ' de ' . $g['alunos_com_dados'],
                        'conceitos_que_dependem' => $g['dependentes']];
            }, array_slice($state['gargalos'], 0, 5)),
            'alertas' => array_map(function ($a) { return ['gravidade' => $a['gravidade'], 'tipo' => $a['tipo'], 'conceito' => $a['label']]; }, array_slice($state['alertas'], 0, 12)),
            'alunos_com_alerta_alto' => count(array_filter($state['alunos'], function ($a) { return $a['gravidade'] === 'alta'; })),
        ];
        $system = "Você é um assistente pedagógico que apoia um professor a planejar a turma de frações. " . $this->_rules() . "\n"
                . "Em até 6 tópicos curtos: gargalos e por quê, ordem de revisão, como agrupar os alunos com alerta, e uma sugestão de reorganização do conteúdo ou dos materiais.";
        return $this->_cached_generate($classId ? 'class' : 'system', $classId, 'turma', $system, $ctx, $force);
    }

    private function _student_context(array $s): array {
        $pct = function ($v) { return $v === null ? null : (int) round($v * 100); };
        $pick = function ($status) use ($s, $pct) {
            $out = [];
            foreach ($s['conceitos'] as $c) {
                if ($c['status'] !== $status) continue;
                $out[] = $c['dominio'] !== null ? $c['label'] . ' (dominio_medido ' . $pct($c['dominio']) . '%)'
                       : ($c['estimativa'] !== null ? $c['label'] . ' (indicio_grafo ' . $pct($c['estimativa']) . '%)' : $c['label']);
            }
            return $out;
        };
        return [
            'nivel' => $s['resumo']['nivel'],
            'dominio_medio_%' => $pct($s['resumo']['dominio_medio']),
            'conceitos_dominados' => $pick('dominado'),
            'em_progresso' => $pick('em_progresso'),
            'provavel_mas_nao_medido' => $pick('a_verificar'),
            'bloqueados_por_pre_requisito' => $pick('bloqueado'),
            'raiz_dos_erros' => array_map(function ($d) {
                return ['erro_em' => $d['label'], 'erros_30_dias' => $d['erros_30d'] ?? null, 'conclusao' => $d['veredito'],
                        'raiz' => $d['raiz']['label'] ?? 'no próprio conceito', 'caminho' => implode(' → ', $d['caminho'])];
            }, $s['diagnosticos']),
            'proximos_passos' => array_map(function ($n) use ($pct) {
                return ['conceito' => $n['label'], 'chance_acerto_%' => $pct($n['p_acerto']), 'atividade' => $n['atividade']['texto']];
            }, array_slice($s['proximos_passos'], 0, 3)),
        ];
    }

    private function _chat(string $system, array $ctx, int $maxTokens, float $temperature): string {
        $user = "Dados (JSON):\n" . json_encode($ctx, JSON_UNESCAPED_UNICODE) . "\n\nResponda agora.";
        $text = $this->CI->gktOllama->chat($system, [['role' => 'user', 'content' => $user]], ['num_predict' => $maxTokens, 'temperature' => $temperature]);
        return $this->_plain_math(trim(preg_replace('/<think>.*?<\/think>/s', '', $text))); // modelos com "thinking"
    }

    private function _cached_generate(string $scopeType, ?int $scopeId, string $purpose, string $system, array $ctx, bool $force): array {
        $hash = sha1($purpose . '|' . $this->lang . '|' . json_encode($ctx, JSON_UNESCAPED_UNICODE));
        $db = $this->CI->db;
        if (!$force) {
            $db->where('scope_type', $scopeType)->where('kind', 'graph_kt')
               ->where('generated_at >=', date('Y-m-d H:i:s', time() - self::CACHE_HOURS * 3600));
            $scopeId === null ? $db->where('scope_id IS NULL', null, false) : $db->where('scope_id', $scopeId);
            foreach ($db->order_by('generated_at', 'DESC')->limit(20)->get('llm_diagnostics')->result_array() as $c) {
                if ((json_decode((string) $c['raw_context'], true)['hash'] ?? null) === $hash) {
                    return ['texto' => $c['recommendations'], 'model' => $c['model_used'], 'cached' => true, 'generated_at' => $c['generated_at']];
                }
            }
        }
        $text = $this->_chat($system, $ctx, 380, 0.3);
        $db->insert('llm_diagnostics', [
            'scope_type' => $scopeType, 'scope_id' => $scopeId, 'kind' => 'graph_kt', 'diagnosis' => null,
            'recommendations' => $text, 'model_used' => $this->CI->gktOllama->model_name(),
            'raw_context' => json_encode(['hash' => $hash, 'purpose' => $purpose, 'context' => $ctx], JSON_UNESCAPED_UNICODE),
        ]);
        return ['texto' => $text, 'model' => $this->CI->gktOllama->model_name(), 'cached' => false, 'generated_at' => date('Y-m-d H:i:s')];
    }
}
