<?php
/**
 * SemanticChunker — segmentação semântica de materiais (PHP puro, sem CI; testável).
 *
 * Em vez de cortar por tamanho, respeita a ESTRUTURA do material:
 *   1. divide cada página em blocos (parágrafos / linhas);
 *   2. um bloco que começa por "Exemplo", "Definição", "Exercício", "Observe"… abre um novo excerto;
 *   3. blocos seguintes são agrupados até ~target caracteres (cortando em frase, nunca no meio);
 *   4. excertos curtos vizinhos do mesmo tipo são fundidos;
 *   5. cada excerto recebe tipo (definition | worked_example | exercise | figure | rule | text),
 *      os números/frações que contém e um hash do texto (reindexar só o que mudou).
 *
 * Não atravessa páginas: a página é a referência que o professor pode abrir.
 */
class SemanticChunker {

    const TYPES = ['definition', 'worked_example', 'exercise', 'figure', 'rule', 'text'];

    /** Marcadores que abrem um novo excerto, por tipo (pt/en/es/fr/it). */
    const MARKERS = [
        'worked_example' => '/^\s*(exemplos?|example|ejemplo|exemple|esempio|resolu[cç][aã]o|solu[cç][aã]o|solution|soluci[oó]n)\b/iu',
        'exercise'       => '/^\s*(exerc[ií]cios?|atividades?|actividad(es)?|activity|exercises?|ejercicios?|exercices?|esercizi[o]?|resolva|calcule|determine|responda|complete|qual\b|quanto|quantos|solve|compute|calculate|resuelve|calcula|r[ée]sous)\b/iu',
        'definition'     => '/^\s*(defini[cç][aã]o|definition|definici[oó]n|d[ée]finition|definizione|chama-se|denomina-se|dizemos que|conceito|concept)\b/iu',
        'rule'           => '/^\s*(regra|propriedade|teorema|lembre|aten[cç][aã]o|importante|rule|property|remember|note|regla|propiedad|r[eè]gle|regola)\b/iu',
        'figure'         => '/^\s*(figura|fig\.|observe a figura|veja a figura|imagem|desenho|figure|picture|diagrama|esquema)\b/iu',
    ];

    /**
     * @param array<int,string> $pages [nº da página => texto limpo]
     * @param array{target?:int,min?:int,overlap_sentences?:int} $opts
     * @return array<int,array{page_number:int,page_to:int,text:string,chunk_type:string,numbers:array,token_count:int,content_hash:string}>
     */
    public static function chunk(array $pages, array $opts = []): array {
        $target = (int) ($opts['target'] ?? 900);
        $min    = (int) ($opts['min'] ?? 160);
        $out = [];
        foreach ($pages as $pageNo => $text) {
            $text = trim((string) $text);
            if (mb_strlen($text) < 15) continue;
            $segments = self::segments($text, $target);
            $segments = self::merge_short($segments, $min, $target);
            foreach ($segments as $seg) {
                $body = trim($seg['text']);
                if (mb_strlen($body) < 30) continue;
                $type = $seg['type'] ?? self::classify($body);
                $out[] = [
                    'page_number'  => (int) $pageNo,
                    'page_to'      => (int) $pageNo,
                    'text'         => $body,
                    'chunk_type'   => $type,
                    'numbers'      => self::extract_numbers($body),
                    'token_count'  => self::estimate_tokens($body),
                    'content_hash' => sha1(preg_replace('/\s+/u', ' ', $body)),
                ];
            }
        }
        return $out;
    }

    /** Tipo do excerto pelo conteúdo (heurística sem LLM). */
    public static function classify(string $text): string {
        $head = mb_substr(ltrim($text), 0, 160);
        foreach (self::MARKERS as $type => $re) {
            if (preg_match($re, $head)) return $type;
        }
        // Operação entre frações com "=" e resultado: exemplo resolvido
        if (preg_match('/\d+\s*\/\s*\d+\s*[+\-×x÷:*]\s*\d+\s*\/\s*\d+\s*=\s*\d/u', $text)) return 'worked_example';
        // Vários enunciados com "?" curtos: lista de exercícios
        if (substr_count($text, '?') >= 2 && mb_strlen($text) < 700) return 'exercise';
        if (preg_match('/\b(figura|fig\.|desenho|ilustra[cç][aã]o|figure|diagram)\b/iu', $text)) return 'figure';
        if (preg_match('/\b(chama-se|denomina-se|representa|significa|is called|is defined|se llama|s\'appelle)\b/iu', $text)) return 'definition';
        return 'text';
    }

    /** Frações, números mistos e frações unicode presentes no texto (únicos, em ordem). */
    public static function extract_numbers(string $text): array {
        $found = [];
        if (preg_match_all('/\b\d+\s+\d+\s*\/\s*\d+\b|\b\d+\s*\/\s*\d+\b|[¼½¾⅓⅔⅕⅖⅗⅘⅙⅚⅛⅜⅝⅞]/u', $text, $m)) {
            foreach ($m[0] as $f) {
                $f = preg_replace('/\s*\/\s*/u', '/', trim($f));
                $found[$f] = true;
            }
        }
        return array_slice(array_keys($found), 0, 12);
    }

    /** ~caracteres/4 (aproximação suficiente para orçamentar o contexto). */
    public static function estimate_tokens(string $text): int {
        return (int) ceil(mb_strlen($text) / 4);
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /** @return array<int,array{text:string,type:?string}> */
    private static function segments(string $page, int $target): array {
        $blocks = preg_split('/\n{2,}|\n(?=\s*(?:\d+[\.\)]|[a-z]\)|[-•*])\s)/u', $page, -1, PREG_SPLIT_NO_EMPTY);
        $segments = [];
        $cur = ['text' => '', 'type' => null];
        $flush = function () use (&$segments, &$cur) {
            if (trim($cur['text']) !== '') $segments[] = $cur;
            $cur = ['text' => '', 'type' => null];
        };
        foreach ($blocks as $block) {
            $block = trim(preg_replace('/\s*\n\s*/u', ' ', $block));
            if ($block === '') continue;
            $marker = self::marker_type($block);
            // um marcador abre novo excerto; enunciados seguidos do mesmo exercício ficam juntos
            if ($marker !== null && ($marker !== 'exercise' || $cur['type'] !== 'exercise')) {
                $flush();                    // marcador abre novo excerto
                $cur['type'] = $marker;
            }
            foreach (self::split_sentences($block, $target) as $unit) {
                if ($cur['text'] !== '' && mb_strlen($cur['text']) + mb_strlen($unit) + 1 > $target) {
                    $type = $cur['type'];
                    $flush();
                    $cur['type'] = $type === 'definition' ? null : $type;
                }
                $cur['text'] .= ($cur['text'] === '' ? '' : ' ') . $unit;
            }
        }
        $flush();
        return $segments;
    }

    private static function marker_type(string $block): ?string {
        $head = mb_substr($block, 0, 120);
        foreach (['worked_example', 'definition', 'rule', 'figure', 'exercise'] as $type) {
            if (preg_match(self::MARKERS[$type], $head)) return $type;
        }
        return null;
    }

    /** Divide em frases; frase maior que $target é cortada em palavra. */
    private static function split_sentences(string $block, int $target): array {
        $units = preg_split('/(?<=[.!?;:])\s+(?=[\p{Lu}\d(«"])/u', $block, -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        foreach ($units as $u) {
            $u = trim($u);
            while (mb_strlen($u) > $target) {
                $cut = mb_strrpos(mb_substr($u, 0, $target), ' ');
                if ($cut === false || $cut < $target / 2) $cut = $target;
                $out[] = trim(mb_substr($u, 0, $cut));
                $u = trim(mb_substr($u, $cut));
            }
            if ($u !== '') $out[] = $u;
        }
        return $out;
    }

    /** Funde segmentos curtos no vizinho (mesmo tipo ou sem tipo), sem passar de $target * 1.3. */
    private static function merge_short(array $segments, int $min, int $target): array {
        $out = [];
        foreach ($segments as $s) {
            $prev = count($out) - 1;
            if ($prev >= 0
                && (mb_strlen($s['text']) < $min || mb_strlen($out[$prev]['text']) < $min)
                && mb_strlen($out[$prev]['text']) + mb_strlen($s['text']) + 1 <= $target * 1.3) {
                $out[$prev]['text'] .= ' ' . $s['text'];
                $out[$prev]['type'] = $out[$prev]['type'] ?? $s['type'];
                continue;
            }
            $out[] = $s;
        }
        return $out;
    }
}
