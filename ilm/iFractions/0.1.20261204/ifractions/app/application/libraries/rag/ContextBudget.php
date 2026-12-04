<?php
/**
 * ContextBudget — orçamento de tokens do contexto do LLM (PHP puro; testável).
 *
 * O Llama 3.2 3B roda com janela de 4096 tokens (prompt + histórico + resposta). Sem controle, o histórico
 * e os excertos do RAG empurram o prompt pedagógico para fora. Este orçamento garante que só entra o que
 * cabe, na ordem de prioridade:
 *
 *   sistema pedagógico (papel, regras, aluno, estratégia)  >  última fala do aluno  >  excertos do RAG  >  histórico antigo
 *
 * - excertos: os mais relevantes primeiro; o que não cabe é encurtado e, depois, descartado;
 * - histórico: as últimas N falas ficam literais; as antigas viram um resumo de 1–2 linhas.
 */
class ContextBudget {

    const SAFETY_MARGIN = 120;       // folga para o lembrete do turno e a estimativa imprecisa
    const KEEP_LAST_MESSAGES = 4;    // falas recentes mantidas literais
    const MIN_EXCERPT_TOKENS = 60;   // excerto menor que isto não vale a pena

    /** ~4 caracteres por token (português/inglês); suficiente para orçar. */
    public static function estimate(string $text): int {
        return (int) ceil(mb_strlen($text) / 4);
    }

    /** @param array<int,array{role:string,content:string}> $messages */
    public static function estimate_messages(array $messages): int {
        $n = 0;
        foreach ($messages as $m) $n += self::estimate((string) ($m['content'] ?? '')) + 4;
        return $n;
    }

    /**
     * Histórico dentro do orçamento: últimas falas literais + resumo das antigas.
     * @return array<int,array{role:string,content:string}>
     */
    public static function trim_history(array $messages, int $maxTokens): array {
        $messages = array_values($messages);
        if (self::estimate_messages($messages) <= $maxTokens) return $messages;
        $keep = array_slice($messages, -self::KEEP_LAST_MESSAGES);
        $old  = array_slice($messages, 0, max(0, count($messages) - self::KEEP_LAST_MESSAGES));
        if ($old) {
            $said = [];
            foreach ($old as $m) {
                if ($m['role'] === 'user') $said[] = '«' . mb_substr(trim((string) $m['content']), 0, 70) . '»';
            }
            $summary = '[Resumo da conversa até aqui: o aluno disse ' . implode(', ', array_slice($said, -3)) . '; o tutor foi conduzindo com perguntas.]';
            // a primeira fala precisa ser do aluno: cola o resumo na primeira fala mantida, se for dele
            if ($keep && $keep[0]['role'] === 'user') $keep[0]['content'] = $summary . "\n" . $keep[0]['content'];
        }
        // ainda não cabe: encurta falas longas (da mais antiga mantida para a mais nova), preservando a última
        $i = 0;
        while (self::estimate_messages($keep) > $maxTokens && $i < count($keep) - 1) {
            $keep[$i]['content'] = mb_substr((string) $keep[$i]['content'], 0, 240);
            $i++;
        }
        return $keep;
    }

    /**
     * Excertos que cabem em $maxTokens (ordem de relevância preservada; o último pode ser encurtado).
     * @param string[] $knowledge
     * @return string[]
     */
    public static function fit_knowledge(array $knowledge, int $maxTokens): array {
        $out = []; $used = 0;
        foreach ($knowledge as $k) {
            $t = self::estimate($k) + 6;
            if ($used + $t <= $maxTokens) { $out[] = $k; $used += $t; continue; }
            $left = $maxTokens - $used - 6;
            if ($left >= self::MIN_EXCERPT_TOKENS) { $out[] = mb_substr($k, 0, $left * 4) . '…'; }
            break;
        }
        return $out;
    }

    /**
     * Plano do contexto.
     * @param int $numCtx janela do modelo; $numPredict tokens reservados para a resposta
     * @param int $systemTokens sistema pedagógico JÁ montado, SEM os excertos do RAG
     * @return array{knowledge:string[],messages:array,report:array}
     */
    public static function plan(int $numCtx, int $numPredict, int $systemTokens, array $messages, array $knowledge): array {
        $available = $numCtx - $numPredict - self::SAFETY_MARGIN - $systemTokens;
        $last = $messages ? [end($messages)] : [];
        $lastTokens = self::estimate_messages($last);
        $available = max(0, $available - $lastTokens);

        // excertos: até 55 % do que sobra; o histórico antigo fica com o resto (mínimo para 2 falas)
        $knowledgeCap = (int) floor($available * 0.55);
        $fittedK = self::fit_knowledge($knowledge, $knowledgeCap);
        $kTokens = array_sum(array_map(function ($k) { return self::estimate($k) + 6; }, $fittedK));
        $historyCap = max($lastTokens + 80, $available - $kTokens + $lastTokens);
        $fittedM = self::trim_history($messages, $historyCap);

        return ['knowledge' => $fittedK, 'messages' => $fittedM, 'report' => [
            'num_ctx' => $numCtx, 'reserved_answer' => $numPredict, 'system' => $systemTokens,
            'knowledge' => $kTokens, 'history' => self::estimate_messages($fittedM),
            'dropped_excerpts' => count($knowledge) - count($fittedK),
            'trimmed_history' => count($messages) - count($fittedM),
            'fits' => ($systemTokens + $kTokens + self::estimate_messages($fittedM) + $numPredict) <= $numCtx,
        ]];
    }
}
