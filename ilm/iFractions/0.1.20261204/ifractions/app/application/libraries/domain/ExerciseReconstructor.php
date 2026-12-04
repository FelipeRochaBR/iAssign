<?php
/**
 * Exercise Reconstructor
 * LInE - Free Education, Private Data
 *
 * Reconstrói uma descrição legível do exercício específico a partir de uma
 * linha de `game_results` (campo `details`, texto livre e diferente por jogo).
 * As regras de cada jogo são extraídas diretamente da mecânica real em js/games —
 * a fonte de verdade é sempre o código do jogo, nunca uma suposição. Os sete jogos
 * carregados em index.html são suportados; scaleOne permanece desativado.
 *
 * Além do texto (er_describe), este arquivo também expõe os mesmos valores em forma
 * estruturada (er_parse) — usado pelo chatbot socrático para desenhar a representação
 * visual em barras de fração (js/fraction-bars.js). As duas formas (texto e estrutura)
 * compartilham a mesma extração via regex, para nunca divergir.
 */

function er_describe(array $gameResultRow): string {
    $gameName   = $gameResultRow['game_name'] ?? '';
    $operator   = $gameResultRow['operator'] ?? '';
    $gameMode   = $gameResultRow['game_mode'] ?? '';
    $difficulty = $gameResultRow['game_difficulty'] ?? '';
    $details    = $gameResultRow['details'] ?? '';

    switch ($gameName) {
        case 'circleOne':
            return er_describe_circle_or_square(
                $details, $operator, $gameMode, $difficulty, 'valCircles', 'Círculos/Pipa',
                er_circle_one_rule($gameMode, $operator)
            );
        case 'squareOne':
            return er_describe_circle_or_square(
                $details, $operator, $gameMode, $difficulty, 'valBlocks', 'Blocos/Trator',
                er_square_one_rule($gameMode, $operator)
            );
        case 'squareTwo':
            return er_describe_square_two($details, $gameMode, $difficulty);
        case 'squareThree':
            return er_describe_square_three($details, $gameMode, $difficulty);
        case 'squareFour':
            return er_describe_square_four($details, $gameMode, $difficulty);
        case 'planeOne':
            return er_describe_plane_one($details, $gameMode, $operator, $difficulty);
        case 'mixedOne':
            return er_describe_mixed_one($details, $gameMode, $difficulty);
        case 'scaleOne':
            return "Exercício de Balança/Equivalência (nível {$difficulty}) — este jogo (scaleOne) está atualmente " .
                   "desativado no sistema (todo o seu código está comentado e ele não é carregado em index.html), " .
                   "portanto não gera dados reais de jogo para analisar. Se o aluno perguntar sobre ele, explique de forma " .
                   "genérica com base na mecânica pretendida do jogo (conforme o código-fonte comentado em " .
                   "js/games/scaleOne.js): uma balança com dois pratos (esquerdo e direito); o aluno arrasta pedaços de " .
                   "gelo (ícicles), cada um com uma fração escrita, até os pratos, tentando equilibrar a balança — ou " .
                   "seja, fazer o valor total das frações do prato esquerdo ficar igual ao do prato direito. Deixe claro " .
                   "que não há um exercício específico registrado para revisar, já que o jogo está desativado.";
        default:
            return "Exercício de {$gameName} (nível {$difficulty}) — jogo não suportado pela reconstrução de exercícios.";
    }
}

/**
 * O que o aluno VÊ na imagem do exercício, em palavras — o Llama local (llama3.2:3b)
 * só lê texto, então a figura do jogo chega a ele descrita a partir dos mesmos
 * valores gravados em `details` (er_parse). Devolve null quando os valores não
 * puderem ser lidos: nunca inventa a figura.
 */
function er_describe_image(array $gameResultRow): ?string {
    $p = er_parse($gameResultRow);
    if ($p === null) return null;

    if ($p['type'] === 'bars_equivalence') {
        $a = $p['bar_a']; $b = $p['bar_b'];
        return "Na tela há dois retângulos, um em cima do outro. O de cima está dividido em {$a['den']} partes iguais " .
               "e o aluno pintou {$a['num']} delas ({$a['num']}/{$a['den']}). O de baixo está dividido em {$b['den']} partes iguais " .
               "e o aluno pintou {$b['num']} delas ({$b['num']}/{$b['den']}). As frações estão certas quando as partes pintadas " .
               "dos dois retângulos cobrem o MESMO comprimento.";
    }

    if ($p['type'] === 'fraction_product') {
        return "Na tela há um quadrado dividido em colunas e linhas. A primeira fração indica as colunas, a segunda " .
               "indica as linhas, e o produto é a região em que as duas faixas se cruzam: " .
               "{$p['factor_a']['num']}/{$p['factor_a']['den']} × {$p['factor_b']['num']}/{$p['factor_b']['den']}.";
    }

    if ($p['type'] === 'fraction_division') {
        if ($p['game_mode'] === 'a') {
            return "Na tela há uma fita representando {$p['dividend']['num']}/{$p['dividend']['den']} e peças de " .
                   "{$p['divisor']['num']}/{$p['divisor']['den']}; o aluno conta quantas peças cabem na fita.";
        }
        return "Na tela há uma fita representando {$p['dividend']['num']}/{$p['dividend']['den']}, repartida " .
               "igualmente entre {$p['groups']} pessoas.";
    }

    if ($p['type'] === 'coordinate_plane') {
        return "Na tela há um plano cartesiano com uma grade em partes de 1/{$p['denominator']}. " .
               "O ponto-alvo é ({$p['target']['x_text']}, {$p['target']['y_text']}) e a resposta registrada foi " .
               "({$p['answer']['x_text']}, {$p['answer']['y_text']}).";
    }

    if ($p['type'] === 'mixed_conversion') {
        return "Na tela há a conversão de {$p['improper']['num']}/{$p['improper']['den']} " .
               ($p['game_mode'] === 'a' ? 'para número misto.' : 'a partir de um número misto.');
    }

    $pieces = [];
    foreach (array_count_values($p['denominators']) as $den => $n) {
        $pieces[] = $n . ' peça(s) de 1/' . $den;
    }
    $list = implode(', ', $pieces);
    $op = ['plus' => 'somadas', 'minus' => 'subtraídas', 'mixed' => 'somadas ou subtraídas'][$p['operator']] ?? 'combinadas';
    if ($p['game_name'] === 'circleOne') {
        return "Na tela há uma criança numa estrada numerada de 0 a 5 e uma pilha de arcos de círculo: {$list}. " .
               "Cada arco é um círculo cortado em fatias iguais (o denominador é o número de fatias). " .
               "As frações dos arcos são {$op} para saber até onde a criança anda para alcançar a pipa.";
    }
    $opM = ['plus' => 'somados', 'minus' => 'subtraídos', 'mixed' => 'somados ou subtraídos'][$p['operator']] ?? 'combinados';
    return "Na tela há um trator numa fazenda com uma pilha de blocos: {$list}. Cada bloco ocupa essa fração do " .
           "tamanho de uma unidade, e os blocos são {$opM} para preencher exatamente um buraco no chão.";
}

/**
 * Versão estruturada de er_describe(), para renderização visual (barras de fração).
 * Retorna null quando o jogo não é suportado ou os valores não puderem ser lidos de
 * `details` — quem chama deve tratar null como "sem visual disponível", nunca inventar
 * valores. Formato de saída:
 *   circleOne/squareOne: ['type'=>'bars_sum', 'game_name', 'game_mode', 'operator', 'denominators'=>[...]]
 *     (cada denominador representa uma fração unitária 1/d, mesma leitura usada em er_describe).
 *   squareTwo: ['type'=>'bars_equivalence', 'game_name'=>'squareTwo', 'game_mode', 'bar_a'=>['num','den'], 'bar_b'=>['num','den']]
 */
function er_parse(array $gameResultRow): ?array {
    $gameName = $gameResultRow['game_name'] ?? '';
    $operator = $gameResultRow['operator'] ?? '';
    $gameMode = $gameResultRow['game_mode'] ?? '';
    $details  = $gameResultRow['details'] ?? '';

    switch ($gameName) {
        case 'circleOne':
            return er_parse_circle_or_square($details, $operator, $gameMode, 'valCircles', 'circleOne');
        case 'squareOne':
            return er_parse_circle_or_square($details, $operator, $gameMode, 'valBlocks', 'squareOne');
        case 'squareTwo':
            return er_parse_square_two($details, $gameMode);
        case 'squareThree':
            return er_parse_square_three($details, $gameMode);
        case 'squareFour':
            return er_parse_square_four($details, $gameMode);
        case 'planeOne':
            return er_parse_plane_one($details, $gameMode, $operator);
        case 'mixedOne':
            return er_parse_mixed_one($details, $gameMode);
        default:
            return null;
    }
}

function er_parse_square_three(string $details, string $gameMode): ?array {
    if (!preg_match('/frac:(\d+)\/(\d+)x(\d+)\/(\d+)\s+sel:(\d+)/', $details, $m)) {
        return null;
    }
    return [
        'type' => 'fraction_product',
        'game_name' => 'squareThree',
        'game_mode' => $gameMode,
        'factor_a' => ['num' => (int) $m[1], 'den' => (int) $m[2]],
        'factor_b' => ['num' => (int) $m[3], 'den' => (int) $m[4]],
        'result' => ['num' => (int) $m[1] * (int) $m[3], 'den' => (int) $m[2] * (int) $m[4]],
        'selected' => (int) $m[5],
    ];
}

function er_parse_square_four(string $details, string $gameMode): ?array {
    if ($gameMode === 'a' && preg_match('/frac:(\d+)\/(\d+):(\d+)\/(\d+)\s+k:(\d+)\s+sel:(\d+)/', $details, $m)) {
        return [
            'type' => 'fraction_division',
            'game_name' => 'squareFour',
            'game_mode' => $gameMode,
            'dividend' => ['num' => (int) $m[1], 'den' => (int) $m[2]],
            'divisor' => ['num' => (int) $m[3], 'den' => (int) $m[4]],
            'groups' => (int) $m[5],
            'selected' => (int) $m[6],
        ];
    }
    if ($gameMode === 'b' && preg_match('/frac:(\d+)\/(\d+):(\d+)\s+sel:(\d+)/', $details, $m)) {
        return [
            'type' => 'fraction_division',
            'game_name' => 'squareFour',
            'game_mode' => $gameMode,
            'dividend' => ['num' => (int) $m[1], 'den' => (int) $m[2]],
            'groups' => (int) $m[3],
            'selected' => (int) $m[4],
        ];
    }
    return null;
}

function er_parse_plane_one(string $details, string $gameMode, string $operator): ?array {
    if (!preg_match('/n:(\d+)\s+target:(-?\d+),(-?\d+)\s+ans:(-?\d+),(-?\d+)/', $details, $m) || (int) $m[1] < 1) {
        return null;
    }
    $den = (int) $m[1];
    return [
        'type' => 'coordinate_plane',
        'game_name' => 'planeOne',
        'game_mode' => $gameMode,
        'operator' => $operator,
        'denominator' => $den,
        'target' => [
            'x' => (int) $m[2], 'y' => (int) $m[3],
            'x_text' => er_fraction_text((int) $m[2], $den), 'y_text' => er_fraction_text((int) $m[3], $den),
        ],
        'answer' => [
            'x' => (int) $m[4], 'y' => (int) $m[5],
            'x_text' => er_fraction_text((int) $m[4], $den), 'y_text' => er_fraction_text((int) $m[5], $den),
        ],
    ];
}

function er_parse_mixed_one(string $details, string $gameMode): ?array {
    if (!preg_match('/n:(\d+)\/(\d+)\s+ans:(\d+)(?:\+(\d+))?/', $details, $m) || (int) $m[2] < 1) {
        return null;
    }
    return [
        'type' => 'mixed_conversion',
        'game_name' => 'mixedOne',
        'game_mode' => $gameMode,
        'improper' => ['num' => (int) $m[1], 'den' => (int) $m[2]],
        'answer' => (int) $m[3],
        'remainder' => isset($m[4]) ? (int) $m[4] : null,
    ];
}

function er_fraction_text(int $numerator, int $denominator): string {
    if ($denominator < 1) {
        return (string) $numerator;
    }
    $a = abs($numerator);
    $b = $denominator;
    while ($b !== 0) {
        [$a, $b] = [$b, $a % $b];
    }
    $gcd = max(1, $a);
    $n = intdiv(abs($numerator), $gcd);
    $d = intdiv($denominator, $gcd);
    $sign = $numerator < 0 ? '-' : '';
    $whole = intdiv($n, $d);
    $remainder = $n % $d;
    if ($remainder === 0) {
        return $sign . $whole;
    }
    if ($whole === 0) {
        return $sign . $remainder . '/' . $d;
    }
    return $sign . $whole . ' ' . $remainder . '/' . $d;
}

function er_describe_square_three(string $details, string $gameMode, $difficulty): string {
    $p = er_parse_square_three($details, $gameMode);
    if ($p === null) {
        return "Exercício de multiplicação de frações (Quadrado III, nível {$difficulty}) — não foi possível ler os valores registrados.";
    }
    $a = $p['factor_a']; $b = $p['factor_b'];
    $product = er_fraction_text($a['num'] * $b['num'], $a['den'] * $b['den']);
    $answer = $gameMode === 'a' ? $p['selected'] . ' quadradinhos pintados' : $p['selected'] . ' linha(s) escolhida(s)';
    return "Multiplicação de frações (Quadrado III, modo {$gameMode}): {$a['num']}/{$a['den']} × {$b['num']}/{$b['den']} = {$product} (nível {$difficulty}); resposta registrada: {$answer}.";
}

function er_describe_square_four(string $details, string $gameMode, $difficulty): string {
    $p = er_parse_square_four($details, $gameMode);
    if ($p === null) {
        return "Exercício de divisão de frações (Quadrado IV, nível {$difficulty}) — não foi possível ler os valores registrados.";
    }
    $a = $p['dividend'];
    if ($gameMode === 'a') {
        $b = $p['divisor'];
        return "Divisão de frações (Quadrado IV, modo A): quantas peças de {$b['num']}/{$b['den']} cabem em {$a['num']}/{$a['den']}? A resposta registrada foi {$p['selected']} (nível {$difficulty}).";
    }
    $quotient = er_fraction_text($a['num'], $a['den'] * $p['groups']);
    return "Divisão de frações (Quadrado IV, modo B): repartir {$a['num']}/{$a['den']} igualmente entre {$p['groups']} pessoas; cada parte vale {$quotient}. Resposta registrada: {$p['selected']} (nível {$difficulty}).";
}

function er_describe_plane_one(string $details, string $gameMode, string $operator, $difficulty): string {
    $p = er_parse_plane_one($details, $gameMode, $operator);
    if ($p === null) {
        return "Exercício de frações no plano cartesiano (Plano I, nível {$difficulty}) — não foi possível ler as coordenadas registradas.";
    }
    $task = $gameMode === 'a' ? 'marcar o ponto-alvo' : 'ler as coordenadas do ponto';
    return "Frações no plano cartesiano (Plano I, {$task}; operação {$operator}, modo {$gameMode}): ponto-alvo " .
           "({$p['target']['x_text']}, {$p['target']['y_text']}), resposta ({$p['answer']['x_text']}, {$p['answer']['y_text']}) (nível {$difficulty}).";
}

function er_describe_mixed_one(string $details, string $gameMode, $difficulty): string {
    $p = er_parse_mixed_one($details, $gameMode);
    if ($p === null) {
        return "Exercício de conversão entre fração imprópria e número misto (Misto I, nível {$difficulty}) — não foi possível ler os valores registrados.";
    }
    $fraction = $p['improper'];
    $answer = $p['remainder'] === null
        ? 'numerador ' . $p['answer']
        : 'número misto ' . $p['answer'] . ' + ' . $p['remainder'] . '/' . $fraction['den'];
    $direction = $gameMode === 'a' ? 'converter para número misto' : 'converter de número misto para fração imprópria';
    return "Frações mistas (Misto I, {$direction}): {$fraction['num']}/{$fraction['den']}; resposta registrada: {$answer} (nível {$difficulty}).";
}

function er_parse_circle_or_square(string $details, string $operator, string $gameMode, string $valKey, string $gameName): ?array {
    $denominators = er_extract_denominators($details, $valKey);
    if (empty($denominators)) {
        return null;
    }
    return [
        'type'         => 'bars_sum',
        'game_name'    => $gameName,
        'game_mode'    => $gameMode,
        'operator'     => $operator,
        'denominators' => $denominators,
    ];
}

function er_parse_square_two(string $details, string $gameMode): ?array {
    $values = er_extract_square_two_values($details);
    if ($values === null) {
        return null;
    }
    [$numA, $selA, $numB, $selB] = $values;
    return [
        'type'      => 'bars_equivalence',
        'game_name' => 'squareTwo',
        'game_mode' => $gameMode,
        'bar_a'     => ['num' => $selA, 'den' => $numA],
        'bar_b'     => ['num' => $selB, 'den' => $numB],
    ];
}

/** Extrai a lista de denominadores de `valCircles:`/`valBlocks:` em `details`. [] se não achar. */
function er_extract_denominators(string $details, string $valKey): array {
    if (!preg_match('/' . preg_quote($valKey, '/') . ':\s*([\d,]+)/', $details, $m)) {
        return [];
    }
    return array_values(array_filter(array_map('intval', explode(',', trim($m[1], ',')))));
}

/** Extrai [numA, selA, numB, selB] (ints) de `details` do squareTwo. null se não achar. */
function er_extract_square_two_values(string $details): ?array {
    if (!preg_match('/numA:(\d+),\s*selA:(\d+),\s*numB:(\d+),\s*selB:(\d+)/', $details, $m)) {
        return null;
    }
    return [(int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4]];
}

/**
 * Regra do jogo circleOne (personagem: criança indo buscar uma pipa/kite, cenário de
 * estrada), conforme js/games/circleOne.js: modo 'a' = aluno posiciona a pipa na régua
 * (o empilhado de círculos/arcos já mostra a soma/diferença pré-definida); modo 'b' =
 * aluno seleciona quantos círculos/arcos (cada um representando uma fração, o denominador
 * é o número de fatias do arco) a criança deve andar até alcançar a pipa. Operação 'plus'
 * = anda para a direita; 'minus' = anda para a esquerda; 'mixed' = a direção muda a cada
 * fração (soma vira direita, subtração vira esquerda dentro da mesma sequência).
 */
function er_circle_one_rule(string $gameMode, string $operator): string {
    if ($operator === 'mixed') {
        $direction = 'para a direita quando a fração é somada e para a esquerda quando é subtraída (a direção muda a cada fração da sequência)';
    } else {
        $direction = $operator === 'minus' ? 'para a esquerda' : 'para a direita';
    }
    if ($gameMode === 'a') {
        return "Regra do jogo (criança indo até uma pipa numa estrada numerada de 0 a 5): o aluno posiciona a pipa na régua; a posição correta é a soma/diferença das frações representadas pelos círculos/arcos empilhados acima da criança (cada arco já mostra sua fração, ex.: 1/2, 1/4).";
    }
    return "Regra do jogo (criança indo até uma pipa numa estrada numerada de 0 a 5): o aluno seleciona quantos círculos/arcos empilhados (cada um representando uma fração, ex.: 1/2, 1/4) a criança deve percorrer {$direction} até alcançar a pipa.";
}

/**
 * Regra do jogo squareOne (personagem: trator numa fazenda), conforme js/games/squareOne.js:
 * o trator carrega blocos empilhados (cada um representando uma fração, o denominador é
 * quantas partes do buraco aquele bloco preenche) e precisa preenchê-los num buraco no
 * chão de mesmo tamanho. Modo 'a' = aluno seleciona o tamanho do buraco no chão (a pilha de
 * blocos já vem pronta); modo 'b' = aluno seleciona quantos blocos empilhar no trator para
 * igualar um buraco já pronto. Só existem as operações 'plus' (trator anda para a direita,
 * posições 0 a 8) e 'minus' (anda para a esquerda) — este jogo não tem operação mista.
 */
function er_square_one_rule(string $gameMode, string $operator): string {
    $direction = $operator === 'minus' ? 'para a esquerda' : 'para a direita';
    if ($gameMode === 'a') {
        return "Regra do jogo (trator carregando blocos numa fazenda): o aluno seleciona o tamanho do buraco no chão que a pilha de blocos (frações) já carregada pelo trator deve preencher.";
    }
    return "Regra do jogo (trator carregando blocos numa fazenda): o aluno seleciona quantos blocos empilhar no trator (cada bloco representando uma fração) para preencher, indo {$direction}, um buraco no chão já definido.";
}

function er_describe_circle_or_square(string $details, string $operator, string $gameMode, $difficulty, string $valKey, string $gameLabel, string $rule): string {
    $denominators = er_extract_denominators($details, $valKey);
    if (empty($denominators)) {
        return "Exercício de {$gameLabel} (nível {$difficulty}) — não foi possível ler os valores do exercício. {$rule}";
    }

    $opLabels = [
        'plus'  => 'Soma',
        'minus' => 'Subtração',
        'mixed' => 'Operação mista (soma e subtração)',
    ];
    $opLabel = $opLabels[$operator] ?? ($operator !== '' ? $operator : 'Operação');

    if ($operator === 'mixed') {
        $fractionsStr = implode(' ± ', array_map(fn($d) => "1/{$d}", $denominators));
        return "{$opLabel} de frações ({$gameLabel}, modo {$gameMode}): {$fractionsStr} (nível {$difficulty}). " .
               "Atenção: os sinais exatos de cada fração (se foi somada ou subtraída) não puderam ser recuperados dos dados salvos — " .
               "explique de forma geral como somar/subtrair frações com esses denominadores, sem presumir os sinais exatos de cada uma. {$rule}";
    }

    $joiner = ($operator === 'minus') ? ' - ' : ' + ';
    $fractionsStr = implode($joiner, array_map(fn($d) => "1/{$d}", $denominators));
    return "{$opLabel} de frações ({$gameLabel}, modo {$gameMode}): {$fractionsStr} (nível {$difficulty}). {$rule}";
}

/**
 * Regra do jogo squareTwo (equivalência de frações), conforme js/games/squareTwo.js: dois
 * retângulos (um em cima, um embaixo), cada um subdividido em partes iguais — o número de
 * partes é o denominador, e o aluno seleciona quantas partes de cada retângulo ficam
 * "preenchidas" (o numerador). O objetivo é preencher os dois retângulos até que
 * representem frações equivalentes (mesmo valor, denominadores diferentes). Modo 'a' = o
 * retângulo de cima tem mais subdivisões (denominador maior); modo 'b' = o de baixo tem
 * mais subdivisões. Única operação é 'equals' — este jogo não é de soma/subtração.
 */
function er_describe_square_two(string $details, string $gameMode, $difficulty): string {
    $rule = "Regra do jogo: dois retângulos subdivididos (um em cima, um embaixo), cada um com um número de partes " .
            "iguais diferente (o denominador); o aluno seleciona quantas partes preencher em cada um " .
            ($gameMode === 'a' ? "(o retângulo de cima tem mais subdivisões, ou seja, denominador maior)" : "(o retângulo de baixo tem mais subdivisões, ou seja, denominador maior)") .
            " até que as duas frações preenchidas representem o mesmo valor (sejam equivalentes).";
    $values = er_extract_square_two_values($details);
    if ($values === null) {
        return "Exercício de Equivalência de Frações (Blocos, nível {$difficulty}) — não foi possível ler os valores do exercício. {$rule}";
    }
    [$numA, $selA, $numB, $selB] = $values;
    return "Equivalência de frações (Blocos, modo {$gameMode}): o aluno comparou {$selA}/{$numA} com {$selB}/{$numB} (nível {$difficulty}). {$rule}";
}
