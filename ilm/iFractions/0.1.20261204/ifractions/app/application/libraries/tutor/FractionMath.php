<?php
/**
 * IfrTutor_FractionMath — matemática DETERMINÍSTICA do Tutor IA (Tutor.md, itens 8 e 14).
 *
 * O modelo de linguagem nunca calcula o exemplo central: este arquivo gera os problemas (fração exata, resposta
 * esperada, denominadores válidos, limites por nível), resolve passo a passo e verifica a resposta do aluno.
 * Classe PURA (sem CodeIgniter nem banco): roda e é testada em linha de comando (tests/tutor/run.php).
 *
 * Tipos de problema: equivalencia, comparacao, mmc, soma, subtracao, multiplicacao, divisao, mista,
 * porcentagem, unitaria, propria, partes (numerador/denominador), conceito (fração de um inteiro), plano.
 */
class IfrTutor_FractionMath {

    // ── Aritmética básica ───────────────────────────────────────────────────

    public static function gcd(int $a, int $b): int {
        $a = abs($a); $b = abs($b);
        while ($b) { [$a, $b] = [$b, $a % $b]; }
        return $a ?: 1;
    }

    public static function lcm(int $a, int $b): int { return (int) (abs($a * $b) / self::gcd($a, $b)); }

    /** @return int[] [n, d] simplificada, com denominador positivo */
    public static function simplify(int $n, int $d): array {
        if ($d < 0) { $n = -$n; $d = -$d; }
        $g = self::gcd($n, $d);
        return [intdiv($n, $g), intdiv($d, $g)];
    }

    public static function equal(array $a, array $b): bool {
        return $a[1] !== 0 && $b[1] !== 0 && $a[0] * $b[1] === $b[0] * $a[1];
    }

    public static function fmt(array $f): string { return $f[0] . '/' . $f[1]; }

    // ── Leitura do que o aluno escreveu ─────────────────────────────────────

    /**
     * Frações e números inteiros/decimais/porcentagens escritos num texto livre.
     * "1 1/2" vira número misto (3/2); "0,5" e "50%" viram frações.
     * @return array<int, array{0:int,1:int,2:string}> [n, d, tipo] tipo = frac|mixed|int|dec|pct
     */
    public static function parse_numbers(string $text): array {
        $t = mb_strtolower($text);
        $t = str_replace(['÷', '⁄', '∕'], ['/', '/', '/'], $t);
        $t = preg_replace('/(\d)\s*[,](\d)/', '$1.$2', $t);
        $out = [];
        $pos = 0;
        $re = '/(\d+)\s+(\d+)\s*\/\s*(\d+)|(\d+)\s*\/\s*(\d+)|(\d+(?:\.\d+)?)\s*%|(\d+\.\d+)|(\d+)/u';
        while (preg_match($re, $t, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $pos = $m[0][1] + strlen($m[0][0]);
            if (isset($m[3]) && $m[3][0] !== '') {                    // misto: a b/c
                $whole = (int) $m[1][0]; $n = (int) $m[2][0]; $d = (int) $m[3][0];
                if ($d > 0) $out[] = [$whole * $d + $n, $d, 'mixed'];
            } elseif (isset($m[5]) && $m[5][0] !== '') {              // fração: a/b
                $n = (int) $m[4][0]; $d = (int) $m[5][0];
                if ($d > 0) $out[] = [$n, $d, 'frac'];
            } elseif (isset($m[6]) && $m[6][0] !== '') {              // porcentagem
                [$n, $d] = self::decimal_to_fraction((float) $m[6][0] / 100);
                $out[] = [$n, $d, 'pct'];
            } elseif (isset($m[7]) && $m[7][0] !== '') {              // decimal
                [$n, $d] = self::decimal_to_fraction((float) $m[7][0]);
                $out[] = [$n, $d, 'dec'];
            } elseif (isset($m[8]) && $m[8][0] !== '') {              // inteiro
                $out[] = [(int) $m[8][0], 1, 'int'];
            }
        }
        return $out;
    }

    public static function decimal_to_fraction(float $x): array {
        $d = 1;
        for ($i = 0; $i < 6 && abs($x * $d - round($x * $d)) > 1e-9; $i++) $d *= 10;
        return self::simplify((int) round($x * $d), $d);
    }

    // ── Geração de problemas ────────────────────────────────────────────────

    /**
     * Problema determinístico para um tipo e nível (1 fácil … 3 difícil).
     * @param int[] $exclude números que NÃO devem aparecer (os do exercício que o aluno errou)
     * @return array{kind:string,level:int,a:array,b:?array,expected:mixed,steps:string[],args:array}
     */
    public static function generate(string $kind, int $level = 1, ?int $seed = null, array $exclude = []): array {
        if ($seed !== null) mt_srand($seed);
        $level = max(1, min(3, $level));
        for ($try = 0; $try < 40; $try++) {
            $p = self::_make($kind, $level);
            $nums = array_merge($p['a'] ?? [], $p['b'] ?? []);
            if (!$exclude || !array_intersect($nums, $exclude) || $try >= 39) return $p;
        }
        return self::_make($kind, $level);
    }

    private static function _den(int $level): int { return [[2, 3, 4, 5], [2, 3, 4, 5, 6, 8], [3, 4, 5, 6, 8, 10, 12]][$level - 1][mt_rand(0, [3, 5, 6][$level - 1])]; }

    private static function _make(string $kind, int $level): array {
        switch ($kind) {
            case 'equivalencia': {
                $d = self::_den($level); $n = mt_rand(1, $d - 1); $k = mt_rand(2, 3 + $level);
                [$n, $d] = self::simplify($n, $d); if ($d === 1) { $n = 1; $d = 2; }
                return ['kind' => $kind, 'level' => $level, 'a' => [$n, $d], 'b' => [$k], 'expected' => [$n * $k, $d * $k],
                        'steps' => ["multiplicar numerador e denominador pelo mesmo número ($k)", ($n * $k) . '/' . ($d * $k)], 'args' => [$n, $d, $k, $d * $k]];
            }
            case 'comparacao': {
                do { $a = [mt_rand(1, 5), self::_den($level)]; $b = [mt_rand(1, 5), self::_den($level)]; }
                while ($a[0] >= $a[1] || $b[0] >= $b[1] || self::equal($a, $b));
                $big = ($a[0] * $b[1] > $b[0] * $a[1]) ? $a : $b;
                $l = self::lcm($a[1], $b[1]);
                return ['kind' => $kind, 'level' => $level, 'a' => $a, 'b' => $b, 'expected' => $big,
                        'steps' => ["denominador comum $l", ($a[0] * $l / $a[1]) . "/$l e " . ($b[0] * $l / $b[1]) . "/$l"], 'args' => [$a[0], $a[1], $b[0], $b[1]]];
            }
            case 'mmc': {
                do { $x = mt_rand(2, 4 + 3 * $level); $y = mt_rand(2, 4 + 3 * $level); } while ($x === $y);
                return ['kind' => $kind, 'level' => $level, 'a' => [$x], 'b' => [$y], 'expected' => self::lcm($x, $y),
                        'steps' => ["múltiplos de $x e de $y", 'o menor múltiplo comum é ' . self::lcm($x, $y)], 'args' => [$x, $y]];
            }
            case 'soma': case 'subtracao': {
                $sub = $kind === 'subtracao';
                if ($level === 1) { do { $d = self::_den(1); } while ($sub && $d < 3); $n1 = mt_rand($sub ? 2 : 1, $d - 1); $n2 = mt_rand(1, $sub ? $n1 - 1 : $d - 1); $a = [$n1, $d]; $b = [$n2, $d]; }
                else { do { $a = [mt_rand(1, 5), self::_den($level)]; $b = [mt_rand(1, 5), self::_den($level)]; } while ($a[0] >= $a[1] || $b[0] >= $b[1] || ($sub && $a[0] * $b[1] <= $b[0] * $a[1]) || $a[1] === $b[1]); }
                $l = self::lcm($a[1], $b[1]);
                $r = self::simplify($a[0] * $l / $a[1] + ($sub ? -1 : 1) * $b[0] * $l / $b[1], $l);
                return ['kind' => $kind, 'level' => $level, 'a' => $a, 'b' => $b, 'expected' => $r,
                        'steps' => ["denominador comum $l", self::fmt($r)], 'args' => [$a[0], $a[1], $b[0], $b[1]]];
            }
            case 'multiplicacao': {
                $a = [mt_rand(1, 4), self::_den($level)]; $b = [mt_rand(1, 4), self::_den($level)];
                return ['kind' => $kind, 'level' => $level, 'a' => $a, 'b' => $b, 'expected' => self::simplify($a[0] * $b[0], $a[1] * $b[1]),
                        'steps' => ['multiplicar numeradores e denominadores', self::fmt(self::simplify($a[0] * $b[0], $a[1] * $b[1]))], 'args' => [$a[0], $a[1], $b[0], $b[1]]];
            }
            case 'divisao': {
                $a = [mt_rand(1, 4), self::_den($level)]; $b = [mt_rand(1, 4), self::_den($level)];
                $r = self::simplify($a[0] * $b[1], $a[1] * $b[0]);
                return ['kind' => $kind, 'level' => $level, 'a' => $a, 'b' => $b, 'expected' => $r,
                        'steps' => ['multiplicar pelo inverso da segunda fração', self::fmt($r)], 'args' => [$a[0], $a[1], $b[0], $b[1]]];
            }
            case 'mista': {
                $d = self::_den($level); $w = mt_rand(1, 2 + $level); $n = mt_rand(1, $d - 1);
                return ['kind' => $kind, 'level' => $level, 'a' => [$w * $d + $n, $d], 'b' => null, 'expected' => [$w, $n, $d],
                        'steps' => ['dividir o numerador pelo denominador', "$w inteiros e $n/$d"], 'args' => [$w * $d + $n, $d]];
            }
            case 'porcentagem': {
                $d = [2, 4, 5, 10][mt_rand(0, 3)]; $n = mt_rand(1, $d - 1); $pct = (int) round(100 * $n / $d);
                return ['kind' => $kind, 'level' => $level, 'a' => [$n, $d], 'b' => null, 'expected' => $pct,
                        'steps' => ['dividir o numerador pelo denominador e multiplicar por 100', "$pct%"], 'args' => [$n, $d]];
            }
            case 'unitaria': {
                $d = self::_den($level);
                return ['kind' => $kind, 'level' => $level, 'a' => [1, $d], 'b' => null, 'expected' => $d,
                        'steps' => ["o inteiro é dividido em $d partes iguais", "1 parte é 1/$d"], 'args' => [$d]];
            }
            case 'propria': {
                $d = self::_den($level); $proper = (bool) mt_rand(0, 1); $n = $proper ? mt_rand(1, $d - 1) : mt_rand($d, $d + 3);
                return ['kind' => $kind, 'level' => $level, 'a' => [$n, $d], 'b' => null, 'expected' => $proper,
                        'steps' => ['comparar numerador e denominador'], 'args' => [$n, $d]];
            }
            case 'partes': {
                $d = self::_den($level); $n = mt_rand(1, $d - 1);
                return ['kind' => $kind, 'level' => $level, 'a' => [$n, $d], 'b' => null, 'expected' => [$n, $d],
                        'steps' => ["partes pintadas = numerador ($n)", "partes do inteiro = denominador ($d)"], 'args' => [$n, $d]];
            }
            case 'plano': {
                $d = self::_den($level); $n = mt_rand(1, $d - 1);
                return ['kind' => $kind, 'level' => $level, 'a' => [$n, $d], 'b' => null, 'expected' => [$n, $d],
                        'steps' => ["dividir o segmento de 0 a 1 em $d partes iguais", "contar $n partes a partir do zero"], 'args' => [$n, $d]];
            }
            case 'conceito': default: {
                $d = self::_den($level); $n = mt_rand(1, $d - 1);
                return ['kind' => 'conceito', 'level' => $level, 'a' => [$n, $d], 'b' => null, 'expected' => [$n, $d],
                        'steps' => ["um inteiro dividido em $d partes iguais", "$n dessas partes"], 'args' => [$n, $d]];
            }
        }
    }

    /** Tipo de problema que treina um conceito (rótulo do grafo → tipo). */
    public static function kind_for_concept(string $label): string {
        $l = self::fold($label);
        $map = [
            '/equival/' => 'equivalencia', '/compar/' => 'comparacao', '/mmc|denominador comum/' => 'mmc', '/adic|soma/' => 'soma',
            '/subtra/' => 'subtracao', '/multiplic/' => 'multiplicacao', '/divis/' => 'divisao', '/mista/' => 'mista',
            '/porcent/' => 'porcentagem', '/unitar/' => 'unitaria', '/propria/' => 'propria', '/plano|reta/' => 'plano',
            '/numerador|denominador/' => 'partes',
        ];
        foreach ($map as $re => $k) if (preg_match($re, $l)) return $k;
        return 'conceito';
    }

    public static function fold(string $s): string {
        return strtr(mb_strtolower($s), ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']);
    }

    // ── Enunciado (5 idiomas) e verificação ─────────────────────────────────

    const TEXT = [
        'equivalencia' => ['pt' => 'Complete: %1$d/%2$d = ?/%4$d. Qual é o numerador que falta?', 'en' => 'Fill in: %1$d/%2$d = ?/%4$d. What numerator is missing?', 'es' => 'Completa: %1$d/%2$d = ?/%4$d. ¿Qué numerador falta?', 'fr' => 'Complète : %1$d/%2$d = ?/%4$d. Quel numérateur manque-t-il ?', 'it' => 'Completa: %1$d/%2$d = ?/%4$d. Quale numeratore manca?'],
        'comparacao' => ['pt' => 'Qual fração é maior: %1$d/%2$d ou %3$d/%4$d? Explique como você decidiu.', 'en' => 'Which fraction is bigger: %1$d/%2$d or %3$d/%4$d? Explain how you decided.', 'es' => '¿Qué fracción es mayor: %1$d/%2$d o %3$d/%4$d? Explica cómo decidiste.', 'fr' => 'Quelle fraction est la plus grande : %1$d/%2$d ou %3$d/%4$d ? Explique comment tu as décidé.', 'it' => 'Quale frazione è maggiore: %1$d/%2$d o %3$d/%4$d? Spiega come hai deciso.'],
        'mmc' => ['pt' => 'Qual é o menor múltiplo comum de %1$d e %2$d?', 'en' => 'What is the least common multiple of %1$d and %2$d?', 'es' => '¿Cuál es el mínimo común múltiplo de %1$d y %2$d?', 'fr' => 'Quel est le plus petit multiple commun de %1$d et %2$d ?', 'it' => 'Qual è il minimo comune multiplo di %1$d e %2$d?'],
        'soma' => ['pt' => 'Quanto é %1$d/%2$d + %3$d/%4$d? Mostre como pensou.', 'en' => 'How much is %1$d/%2$d + %3$d/%4$d? Show how you thought.', 'es' => '¿Cuánto es %1$d/%2$d + %3$d/%4$d? Muestra cómo pensaste.', 'fr' => 'Combien font %1$d/%2$d + %3$d/%4$d ? Montre comment tu as pensé.', 'it' => 'Quanto fa %1$d/%2$d + %3$d/%4$d? Mostra come hai pensato.'],
        'subtracao' => ['pt' => 'Quanto é %1$d/%2$d − %3$d/%4$d? Mostre como pensou.', 'en' => 'How much is %1$d/%2$d − %3$d/%4$d? Show how you thought.', 'es' => '¿Cuánto es %1$d/%2$d − %3$d/%4$d? Muestra cómo pensaste.', 'fr' => 'Combien font %1$d/%2$d − %3$d/%4$d ? Montre comment tu as pensé.', 'it' => 'Quanto fa %1$d/%2$d − %3$d/%4$d? Mostra come hai pensato.'],
        'multiplicacao' => ['pt' => 'Quanto é %1$d/%2$d × %3$d/%4$d?', 'en' => 'How much is %1$d/%2$d × %3$d/%4$d?', 'es' => '¿Cuánto es %1$d/%2$d × %3$d/%4$d?', 'fr' => 'Combien font %1$d/%2$d × %3$d/%4$d ?', 'it' => 'Quanto fa %1$d/%2$d × %3$d/%4$d?'],
        'divisao' => ['pt' => 'Quanto é %1$d/%2$d ÷ %3$d/%4$d?', 'en' => 'How much is %1$d/%2$d ÷ %3$d/%4$d?', 'es' => '¿Cuánto es %1$d/%2$d ÷ %3$d/%4$d?', 'fr' => 'Combien font %1$d/%2$d ÷ %3$d/%4$d ?', 'it' => 'Quanto fa %1$d/%2$d ÷ %3$d/%4$d?'],
        'mista' => ['pt' => 'Escreva %1$d/%2$d como número misto (inteiros e fração).', 'en' => 'Write %1$d/%2$d as a mixed number (wholes and a fraction).', 'es' => 'Escribe %1$d/%2$d como número mixto (enteros y fracción).', 'fr' => 'Écris %1$d/%2$d sous forme de nombre mixte (entiers et fraction).', 'it' => 'Scrivi %1$d/%2$d come numero misto (interi e frazione).'],
        'porcentagem' => ['pt' => 'Que porcentagem representa a fração %1$d/%2$d?', 'en' => 'What percentage does the fraction %1$d/%2$d represent?', 'es' => '¿Qué porcentaje representa la fracción %1$d/%2$d?', 'fr' => 'Quel pourcentage représente la fraction %1$d/%2$d ?', 'it' => 'Quale percentuale rappresenta la frazione %1$d/%2$d?'],
        'unitaria' => ['pt' => 'Uma pizza foi dividida em partes iguais e uma parte é 1/%1$d da pizza. Em quantas partes iguais ela foi dividida?', 'en' => 'A pizza was cut into equal parts and one part is 1/%1$d of the pizza. How many equal parts is it cut into?', 'es' => 'Una pizza se dividió en partes iguales y una parte es 1/%1$d de la pizza. ¿En cuántas partes iguales se dividió?', 'fr' => 'Une pizza est coupée en parts égales et une part vaut 1/%1$d de la pizza. En combien de parts égales est-elle coupée ?', 'it' => 'Una pizza è stata divisa in parti uguali e una parte è 1/%1$d della pizza. In quante parti uguali è divisa?'],
        'propria' => ['pt' => 'A fração %1$d/%2$d é própria (menor que o inteiro)? Responda sim ou não e diga por quê.', 'en' => 'Is the fraction %1$d/%2$d proper (smaller than one whole)? Answer yes or no and say why.', 'es' => '¿La fracción %1$d/%2$d es propia (menor que el entero)? Responde sí o no y di por qué.', 'fr' => 'La fraction %1$d/%2$d est-elle propre (plus petite que l\'entier) ? Réponds oui ou non et dis pourquoi.', 'it' => 'La frazione %1$d/%2$d è propria (minore dell\'intero)? Rispondi sì o no e spiega perché.'],
        'partes' => ['pt' => 'Um inteiro foi dividido em %2$d partes iguais e %1$d foram pintadas. Qual fração representa a parte pintada? Qual número é o numerador e qual é o denominador?', 'en' => 'A whole was divided into %2$d equal parts and %1$d were painted. Which fraction is painted? Which number is the numerator and which is the denominator?', 'es' => 'Un entero se dividió en %2$d partes iguales y se pintaron %1$d. ¿Qué fracción está pintada? ¿Cuál es el numerador y cuál el denominador?', 'fr' => 'Un entier est divisé en %2$d parts égales et %1$d sont coloriées. Quelle fraction est coloriée ? Quel est le numérateur et quel est le dénominateur ?', 'it' => 'Un intero è diviso in %2$d parti uguali e %1$d sono colorate. Quale frazione è colorata? Qual è il numeratore e qual è il denominatore?'],
        'plano' => ['pt' => 'Em uma reta de 0 a 1, dividida em %2$d partes iguais, onde fica a fração %1$d/%2$d? Diga quantas partes você conta a partir do zero.', 'en' => 'On a number line from 0 to 1 split into %2$d equal parts, where is %1$d/%2$d? Say how many parts you count from zero.', 'es' => 'En una recta de 0 a 1 dividida en %2$d partes iguales, ¿dónde está %1$d/%2$d? Di cuántas partes cuentas desde el cero.', 'fr' => 'Sur une droite de 0 à 1 partagée en %2$d parts égales, où se trouve %1$d/%2$d ? Dis combien de parts tu comptes depuis zéro.', 'it' => 'Su una retta da 0 a 1 divisa in %2$d parti uguali, dove si trova %1$d/%2$d? Dì quante parti conti a partire da zero.'],
        'conceito' => ['pt' => 'Um inteiro foi dividido em %2$d partes iguais e você pegou %1$d delas. Que fração você pegou? Por quê?', 'en' => 'A whole was divided into %2$d equal parts and you took %1$d of them. What fraction did you take? Why?', 'es' => 'Un entero se dividió en %2$d partes iguales y tomaste %1$d. ¿Qué fracción tomaste? ¿Por qué?', 'fr' => 'Un entier est divisé en %2$d parts égales et tu en as pris %1$d. Quelle fraction as-tu prise ? Pourquoi ?', 'it' => 'Un intero è diviso in %2$d parti uguali e ne hai prese %1$d. Quale frazione hai preso? Perché?'],
    ];

    public static function statement(array $p, string $lang = 'pt'): string {
        $lang = isset(self::TEXT[$p['kind']][$lang]) ? $lang : 'pt';
        $args = array_pad($p['args'], 4, 0);
        return vsprintf(self::TEXT[$p['kind']][$lang], $args);
    }

    /** Solução passo a passo (só no estágio de ensino, com NÚMEROS DIFERENTES dos do exercício do aluno). */
    public static function worked(array $p): string { return implode(' → ', $p['steps']); }

    /**
     * A resposta do aluno confere com o esperado? Independente do LLM.
     * @return bool|null null = não há número verificável no texto
     */
    public static function verify(array $p, string $answer): ?bool {
        $nums = self::parse_numbers($answer);
        $fold = self::fold($answer);
        switch ($p['kind']) {
            case 'propria':
                $yes = preg_match('/\b(sim|yes|oui|si|sì|e propria|is proper|est propre|es propia|propria)\b/u', $fold) && !preg_match('/\b(nao|no|non|not)\b/u', $fold);
                $no = preg_match('/\b(nao|no|non|not|impropria|improper|impropre)\b/u', $fold);
                if (!$yes && !$no) return null;
                return $p['expected'] ? (bool) $yes : (bool) $no && !$yes;
            case 'mista':
                foreach ($nums as $i => $x) {
                    if ($x[2] === 'mixed' && self::equal([$x[0], $x[1]], $p['a'])) {
                        $whole = intdiv($p['a'][0], $p['a'][1]);
                        return intdiv($x[0], $x[1]) === $whole;
                    }
                }
                $ints = array_values(array_filter($nums, function ($x) { return $x[2] === 'int'; }));
                if (count($ints) >= 2 && $ints[0][0] === $p['expected'][0]) {
                    $rest = self::simplify($p['expected'][1], $p['expected'][2]);
                    foreach ($nums as $x) if ($x[2] === 'frac' && self::equal([$x[0], $x[1]], $rest)) return true;
                }
                return $nums ? false : null;
            case 'mmc': case 'unitaria': case 'porcentagem':
                if (!$nums) return null;
                foreach ($nums as $x) if ($x[1] === 1 && $x[0] === $p['expected']) return true;
                if ($p['kind'] === 'porcentagem') foreach ($nums as $x) if ($x[2] === 'pct' && $x[0] * 100 === $p['expected'] * $x[1]) return true;
                return false;
            case 'equivalencia':
                if (!$nums) return null;
                foreach ($nums as $x) {
                    if ($x[2] === 'frac' && self::equal([$x[0], $x[1]], $p['a'])) return true;                       // escreveu a fração inteira equivalente
                    if ($x[2] === 'int' && $x[0] === $p['expected'][0]) return true;                               // só o numerador
                    if ($x[2] === 'frac' && $x[0] === $p['expected'][0] && $x[1] === $p['expected'][1]) return true;
                }
                return false;
            case 'comparacao':
                if (!$nums) return null;
                $other = self::equal($p['expected'], $p['a']) ? $p['b'] : $p['a'];
                $saysBig = false; $saysOther = false;
                foreach ($nums as $x) { if ($x[2] === 'frac' && self::equal([$x[0], $x[1]], $p['expected'])) $saysBig = true; if ($x[2] === 'frac' && self::equal([$x[0], $x[1]], $other)) $saysOther = true; }
                if ($saysBig && !$saysOther) return true;
                if ($saysBig && $saysOther) return preg_match('/maior|bigger|greater|mayor|plus grande|maggiore|>/u', $fold) ? null : null;
                return $saysOther ? false : null;
            case 'partes': case 'conceito': case 'plano':
                if (!$nums) return null;
                foreach ($nums as $x) if (in_array($x[2], ['frac', 'mixed'], true) && self::equal([$x[0], $x[1]], $p['expected'])) return true;
                $ints = array_column(array_filter($nums, function ($x) { return $x[2] === 'int'; }), 0);
                if ($p['kind'] === 'plano' && in_array($p['expected'][0], $ints, true)) return true;
                return false;
            default: // soma, subtração, multiplicação, divisão: o resultado como fração (equivalente) ou decimal
                if (!$nums) return null;
                foreach ($nums as $x) if (self::equal([$x[0], $x[1]], $p['expected'])) return true;
                return false;
        }
    }
}
