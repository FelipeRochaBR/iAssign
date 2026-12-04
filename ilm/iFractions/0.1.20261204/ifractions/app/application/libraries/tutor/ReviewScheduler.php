<?php
/**
 * IfrTutor_ReviewScheduler — revisões distribuídas no tempo (Tutor.md, item 6 e prioridade 8).
 *
 * Um erro "superado" não é definitivo: depois de 1, 3, 7 e 21 dias o conceito volta como REVISÃO. Se, na revisão, o aluno erra
 * no jogo (ou não transfere), o erro volta a "pendente"; se acerta, o intervalo avança (estabilidade 24 h, 1 semana, 3 semanas).
 * Classe PURA (testada em tests/tutor/run.php).
 */
class IfrTutor_ReviewScheduler {

    const INTERVALS_DAYS = [1, 3, 7, 21];

    /** @return string[] datas (Y-m-d H:i:s) das revisões a partir de um instante. */
    public static function schedule(int $fromTs): array {
        return array_map(function ($d) use ($fromTs) { return date('Y-m-d H:i:s', $fromTs + $d * 86400); }, self::INTERVALS_DAYS);
    }

    /** Próximo degrau (0..3) depois de uma revisão; null = fim da sequência (conceito estável). */
    public static function next_step(int $step, bool $passed): ?int {
        if (!$passed) return 0;                         // falhou: recomeça a sequência
        return $step + 1 < count(self::INTERVALS_DAYS) ? $step + 1 : null;
    }

    /** Quando é a próxima revisão depois de passar no degrau $step. */
    public static function due_after(int $step, int $nowTs): ?string {
        $n = self::next_step($step, true);
        return $n === null ? null : date('Y-m-d H:i:s', $nowTs + self::INTERVALS_DAYS[$n] * 86400);
    }

    public static function label(int $step): string {
        return ['24 horas', '3 dias', '1 semana', '3 semanas'][max(0, min(3, $step))];
    }
}
