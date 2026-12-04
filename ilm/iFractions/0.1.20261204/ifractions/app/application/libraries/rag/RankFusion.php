<?php
/**
 * RankFusion — fusão e diversificação de rankings (PHP puro; testável).
 *
 *  - rrf():   Reciprocal Rank Fusion — junta rankings (BM25, vetorial, …) sem depender da escala das pontuações.
 *  - mmr():   Maximal Marginal Relevance — evita devolver excertos quase iguais.
 *  - normalize_vector(), dot(): vetores de norma 1 (cosseno = produto escalar).
 */
class RankFusion {

    const RRF_K = 60;

    /**
     * @param array<string,array<int|string>> $rankings nome do ranking => ids em ordem (melhor primeiro)
     * @param array<string,float> $weights peso por ranking (padrão 1)
     * @return array<int|string,float> id => pontuação, ordenado do maior para o menor
     */
    public static function rrf(array $rankings, array $weights = []): array {
        $score = [];
        foreach ($rankings as $name => $ids) {
            $w = (float) ($weights[$name] ?? 1.0);
            $rank = 0;
            foreach ($ids as $id) {
                $rank++;
                $score[$id] = ($score[$id] ?? 0.0) + $w / (self::RRF_K + $rank);
            }
        }
        arsort($score);
        return $score;
    }

    /**
     * @param array<int,array{id:mixed,score:float,tokens:array}> $items candidatos já ordenados por relevância
     * @return array<int,mixed> ids escolhidos
     */
    public static function mmr(array $items, int $limit, float $lambda = 0.7): array {
        $picked = [];
        $pool = array_values($items);
        if (!$pool) return [];
        $max = max(array_column($pool, 'score')) ?: 1.0;
        while ($pool && count($picked) < $limit) {
            $bestIdx = 0; $bestVal = -INF;
            foreach ($pool as $i => $it) {
                $rel = $it['score'] / $max;
                $sim = 0.0;
                foreach ($picked as $p) $sim = max($sim, self::jaccard($it['tokens'], $p['tokens']));
                $val = $lambda * $rel - (1 - $lambda) * $sim;
                if ($val > $bestVal) { $bestVal = $val; $bestIdx = $i; }
            }
            $picked[] = $pool[$bestIdx];
            array_splice($pool, $bestIdx, 1);
        }
        return array_column($picked, 'id');
    }

    public static function jaccard(array $a, array $b): float {
        if (!$a || !$b) return 0.0;
        $sa = array_flip($a); $sb = array_flip($b);
        $inter = count(array_intersect_key($sa, $sb));
        $union = count($sa + $sb);
        return $union ? $inter / $union : 0.0;
    }

    /** @param float[] $v @return float[] vetor com norma 1 (ou o próprio vetor se for nulo) */
    public static function normalize_vector(array $v): array {
        $n = 0.0;
        foreach ($v as $x) $n += $x * $x;
        if ($n <= 0) return $v;
        $n = sqrt($n);
        foreach ($v as $i => $x) $v[$i] = $x / $n;
        return $v;
    }

    /** Produto escalar (= cosseno se ambos tiverem norma 1). */
    public static function dot(array $a, array $b): float {
        $s = 0.0;
        $len = min(count($a), count($b));
        for ($i = 0; $i < $len; $i++) $s += $a[$i] * $b[$i];
        return $s;
    }
}
