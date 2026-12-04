<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Rag_text — processamento de texto do RAG (PHP puro, sem dependências):
 * normalização, tokenização, stopwords (pt/en/fr/es/it), radicalização leve
 * e expansão de consulta com sinónimos do domínio "frações".
 *
 * Usado na indexação (MaterialIndexer_service) e na recuperação
 * (MaterialRag_service) — os dois lados têm de tokenizar igual.
 */
class Rag_text {

    /** Palavras sem valor de busca nas 5 línguas da interface (já sem acentos). */
    const STOPWORDS = [
        // pt
        'a','o','as','os','um','uma','uns','umas','de','do','da','dos','das','em','no','na','nos','nas','por','para','pra',
        'com','sem','que','e','ou','se','ao','aos','como','mais','menos','muito','muita','ja','nao','sim','eu','tu','ele',
        'ela','nos','voce','voces','meu','minha','seu','sua','isso','isto','esse','essa','este','esta','aquele','aquela',
        'ser','estar','sao','esta','foi','era','tem','ter','ha','qual','quais','quando','onde','porque','porque','entao',
        'pode','posso','fazer','faco','sei','saber','quero','preciso','ajuda','dica','me','te','lhe','so','tambem',
        'explique','explica','explicar','entendi','entender','entendo','ajudar','ajude','duvida','pergunta','favor','gostaria','como','faco',
        // en
        'the','an','of','to','in','on','for','with','and','or','is','are','was','be','it','this','that','what','how',
        'why','do','does','can','i','you','me','my','your','not','no','yes','help','hint','please',
        // fr
        'le','la','les','un','une','des','du','et','ou','est','sont','pour','avec','dans','sur','je','tu','il','elle',
        'que','qui','quoi','comment','pourquoi','pas','ne','mon','ma','ton','ta','aide','indice',
        // es
        'el','los','las','unos','del','y','es','son','con','sin','por','para','yo','que','como','por','que','mi','tu',
        'ayuda','pista','cual',
        // it
        'il','lo','gli','le','uno','di','del','della','e','ed','che','come','perche','per','con','su','io','mio','mia',
        'aiuto','suggerimento','non',
    ];

    /**
     * Sinónimos/expansões do domínio (chaves e valores já normalizados).
     * Aproxima a pergunta da criança do vocabulário dos materiais.
     */
    const SYNONYMS = [
        'metade'      => ['meio', '1/2', 'half', 'moitie', 'mitad', 'meta'],
        'meio'        => ['metade', '1/2'],
        'half'        => ['metade', '1/2'],
        'terco'       => ['1/3', 'third', 'tiers', 'tercio', 'terzo'],
        'quarto'      => ['1/4', 'quarter', 'quart', 'cuarto'],
        'pizza'       => ['circulo', 'disco', 'fatia', 'pedaco', 'parte'],
        'fatia'       => ['parte', 'pedaco', 'pizza'],
        'pedaco'      => ['parte', 'fatia'],
        'bolo'        => ['inteiro', 'parte', 'fatia'],
        'cima'        => ['numerador'],
        'baixo'       => ['denominador'],
        'numerador'   => ['partes', 'tomadas'],
        'denominador' => ['partes', 'iguais', 'dividido'],
        'igual'       => ['equivalente', 'equivalencia'],
        'iguais'      => ['equivalente', 'equivalencia'],
        'equivalente' => ['equivalencia', 'simplificar', 'igual'],
        'simplificar' => ['simplificacao', 'irredutivel', 'equivalente', 'dividir'],
        'maior'       => ['comparar', 'comparacao'],
        'menor'       => ['comparar', 'comparacao'],
        'comparar'    => ['comparacao', 'maior', 'menor'],
        'somar'       => ['soma', 'adicao', 'adicionar', 'mais'],
        'soma'        => ['adicao', 'somar'],
        'mais'        => ['adicao', 'soma'],
        'subtrair'    => ['subtracao', 'diferenca', 'menos', 'tirar'],
        'menos'       => ['subtracao', 'diferenca'],
        'tirar'       => ['subtracao'],
        'misto'       => ['mista', 'inteiro', 'impropria'],
        'impropria'   => ['mista', 'maior', 'inteiro'],
        'reta'        => ['numerica', 'linha'],
        'barra'       => ['retangulo', 'tira', 'barras'],
    ];

    /** minúsculas, sem acentos, só letras/dígitos/“/”. */
    public static function normalize(string $text): string {
        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, [
            'á'=>'a','à'=>'a','â'=>'a','ã'=>'a','ä'=>'a','é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
            'í'=>'i','ì'=>'i','î'=>'i','ï'=>'i','ó'=>'o','ò'=>'o','ô'=>'o','õ'=>'o','ö'=>'o',
            'ú'=>'u','ù'=>'u','û'=>'u','ü'=>'u','ç'=>'c','ñ'=>'n','œ'=>'oe','æ'=>'ae',
        ]);
        // "3 / 4" → "3/4" (fração como um único token)
        $text = preg_replace('/(\d)\s*\/\s*(\d)/u', '$1/$2', $text);
        return preg_replace('/[^a-z0-9\/]+/u', ' ', $text);
    }

    /** Radicalização leve e conservadora (plurais e algumas terminações comuns). */
    public static function stem(string $t): string {
        if (strpos($t, '/') !== false || ctype_digit($t) || strlen($t) <= 3) return $t;
        foreach (['coes' => 'cao', 'oes' => 'ao', 'aes' => 'ao', 'ais' => 'al', 'eis' => 'el', 'res' => 'r', 'ns' => 'm'] as $suf => $rep) {
            if (strlen($t) > strlen($suf) + 2 && substr($t, -strlen($suf)) === $suf) {
                return substr($t, 0, -strlen($suf)) . $rep;
            }
        }
        if (substr($t, -1) === 's' && substr($t, -2) !== 'ss') return substr($t, 0, -1);
        return $t;
    }

    /** @return string[] tokens radicalizados, sem stopwords */
    public static function tokens(string $text): array {
        static $stop = null;
        if ($stop === null) $stop = array_flip(self::STOPWORDS);
        $out = [];
        foreach (preg_split('/\s+/', trim(self::normalize($text))) as $w) {
            if ($w === '' || isset($stop[$w])) continue;
            if (strlen($w) < 2 && !ctype_digit($w)) continue;
            $out[] = self::stem($w);
        }
        return $out;
    }

    /**
     * Tokens da consulta com pesos: termos originais = 1.0, sinónimos = 0.5.
     * @return array<string, float>
     */
    public static function query_terms(string $query): array {
        $terms = [];
        foreach (preg_split('/\s+/', trim(self::normalize($query))) as $w) {
            if ($w === '') continue;
            foreach (self::tokens($w) as $t) {
                $terms[$t] = max($terms[$t] ?? 0, 1.0);
            }
            foreach (self::SYNONYMS[$w] ?? self::SYNONYMS[self::stem($w)] ?? [] as $syn) {
                foreach (self::tokens($syn) as $t) {
                    $terms[$t] = max($terms[$t] ?? 0, 0.5);
                }
            }
        }
        return $terms;
    }
}
