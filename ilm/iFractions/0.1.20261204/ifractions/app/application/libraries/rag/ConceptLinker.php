<?php
/**
 * ConceptLinker — liga um texto (excerto, material) aos conceitos do grafo de conhecimento (PHP puro; testável).
 *
 * Cada conceito tem apelidos/termos em 5 idiomas (chave = rótulo normalizado do nó em knowledge_graph_nodes).
 * Pontuação = soma dos pesos dos termos encontrados; o rótulo do próprio conceito vale mais.
 * Termos curtos só casam como palavra inteira.
 */
class ConceptLinker {

    /** rótulo normalizado do conceito => termos (normalizados, sem acento) */
    const ALIASES = [
        'conceito de fracao'        => ['fracao', 'fracoes', 'partes iguais', 'inteiro dividido', 'fraction', 'fraccion', 'frazione', 'parte do todo'],
        'numerador'                 => ['numerador', 'numerator', 'numerateur', 'numeratore'],
        'denominador'               => ['denominador', 'denominator', 'denominateur', 'denominatore'],
        'fracoes unitarias'         => ['unitaria', 'unitarias', 'unit fraction', 'fraction unitaire', 'frazione unitaria', 'numerador 1', 'numerador igual a 1'],
        'fracoes proprias'          => ['propria', 'proprias', 'proper fraction', 'fraccion propia', 'fraction propre', 'menor que o inteiro', 'menor que 1'],
        'adicao de fracoes'         => ['adicao', 'somar', 'soma', 'adicionar', 'addition', 'adding', 'suma', 'somme', 'addizione'],
        'subtracao de fracoes'      => ['subtracao', 'subtrair', 'diferenca', 'subtraction', 'resta', 'soustraction', 'sottrazione'],
        'equivalencia de fracoes'   => ['equivalente', 'equivalentes', 'equivalencia', 'simplificar', 'simplificacao', 'irredutivel', 'equivalent', 'equivalente', 'simplifier', 'semplificare'],
        'comparacao de fracoes'     => ['comparar', 'comparacao', 'maior que', 'menor que', 'compare', 'comparing', 'comparar', 'comparer', 'confrontare', 'ordenar'],
        'mmc e denominador comum'   => ['mmc', 'minimo multiplo comum', 'denominador comum', 'common denominator', 'least common multiple', 'lcm', 'mcm', 'denominateur commun', 'multiplo comune'],
        'fracoes no plano'          => ['plano', 'reta numerica', 'reta', 'number line', 'plano cartesiano', 'recta numerica', 'droite numerique', 'retta numerica'],
        'fracoes mistas'            => ['mista', 'mistas', 'numero misto', 'numeros mistos', 'impropria', 'improprias', 'mixed number', 'improper fraction', 'numero mixto', 'nombre mixte', 'numero misto'],
        'multiplicacao de fracoes'  => ['multiplicacao', 'multiplicar', 'produto', 'multiplication', 'multiplying', 'multiplicacion', 'moltiplicazione'],
        'divisao de fracoes'        => ['divisao', 'dividir', 'inverso', 'inversa', 'quociente', 'division', 'dividing', 'divisione', 'reciproco'],
        'fracoes e porcentagem'     => ['porcentagem', 'percentagem', 'por cento', 'percent', 'percentage', 'porcentaje', 'pourcentage', 'percentuale'],
    ];

    /** Termos de matemática/frações que, sozinhos, mostram que a pergunta é do domínio (não só "contexto" como bolo/pizza). */
    const DOMAIN_EXTRA = ['fracao', 'fracoes', 'inteiro', 'inteiros', 'metade', 'terco', 'quarto', 'quinto', 'sexto', 'decimo', 'meio', 'dividir', 'dividido',
        'multiplo', 'multiplos', 'divisor', 'divisores', 'simplificar', 'irredutivel', 'razao', 'proporcao', 'porcentagem', 'decimal', 'decimais',
        'numero', 'numeros', 'calcular', 'calcule', 'resultado', 'conta', 'contas', 'operacao', 'operacoes', 'resolva', 'matematica', 'barra', 'reta',
        'fraction', 'fractions', 'half', 'third', 'whole', 'divide', 'multiply', 'fraccion', 'fracciones', 'entero', 'mitad', 'fractions', 'moitie', 'entier', 'frazione', 'frazioni', 'intero', 'meta'];

    /** @return array<string,true> vocabulário do domínio (normalizado, sem acentos; sem radicalização) */
    public static function domain_vocabulary(): array {
        static $vocab = null;
        if ($vocab !== null) return $vocab;
        $vocab = [];
        foreach (self::ALIASES as $label => $terms) {
            foreach (array_merge([$label], $terms) as $phrase) {
                foreach (preg_split('/\s+/', trim(self::norm($phrase))) as $w) {
                    if (strlen($w) >= 4 && !in_array($w, ['de', 'com', 'que', 'the', 'for'], true)) $vocab[$w] = true;
                }
            }
        }
        foreach (self::DOMAIN_EXTRA as $w) $vocab[$w] = true;
        // fica de fora o vocabulário genérico que também aparece fora da matemática
        foreach (['comum', 'maior', 'menor', 'mista', 'plano', 'parte', 'partes', 'resta', 'reta'] as $generic) unset($vocab[$generic]);
        foreach (['reta'] as $keep) $vocab[$keep] = true;
        return $vocab;
    }

    /** A consulta (texto livre) é do domínio de frações? Há uma fração/percentual escrito ou um termo do vocabulário. */
    public static function in_domain(string $query): bool {
        if (preg_match('/\d\s*\/\s*\d|\d\s*%/u', $query)) return true;
        $vocab = self::domain_vocabulary();
        foreach (preg_split('/\s+/', trim(self::norm($query))) as $w) {
            if ($w === '') continue;
            if (isset($vocab[$w])) return true;
            // plural/radical simples: fracoes→fracao, denominadores→denominador
            foreach ([substr($w, 0, -1), substr($w, 0, -2), preg_replace('/(oes|aes)$/', 'ao', $w), preg_replace('/res$/', 'r', $w)] as $v) {
                if ($v !== '' && $v !== $w && isset($vocab[$v])) return true;
            }
        }
        return false;
    }

    /** Normaliza como o Rag_text (sem acentos, minúsculas) e envolve em espaços para casar palavra inteira. */
    private static function norm(string $text): string {
        if (class_exists('Rag_text')) return ' ' . trim(Rag_text::normalize($text)) . ' ';
        $t = mb_strtolower($text, 'UTF-8');
        $t = strtr($t, ['á'=>'a','à'=>'a','â'=>'a','ã'=>'a','é'=>'e','è'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c','ñ'=>'n']);
        return ' ' . trim(preg_replace('/[^a-z0-9\/]+/u', ' ', $t)) . ' ';
    }

    /**
     * @param array<int,string> $concepts [id => rótulo do nó]
     * @return array<int,float> id => pontuação (>0), maior primeiro
     */
    public static function score(string $text, array $concepts): array {
        $hay = self::norm($text);
        $scores = [];
        foreach ($concepts as $id => $label) {
            $key = trim(self::norm((string) $label));
            $terms = self::ALIASES[$key] ?? [];
            $s = 0.0;
            if (strpos($hay, ' ' . $key . ' ') !== false) $s += 3.0;                   // o nome do conceito
            foreach ($terms as $t) {
                $n = substr_count($hay, ' ' . $t . ' ');
                if ($n > 0) $s += min(3, $n) * (strpos($t, ' ') !== false ? 1.5 : 1.0);  // frases valem mais
            }
            if ($s > 0) $scores[$id] = $s;
        }
        arsort($scores);
        return $scores;
    }

    /**
     * Conceitos de um excerto: o melhor e os que ficam a ≥60 % dele, no máximo $max.
     * @return array<int,float> id => peso normalizado (0–1)
     */
    public static function link(string $text, array $concepts, int $max = 2, float $minScore = 1.5): array {
        $scores = self::score($text, $concepts);
        if (!$scores) return [];
        $top = reset($scores);
        if ($top < $minScore) return [];
        $out = [];
        foreach ($scores as $id => $s) {
            if (count($out) >= $max || $s < 0.6 * $top) break;
            $out[$id] = round($s / $top, 3);
        }
        return $out;
    }
}
