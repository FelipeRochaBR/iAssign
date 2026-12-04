<?php
/**
 * DocumentCleaner — limpeza de texto de PDF por página (PHP puro, sem CI; testável).
 *
 *  - remove cabeçalhos/rodapés que se repetem na maioria das páginas;
 *  - remove linhas que são só numeração de página;
 *  - junta hifenização de fim de linha ("fra-\nção" → "fração");
 *  - normaliza espaços e Unicode, PRESERVANDO frações ("3/4", "¾") e operadores (+ − × ÷ =).
 */
class DocumentCleaner {

    /** Fração da quantidade de páginas em que uma linha precisa aparecer para ser tratada como cabeçalho/rodapé. */
    const REPEAT_RATIO = 0.4;
    const MIN_PAGES_FOR_REPEAT = 4;

    /**
     * @param array<int,string> $pages [nº da página => texto]
     * @return array<int,string> mesmas chaves, texto limpo
     */
    public static function clean_pages(array $pages): array {
        $norm = [];
        foreach ($pages as $n => $text) $norm[$n] = self::normalize((string) $text);   // antes de comparar linhas (hifenização junta linhas)
        $repeated = self::repeated_lines($norm);
        $out = [];
        foreach ($norm as $n => $text) {
            $lines = preg_split('/\n/u', $text);
            $keep = [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') { $keep[] = ''; continue; }
                if (self::is_page_number($line)) continue;
                if (isset($repeated[self::line_key($line)])) continue;
                $keep[] = $line;
            }
            $t = implode("\n", $keep);
            $t = preg_replace('/\n{3,}/u', "\n\n", $t);
            $out[$n] = trim($t);
        }
        return $out;
    }

    /** Normaliza Unicode/espaços/hifenização sem tocar nos símbolos matemáticos. */
    public static function normalize(string $text): string {
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        }
        if (class_exists('Normalizer')) {
            $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        }
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[^\P{C}\n\t]/u', ' ', $text);                  // controlo
        $text = str_replace(["\u{2212}", "\u{2013}", "\u{2014}"], ['-', '-', '-'], $text); // − – — → -
        $text = str_replace(["\u{00D7}", "\u{2715}"], '×', $text);
        $text = preg_replace('/(\p{L})-\s*\n\s*(\p{Ll})/u', '$1$2', $text);    // fra-\nção
        $text = preg_replace('/[ \t\x{00A0}\x{2009}\x{202F}]+/u', ' ', $text);
        $text = preg_replace('/(\d)\s+\/\s+(\d)/u', '$1/$2', $text);          // "3 / 4" → "3/4"
        $text = preg_replace('/ *\n */u', "\n", $text);
        return trim($text);
    }

    /** "12", "- 12 -", "Página 12", "12 / 80", "p. 12" */
    public static function is_page_number(string $line): bool {
        return (bool) preg_match('/^(?:[-–—\s]*|p(?:[áa]g(?:ina)?)?\.?\s*|page\s*)\d{1,4}(?:\s*(?:\/|de|of)\s*\d{1,4})?[-–—\s]*$/iu', $line);
    }

    /** Chave de comparação: minúsculas, dígitos viram '#', espaços colapsados. */
    public static function line_key(string $line): string {
        $k = mb_strtolower(trim($line), 'UTF-8');
        $k = preg_replace('/\d+/u', '#', $k);
        return preg_replace('/\s+/u', ' ', $k);
    }

    /** @return array<string,true> chaves de linhas repetidas (cabeçalho/rodapé) */
    private static function repeated_lines(array $pages): array {
        $total = count($pages);
        if ($total < self::MIN_PAGES_FOR_REPEAT) return [];
        $count = [];
        foreach ($pages as $text) {
            $seen = [];
            $lines = array_values(array_filter(array_map('trim', preg_split('/\n/u', (string) $text)), 'strlen'));
            // só as primeiras e últimas 3 linhas de cada página são candidatas
            $cands = array_merge(array_slice($lines, 0, 3), array_slice($lines, -3));
            foreach ($cands as $l) {
                if (mb_strlen($l) < 3 || mb_strlen($l) > 120) continue;
                $seen[self::line_key($l)] = true;
            }
            foreach ($seen as $k => $_) $count[$k] = ($count[$k] ?? 0) + 1;
        }
        $min = max(3, (int) ceil($total * self::REPEAT_RATIO));
        $out = [];
        foreach ($count as $k => $c) if ($c >= $min) $out[$k] = true;
        return $out;
    }
}
