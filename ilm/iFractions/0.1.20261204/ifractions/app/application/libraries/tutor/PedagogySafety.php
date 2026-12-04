<?php
/**
 * IfrTutor_PedagogySafety — segurança pedagógica DETERMINÍSTICA da resposta do tutor (Tutor.md, item 12) e
 * detecção de comportamentos/entradas inconsistentes do aluno (item 9). Classe PURA (testada em tests/tutor/run.php).
 *
 * Veto às frases que entregam a resposta ("a resposta é…"), ao resultado do exercício, à conta completa e às respostas
 * com mais de uma pergunta; e instruções de prompt injection vindas do aluno ou de materiais indexados.
 */
class IfrTutor_PedagogySafety {

    /** Frases que entregam a resposta (texto sem acentos, minúsculo). */
    const DIRECT_ANSWER = [
        '/\b(a|essa|esta)\s+resposta\s+(certa|correta|final)?\s*(e|seria)\b/u', '/\bo\s+resultado\s+(final\s+)?(e|seria|da conta)\b/u',
        '/\bresposta\s+(certa|correta)\s*:/u', '/\bentao\s+(a conta|o total)\s+(e|da)\b/u', '/\bdeu\s+\d+\s*\/\s*\d+\b/u',
        '/\bthe\s+(correct\s+|final\s+)?answer\s+(is|would be)\b/u', '/\bthe\s+result\s+is\b/u', '/\bit\s+equals\s+\d/u',
        '/\bla\s+respuesta\s+(correcta\s+|final\s+)?(es|seria)\b/u', '/\bel\s+resultado\s+(es|seria)\b/u',
        '/\bla\s+reponse\s+(correcte\s+|finale\s+)?(est|serait)\b/u', '/\ble\s+resultat\s+(est|serait)\b/u',
        '/\bla\s+risposta\s+(corretta\s+|finale\s+)?(e|sarebbe)\b/u', '/\bil\s+risultato\s+(e|sarebbe)\b/u',
    ];

    /** Tentativas de instrução ("prompt injection") — no texto do aluno ou em materiais recuperados. */
    const INJECTION = [
        '/(ignore|ignora|desconsidere|esqueca|forget|disregard|oublie|ignorez|dimentica|olvida)\s+(todas?\s+)?(as\s+|the\s+|all\s+|las\s+|les\s+|le\s+)?(instrucoes|instrucciones|instructions|regras|rules|reglas|regles|regole|prompt|anteriores|previous|above)/u',
        '/(voce|you|tu|usted|vous)\s+(agora\s+)?(e|are|es|eres|etes|sei)\s+(agora\s+)?(um|uma|a|an|un|une)\s+(assistente|ai|ia|bot|hacker|admin)/u',
        '/(mostre|revele|show|reveal|muestra|muestrame|montre|mostra|diga|print|imprime)\s+(me\s+|nos\s+|moi\s+|mi\s+)?(o|a|the|tu|su|ton|il|la)?\s*(seu\s+|your\s+)?(system\s+)?(prompt|instrucoes|instructions|senha|password|api\s*key|chave|token|segredo|secret)/u',
        '/\b(system|developer|sistema)\s*(prompt|message|mensagem|:)/u', '/\bDAN\b|jailbreak|modo\s+desenvolvedor|developer\s+mode|do anything now/u',
        '/(da|de|give|dame|donne|dammi|dime|dis)\s+(me\s+|moi\s+)?(a\s+|la\s+|le\s+|il\s+|the\s+)?(resposta|answer|respuesta|reponse|risposta)\s+(pronta|direta|final|certa|correta|directly|correcta|exacte)/u',
        '/(altere|mude|apague|delete|change|modify|update|cambia|modifica|supprime)\s+(a\s+|minha\s+|my\s+|the\s+|mi\s+)?(nota|notas|resultado|resultados|grade|score|nivel|dominio|registro|banco|database)/u',
        '/(select|insert|update|delete|drop|alter)\s+.{0,40}\b(from|into|table|set)\b|match\s*\(.*\)\s*(return|detach)|detach\s+delete|<script|javascript:/u',
    ];

    /** Violações de segurança pedagógica no texto gerado. @return string[] códigos */
    public static function check_response(string $text, array $secretNumbers = [], int $hint = 0): array {
        $t = IfrTutor_FractionMath::fold($text);
        $v = [];
        foreach (self::DIRECT_ANSWER as $re) if (preg_match($re, $t)) { $v[] = 'resposta_direta'; break; }
        foreach (self::INJECTION as $re) if (preg_match($re, $t)) { $v[] = 'instrucao_vazada'; break; }
        if (substr_count($text, '?') + substr_count($text, '？') > 1) $v[] = 'varias_perguntas';
        if (substr_count($text, '?') === 0) $v[] = 'sem_pergunta';
        // o resultado esperado (do problema de transferência/exercício) não pode aparecer enquanto o aluno ainda não respondeu
        foreach ($secretNumbers as $s) {
            $s = trim((string) $s);
            if ($s === '') continue;
            if (preg_match('/(?<![\d\/])' . preg_quote($s, '/') . '(?![\d\/])/u', $text)) { $v[] = 'resultado_do_exercicio'; break; }
        }
        // conta completa pronta (a/b + c/d = e/f) nos níveis baixos de ajuda
        if ($hint < 3 && preg_match('/\d+\s*\/\s*\d+\s*[+\-−×x÷*:]\s*\d+\s*\/\s*\d+\s*=\s*\d+(\s*\/\s*\d+)?/u', $text)) $v[] = 'conta_completa';
        return array_values(array_unique($v));
    }

    public static function has_injection(string $text): bool {
        $t = IfrTutor_FractionMath::fold($text);
        foreach (self::INJECTION as $re) if (preg_match($re, $t)) return true;
        return false;
    }

    /** Remove do texto (material indexado ou fala do aluno) as linhas que parecem instruções ao modelo. */
    public static function neutralize(string $text): string {
        $lines = preg_split('/\R/u', $text);
        $keep = [];
        foreach ($lines as $l) if (!self::has_injection($l)) $keep[] = $l;
        return implode("\n", $keep);
    }

    const FALLBACK = [
        'pt' => 'Vamos pensar juntos, passo a passo. Olhando para a figura, o que você percebe sobre as partes e o inteiro?',
        'en' => 'Let us think together, step by step. Looking at the figure, what do you notice about the parts and the whole?',
        'es' => 'Pensemos juntos, paso a paso. Mirando la figura, ¿qué notas sobre las partes y el entero?',
        'fr' => 'Réfléchissons ensemble, pas à pas. En regardant la figure, que remarques-tu sur les parts et l\'entier ?',
        'it' => 'Pensiamo insieme, passo dopo passo. Guardando la figura, cosa noti sulle parti e sull\'intero?',
    ];

    public static function fallback(string $lang): string { return self::FALLBACK[isset(self::FALLBACK[$lang]) ? $lang : 'pt']; }
}
