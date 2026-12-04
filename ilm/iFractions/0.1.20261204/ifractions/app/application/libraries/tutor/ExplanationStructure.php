<?php
/**
 * IfrTutor_ExplanationStructure — estrutura obrigatória de explicação do Tutor IA (9 etapas).
 *
 *   1 Identificação do conceito      2 Conhecimentos prévios        3 Explicação (materiais da disciplina)
 *   4 Exemplo orientado (com figura) 5 Participação do aluno        6 Análise da resposta
 *   7 Consolidação                   8 Avaliação da aprendizagem    9 Gerar novos exercícios
 *
 * A abertura entrega as etapas 1-4 e termina na pergunta da etapa 5. Depois de cada resposta, a etapa em curso
 * vem do plano dialógico (IfrTutor_DialoguePlan). Classe PURA (sem banco): testável e reutilizável no front (campo `etapa`).
 */
class IfrTutor_ExplanationStructure {

    const COUNT = 9;

    const NAMES = [
        1 => ['pt' => 'Conceito', 'en' => 'Concept', 'es' => 'Concepto', 'fr' => 'Concept', 'it' => 'Concetto'],
        2 => ['pt' => 'Conhecimentos prévios', 'en' => 'Prior knowledge', 'es' => 'Conocimientos previos', 'fr' => 'Prérequis', 'it' => 'Conoscenze pregresse'],
        3 => ['pt' => 'Explicação', 'en' => 'Explanation', 'es' => 'Explicación', 'fr' => 'Explication', 'it' => 'Spiegazione'],
        4 => ['pt' => 'Exemplo orientado', 'en' => 'Guided example', 'es' => 'Ejemplo guiado', 'fr' => 'Exemple guidé', 'it' => 'Esempio guidato'],
        5 => ['pt' => 'Sua vez', 'en' => 'Your turn', 'es' => 'Tu turno', 'fr' => 'À toi', 'it' => 'Tocca a te'],
        6 => ['pt' => 'Análise da resposta', 'en' => 'Answer analysis', 'es' => 'Análisis de la respuesta', 'fr' => 'Analyse de la réponse', 'it' => 'Analisi della risposta'],
        7 => ['pt' => 'Consolidação', 'en' => 'Consolidation', 'es' => 'Consolidación', 'fr' => 'Consolidation', 'it' => 'Consolidamento'],
        8 => ['pt' => 'Avaliação', 'en' => 'Assessment', 'es' => 'Evaluación', 'fr' => 'Évaluation', 'it' => 'Valutazione'],
        9 => ['pt' => 'Novos exercícios', 'en' => 'New exercises', 'es' => 'Nuevos ejercicios', 'fr' => 'Nouveaux exercices', 'it' => 'Nuovi esercizi'],
    ];

    /** Tipo de exercício (FractionMath::kind_for_concept) → nome do conceito para a ETAPA 1. */
    const CONCEPT_NAMES = [
        'soma' => 'adição de frações', 'subtracao' => 'subtração de frações', 'equivalencia' => 'equivalência de frações',
        'multiplicacao' => 'multiplicação de frações', 'divisao' => 'divisão de frações', 'mista' => 'frações mistas',
        'plano' => 'frações no plano (plano cartesiano)', 'comparacao' => 'comparação de frações', 'mmc' => 'mínimo múltiplo comum (denominadores)',
        'porcentagem' => 'fração e porcentagem', 'unitaria' => 'fração unitária', 'propria' => 'frações próprias, impróprias e aparentes',
        'partes' => 'partes de um inteiro', 'conceito' => 'ideia de fração (partes iguais de um inteiro)',
    ];

    public static function concept_name(string $kind): string { return self::CONCEPT_NAMES[$kind] ?? self::CONCEPT_NAMES['conceito']; }

    /**
     * Etapa (1-9) em curso a partir do plano dialógico.
     * Abertura → 5 (as etapas 1-4 vêm juntas e terminam na pergunta). Depois: aplicação=6 (análise), justificativa=7,
     * transferência/verificação=8, encerramento=9.
     */
    public static function etapa(string $planStage, bool $opening, bool $overcome = false): int {
        if ($overcome) return 9;
        if ($opening) return 5;
        switch ($planStage) {
            case 'diagnostico': case 'confronto': case 'ensino': case 'aplicacao': return 6;
            case 'justificativa': return 7;
            case 'transferencia': case 'verificacao': return 8;
            case 'encerramento': return 9;
        }
        return 5;
    }

    /** Lista das etapas para o front-end. */
    public static function listing(string $language): array {
        $out = [];
        for ($i = 1; $i <= self::COUNT; $i++) $out[] = ['n' => $i, 'name' => self::NAMES[$i][$language] ?? self::NAMES[$i]['pt']];
        return $out;
    }

    /**
     * Bloco do prompt com a estrutura e o que fazer NESTE turno.
     * @param array $o ['kind'=>string, 'prereq'=>string[] (rótulos frágeis), 'figure_caption'=>?string, 'understanding'=>?string]
     */
    public static function prompt_block(int $etapa, bool $opening, array $o): string {
        $l = [];
        $l[] = '=== ESTRUTURA OBRIGATÓRIA DA EXPLICAÇÃO (9 etapas) ===';
        $l[] = '1 Identificar o conceito · 2 Conhecimentos prévios · 3 Explicar o significado e a regra (com base no CONHECIMENTO DE APOIO, sem citá-lo) · 4 Exemplo orientado diferente do exercício, com figura · 5 Pergunta para o aluno aplicar · 6 Analisar a resposta e os erros · 7 Pedir que explique com as próprias palavras · 8 Avaliar a compreensão · 9 Parabenizar e sugerir um novo exercício.';
        if ($opening) {
            $l[] = '- ESTE TURNO É A ABERTURA: cumpra as etapas 1 a 4 em texto curto e termine com a pergunta da etapa 5. Use no máximo 8 frases curtas, em 4 blocos rotulados:';
            $l[] = '  "Conceito:" diga em uma frase que o exercício trata de ' . self::concept_name($o['kind'] ?? 'conceito') . '.';
            $prereq = !empty($o['prereq']) ? implode('; ', $o['prereq']) : 'ideia de partes iguais de um inteiro, numerador e denominador';
            $l[] = '  "Antes de começar:" cite os conhecimentos prévios necessários (' . $prereq . ').';
            $l[] = '  "Explicação:" o significado da operação e a regra, em linguagem simples, com suas palavras (use o CONHECIMENTO DE APOIO).';
            $l[] = '  "Exemplo:" ' . (!empty($o['figure_caption']) ? 'descreva passo a passo o exemplo da FIGURA ao lado (' . $o['figure_caption'] . '), que NÃO é o exercício do aluno; peça que ele acompanhe o desenho.' : 'um exemplo com números DIFERENTES do exercício do aluno, em passos, usando pizza, barra ou círculo.');
            $l[] = '  Termine com UMA pergunta curta para o aluno aplicar o que viu num caso parecido (não é a resposta do exercício dele).';
        } else {
            switch ($etapa) {
                case 6:
                    $l[] = '- ETAPA 6 – ANÁLISE DA RESPOSTA: diga se a resposta está certa, errada ou parcialmente certa e identifique o TIPO de dificuldade (conceitual: não entendeu a ideia; procedimental: errou o passo/conta). Se errou, explique de novo o conceito em um exemplo simples (outra representação) e faça UMA pergunta. Se acertou, reconheça e passe à etapa 7 na próxima pergunta.';
                    break;
                case 7:
                    $l[] = '- ETAPA 7 – CONSOLIDAÇÃO: peça que o aluno explique, com as próprias palavras, COMO resolveu e POR QUÊ funciona. Acertar não basta: ele precisa justificar.';
                    break;
                case 8:
                    $l[] = '- ETAPA 8 – AVALIAÇÃO: verifique, com um problema novo ou uma conferência, se o aluno compreendeu de fato; se não, volte e explique de outro modo.';
                    break;
                case 9:
                    $l[] = '- ETAPA 9: parabenize e convide o aluno a gerar um novo exercício de aprendizagem. Sem nova pergunta de ensino.';
                    break;
                default:
                    $l[] = '- ETAPA 5 – PARTICIPAÇÃO: faça UMA pergunta para o aluno aplicar o que aprendeu.';
            }
        }
        $l[] = '- Você é mediador da aprendizagem, não solucionador: nunca entregue a resposta final do exercício; uma pergunta por vez; aguarde a resposta do aluno.';
        return implode("\n", $l);
    }
}
