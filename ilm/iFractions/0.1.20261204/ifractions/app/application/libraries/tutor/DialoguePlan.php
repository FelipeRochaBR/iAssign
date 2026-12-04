<?php
/**
 * IfrTutor_DialoguePlan — planejamento dialógico e objetivo de cada turno (Tutor.md, itens 3 e 10).
 *
 * Máquina de estados: diagnostico → confronto → ensino → aplicacao → justificativa → transferencia → verificacao → encerramento.
 * Cada turno tem um objetivo cognitivo (observar, interpretar, relacionar, prever, justificar, generalizar, transferir, verificar),
 * o motivo da escolha é registrado, o tutor sabe quantas etapas faltam e não circula para sempre: depois de MAX_TURNS o plano
 * encerra e indica o professor. Classe PURA (testada em tests/tutor/run.php).
 */
class IfrTutor_DialoguePlan {

    const STAGES = ['diagnostico', 'confronto', 'ensino', 'aplicacao', 'justificativa', 'transferencia', 'verificacao', 'encerramento'];
    const MAX_TURNS = 16;          // depois disso: encerra com recomendação, sem dar o conceito como dominado
    const MAX_STAGE_FAILS = 3;     // respostas insuficientes seguidas na mesma etapa → recua uma etapa e simplifica

    const GOALS = [
        'diagnostico'   => ['cognitivo' => 'observar',     'objetivo' => 'Descobrir a CAUSA do erro com UMA pergunta discriminativa; não ensine ainda. Se um pré-requisito estiver fraco, comece por ele.'],
        'confronto'     => ['cognitivo' => 'interpretar',  'objetivo' => 'Levar o aluno a confrontar a própria resposta com a figura ou com um contraexemplo, e perceber a inconsistência.'],
        'ensino'        => ['cognitivo' => 'relacionar',   'objetivo' => 'Relacionar partes e inteiro com o EXEMPLO RESOLVIDO fornecido (números diferentes dos do exercício), em linguagem simples.'],
        'aplicacao'     => ['cognitivo' => 'prever',       'objetivo' => 'Pedir que o aluno preveja ou resolva um passo parecido, sem dar a conta pronta.'],
        'justificativa' => ['cognitivo' => 'justificar',   'objetivo' => 'Pedir que o aluno explique, com as próprias palavras, POR QUE o procedimento funciona.'],
        'transferencia' => ['cognitivo' => 'transferir',   'objetivo' => 'Propor o problema NOVO fornecido, com outros números e outra representação, sem pista.'],
        'verificacao'   => ['cognitivo' => 'verificar',    'objetivo' => 'Pedir ao aluno que confira a própria resposta e a compare com a figura ou um contraexemplo.'],
        'encerramento'  => ['cognitivo' => 'generalizar',  'objetivo' => 'Resumir o que o aluno aprendeu e convidá-lo a tentar de novo no jogo; sem nova pergunta de ensino.'],
    ];

    public static function objective(string $stage): array { return self::GOALS[isset(self::GOALS[$stage]) ? $stage : 'diagnostico']; }

    public static function index(string $stage): int { $i = array_search($stage, self::STAGES, true); return $i === false ? 0 : $i; }

    /** Quantas etapas ainda faltam até o encerramento. */
    public static function remaining(string $stage): int { return count(self::STAGES) - 1 - self::index($stage); }

    /**
     * Próxima etapa depois da resposta do aluno.
     * @param string $understanding 'total'|'parcial'|'insuficiente'|null (null = ainda não houve resposta avaliada)
     * @param int $fails insuficientes seguidas na etapa atual (antes desta resposta)
     * @param bool $transferOk o problema de transferência foi verificado numericamente
     * @param int $turns turnos já usados na conversa
     * @return array{stage:string,fails:int,reason:string}
     */
    public static function next(string $stage, ?string $understanding, int $fails, bool $transferOk, int $turns): array {
        if ($turns >= self::MAX_TURNS && $stage !== 'encerramento') return ['stage' => 'encerramento', 'fails' => 0, 'reason' => 'limite de turnos: encerrar sem dar o conceito como dominado'];
        if ($stage === 'encerramento') return ['stage' => 'encerramento', 'fails' => 0, 'reason' => 'plano concluído'];
        if ($understanding === null) return ['stage' => $stage, 'fails' => $fails, 'reason' => 'abertura da etapa'];

        $i = self::index($stage);
        if ($understanding === 'insuficiente') {
            $fails++;
            if ($fails >= self::MAX_STAGE_FAILS && $i > 1) return ['stage' => self::STAGES[max(1, $i - 1)], 'fails' => 0, 'reason' => 'três tentativas insuficientes: recuar e simplificar'];
            return ['stage' => $stage, 'fails' => $fails, 'reason' => 'resposta insuficiente: repetir o objetivo com mais apoio'];
        }
        switch ($stage) {
            case 'diagnostico':   return ['stage' => 'confronto', 'fails' => 0, 'reason' => 'diagnóstico respondido'];
            case 'confronto':     return ['stage' => $understanding === 'total' ? 'aplicacao' : 'ensino', 'fails' => 0, 'reason' => $understanding === 'total' ? 'confronto resolvido sozinho' : 'precisa do exemplo resolvido'];
            case 'ensino':        return ['stage' => 'aplicacao', 'fails' => 0, 'reason' => 'exemplo compreendido'];
            case 'aplicacao':     return ['stage' => $understanding === 'total' ? 'justificativa' : 'aplicacao', 'fails' => $understanding === 'total' ? 0 : $fails, 'reason' => $understanding === 'total' ? 'aplicou corretamente' : 'acerto parcial: mais um passo'];
            case 'justificativa': return ['stage' => $understanding === 'total' ? 'transferencia' : 'justificativa', 'fails' => $understanding === 'total' ? 0 : $fails, 'reason' => $understanding === 'total' ? 'justificou com as próprias palavras' : 'falta a justificativa'];
            case 'transferencia': return ['stage' => $transferOk ? 'verificacao' : 'transferencia', 'fails' => $transferOk ? 0 : $fails, 'reason' => $transferOk ? 'transferência verificada pela conta' : 'transferência ainda não confirmada'];
            case 'verificacao':   return ['stage' => ($understanding === 'total' && $transferOk) ? 'encerramento' : 'verificacao', 'fails' => 0, 'reason' => 'conferência'];
        }
        return ['stage' => $stage, 'fails' => $fails, 'reason' => 'sem mudança'];
    }

    /** O conceito só é dado como dominado com transferência verificada pela conta (não por acertos "de estilo"). */
    public static function mastery_allowed(string $stage, bool $transferOk, int $streak, int $needStreak = 2): bool {
        return $transferOk && $streak >= $needStreak && self::index($stage) >= self::index('verificacao');
    }
}
