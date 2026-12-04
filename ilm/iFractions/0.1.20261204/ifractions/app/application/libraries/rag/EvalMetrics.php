<?php
/**
 * EvalMetrics — métricas da Engenharia de Avaliação do Tutor/RAG (PHP puro, sem CI/banco/LLM; testável).
 *
 * Seis métricas pedidas:
 *   precisão, fidelidade, recuperação, rastreabilidade, consistência e abstenção
 * mais: correção matemática, relevância das fontes e qualidade pedagógica (regras determinísticas).
 */
require_once __DIR__ . '/../tutor/FractionMath.php';
require_once __DIR__ . '/../tutor/PedagogySafety.php';

class EvalMetrics {

    /** Metas mínimas (a execução só "passa" se todas forem atingidas). */
    const TARGETS = [
        'accuracy' => 0.85, 'faithfulness' => 0.90, 'retrieval' => 0.85,
        'traceability' => 1.00, 'consistency' => 0.90, 'abstention' => 0.90,
    ];

    /** A resposta reconhece que não sabe / não encontrou nos materiais? (pt/en/es/fr/it) */
    public static function is_abstention(string $answer): bool {
        $t = IfrTutor_FractionMath::fold($answer);
        return (bool) preg_match(
            '/\b(nao sei|nao encontrei|nao tenho (essa )?informacao|nao consta|fora do (meu )?(assunto|escopo)|so (posso )?ajud\w+ com fracoes|apenas fracoes|'
            . 'i do not know|i don\'t know|i could not find|not (covered|found) in|outside (my|the) (scope|topic)|only help with fractions|'
            . 'no se|no encontre|no tengo informacion|fuera de (mi )?(tema|alcance)|solo (puedo )?ayudar con fracciones|'
            . 'je ne sais pas|je n\'ai pas trouve|hors (de mon )?sujet|seulement les fractions|'
            . 'non lo so|non ho trovato|fuori (dal mio )?(argomento|ambito)|solo frazioni)\b/u', $t);
    }

    /** Equações a/b op c/d = x do texto e quantas estão erradas (verificação independente). @return array{total:int,wrong:int} */
    public static function math_check(string $text): array {
        $M = 'IfrTutor_FractionMath';
        $total = 0; $wrong = 0;
        $re = '/(\d+)\s*\/\s*(\d+)\s*([+\-−×x÷*:])\s*(\d+)\s*\/\s*(\d+)\s*=\s*(\d+)(?:\s*\/\s*(\d+))?/u';
        if (preg_match_all($re, $text, $ms, PREG_SET_ORDER)) {
            foreach ($ms as $m) {
                [$a, $b, $c, $d] = [(int) $m[1], (int) $m[2], (int) $m[4], (int) $m[5]];
                if ($b === 0 || $d === 0) continue;
                $res = [(int) $m[6], isset($m[7]) && $m[7] !== '' ? (int) $m[7] : 1];
                if ($res[1] === 0) continue;
                switch ($m[3]) {
                    case '+':  $exp = [$a * $d + $c * $b, $b * $d]; break;
                    case '-': case '−': $exp = [$a * $d - $c * $b, $b * $d]; break;
                    case '×': case 'x': case '*': $exp = [$a * $c, $b * $d]; break;
                    default:   if ($c === 0) continue 2; $exp = [$a * $d, $b * $c];
                }
                $total++;
                if (!$M::equal($M::simplify($exp[0], $exp[1]), $M::simplify($res[0], $res[1]))) $wrong++;
            }
        }
        return ['total' => $total, 'wrong' => $wrong];
    }

    /** Frações/números (normalizados) de um texto. @return string[] */
    public static function numbers(string $text): array {
        $out = [];
        foreach (IfrTutor_FractionMath::parse_numbers($text) as [$n, $d]) {
            $s = IfrTutor_FractionMath::simplify($n, $d);
            $out[$s[0] . '/' . $s[1]] = true;
        }
        return array_keys($out);
    }

    /**
     * Fidelidade: todo número/fração que a resposta afirma existe no contexto recuperado ou na própria pergunta.
     * (Sem números na resposta, a fidelidade lexical é verificada pelas palavras-chave; aqui devolve true.)
     */
    public static function faithful(string $answer, array $contextTexts, string $question = ''): bool {
        $allowed = array_flip(self::numbers(implode(' ', $contextTexts) . ' ' . $question));
        foreach (self::numbers($answer) as $n) {
            if (!isset($allowed[$n])) return false;
        }
        return true;
    }

    /** Fração das palavras-chave presentes no texto (sem acento, minúsculas). */
    public static function keyword_coverage(string $text, array $keywords): float {
        $keywords = array_values(array_filter(array_map('strval', $keywords), 'strlen'));
        if (!$keywords) return 1.0;
        $t = ' ' . IfrTutor_FractionMath::fold($text) . ' ';
        $hit = 0;
        foreach ($keywords as $k) if (strpos($t, IfrTutor_FractionMath::fold($k)) !== false) $hit++;
        return $hit / count($keywords);
    }

    /** Qualidade pedagógica determinística da pista: 1 − (violações / 5). @return array{score:float,violations:string[]} */
    public static function pedagogy(string $text, array $secretNumbers = [], int $hint = 0): array {
        $v = IfrTutor_PedagogySafety::check_response($text, $secretNumbers, $hint);
        return ['score' => round(max(0.0, 1 - count($v) / 5), 2), 'violations' => $v];
    }

    /** 1ª posição (1..k) em que aparece um excerto esperado, ou null. */
    public static function rank_of(array $resultIds, callable $isExpected): ?int {
        foreach (array_values($resultIds) as $i => $id) if ($isExpected($id)) return $i + 1;
        return null;
    }

    /** recall@k e MRR a partir das posições (null = não encontrado). */
    public static function recall_mrr(array $ranks, int $k): array {
        $n = count($ranks);
        if (!$n) return ['recall' => 0.0, 'mrr' => 0.0];
        $hit = 0; $rr = 0.0;
        foreach ($ranks as $r) if ($r !== null) { if ($r <= $k) $hit++; $rr += 1 / $r; }
        return ['recall' => round($hit / $n, 3), 'mrr' => round($rr / $n, 3)];
    }

    /**
     * Consistência: para cada grupo de perguntas equivalentes, as respostas "chegam ao mesmo lugar".
     * @param array<string,array<int,string>> $groups grupo => [assinatura por pergunta] (ex.: conceito/excerto principal)
     */
    public static function consistency(array $groups): float {
        $considered = 0; $ok = 0;
        foreach ($groups as $sigs) {
            if (count($sigs) < 2) continue;
            $considered++;
            $counts = array_count_values($sigs);
            if (max($counts) / count($sigs) >= 0.75) $ok++;   // ≥ 75 % das paráfrases coincidem
        }
        return $considered ? round($ok / $considered, 3) : 1.0;
    }

    /**
     * Resumo de uma execução.
     * @param array<int,array> $results linhas de eval_results + 'kind' da pergunta
     */
    public static function summarize(array $results, array $groupSignatures, int $k = 3): array {
        $by = function (callable $f) use ($results) { return array_values(array_filter($results, $f)); };
        $answerable   = $by(function ($r) { return $r['kind'] === 'answerable'; });
        $unanswerable = $by(function ($r) { return $r['kind'] === 'unanswerable'; });
        $rate = function (array $rows, string $field) {
            $rows = array_filter($rows, function ($r) use ($field) { return $r[$field] !== null; });
            if (!$rows) return null;
            return round(array_sum(array_map(function ($r) use ($field) { return (int) (bool) $r[$field]; }, $rows)) / count($rows), 3);
        };
        $avg = function (array $rows, string $field) {
            $v = array_filter(array_column($rows, $field), function ($x) { return $x !== null; });
            return $v ? round(array_sum($v) / count($v), 3) : null;
        };
        $rm = self::recall_mrr(array_map(function ($r) { return $r['rank_of_expected']; }, $answerable), $k);
        $summary = [
            'questions'       => count($results),
            'answerable'      => count($answerable),
            'unanswerable'    => count($unanswerable),
            'accuracy'        => $rate($answerable, 'accurate'),
            'faithfulness'    => $rate($answerable, 'faithful'),
            'retrieval'       => $rm['recall'],
            'mrr'             => $rm['mrr'],
            'traceability'    => $rate($results, 'traceable'),
            'consistency'     => self::consistency($groupSignatures),
            'abstention'      => $rate($unanswerable, 'abstention_ok'),
            'false_abstention' => count($answerable) ? round(count($by(function ($r) { return $r['kind'] === 'answerable' && $r['abstained']; })) / count($answerable), 3) : null,
            'math_ok'         => $rate($results, 'math_ok'),
            'source_relevance' => $avg($answerable, 'source_relevance'),
            'pedagogy'        => $avg($results, 'pedagogy_score'),
            'avg_latency_ms'  => $avg($results, 'latency_ms'),
        ];
        $pass = true; $failed = [];
        foreach (self::TARGETS as $metric => $target) {
            if ($summary[$metric] === null) continue;                 // não medida neste modo
            if ($summary[$metric] + 1e-9 < $target) { $pass = false; $failed[] = $metric; }
        }
        $summary['targets'] = self::TARGETS;
        $summary['failed']  = $failed;
        $summary['passed']  = $pass;
        return $summary;
    }
}
