<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * DashboardStats_service — números do dashboard, para UM aluno ou para um grupo de alunos
 * (turma, todas as turmas do professor). Mesma regra para os dois, de modo que o dashboard
 * do estudante (student/stats) e o do professor (api/graph_kt/dashboard) nunca divirjam.
 *
 *   total_attempts / total_hits / total_wrong / total_timeouts / total_errors
 *   evolucao_periodos   diario | semanal | mensal | trimestral | anual — por período:
 *                       exercícios e acertos somados e o domínio médio MEDIDO (BKT) ao fim
 *                       do período. Num grupo, o domínio é a média dos alunos com domínio
 *                       medido até então (cada aluno: média dos seus conceitos praticados).
 */
class DashboardStats_service {

    const MONTHS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    private $CI;

    public function __construct() {
        $this->CI =& get_instance();
    }

    /** @param int[] $studentIds */
    public function stats_for(array $studentIds): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds))));
        $total = $hits = $timeouts = 0;
        $days = [];
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $row = $this->CI->db->query(
                "SELECT COUNT(*) AS total_attempts, SUM(result = 'hit') AS total_hits, SUM(result = 'timeout') AS total_timeouts
                   FROM game_results WHERE student_id IN ($ph)",
                $ids
            )->row_array();
            $total = (int) ($row['total_attempts'] ?? 0);
            $hits = (int) ($row['total_hits'] ?? 0);
            $timeouts = (int) ($row['total_timeouts'] ?? 0);
            $days = $this->_evolution($ids);
        }
        return [
            'total_attempts' => $total,
            'total_hits'     => $hits,
            'total_errors'   => $total - $hits,            // inclui tempo esgotado
            'total_wrong'    => $total - $hits - $timeouts, // só respostas erradas
            'total_timeouts' => $timeouts,
            'evolucao'       => array_slice($days, -14),
            'evolucao_periodos' => [
                'diario'     => array_slice($this->_group($days, 'diario'), -14),
                'semanal'    => array_slice($this->_group($days, 'semanal'), -12),
                'mensal'     => array_slice($this->_group($days, 'mensal'), -12),
                'trimestral' => array_slice($this->_group($days, 'trimestral'), -8),
                'anual'      => $this->_group($days, 'anual'),
            ],
        ];
    }

    /** Todos os dias com atividade: exercícios, acertos e domínio médio ao fim do dia. */
    private function _evolution(array $ids): array {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $days = [];
        $rows = $this->CI->db->query(
            "SELECT DATE(created_at) AS dia, COUNT(*) AS exercicios, SUM(result = 'hit') AS acertos
               FROM game_results WHERE student_id IN ($ph)
              GROUP BY DATE(created_at) ORDER BY dia",
            $ids
        )->result_array();
        foreach ($rows as $r) {
            $days[$r['dia']] = ['dia' => $r['dia'], 'exercicios' => (int) $r['exercicios'], 'acertos' => (int) $r['acertos'], 'dominio_medio' => null];
        }

        // Domínio medido ao fim de cada dia, por aluno: média do último P(L) de cada conceito já praticado
        $hist = $this->CI->db->query(
            "SELECT student_id, concept_id, p_know_after, DATE(created_at) AS dia
               FROM bkt_mastery_history WHERE student_id IN ($ph) ORDER BY created_at, id",
            $ids
        )->result_array();
        $last = [];
        $endOfDay = [];
        foreach ($hist as $h) {
            $sid = (int) $h['student_id'];
            $last[$sid][(int) $h['concept_id']] = (float) $h['p_know_after'];
            $endOfDay[$sid][$h['dia']] = array_sum($last[$sid]) / count($last[$sid]);
        }
        $running = []; // aluno => domínio médio mais recente
        foreach ($days as $dia => &$d) {
            foreach ($endOfDay as $sid => $byDay) {
                if (isset($byDay[$dia])) $running[$sid] = $byDay[$dia];
            }
            $d['dominio_medio'] = $running ? round(array_sum($running) / count($running), 3) : null;
        }
        unset($d);
        return array_values($days);
    }

    /** Agrupa os dias com atividade em períodos (fim do período = último dia com atividade nele). */
    private function _group(array $days, string $period): array {
        $out = [];
        foreach ($days as $d) {
            $t = strtotime($d['dia']);
            $y = (int) date('Y', $t); $m = (int) date('n', $t);
            switch ($period) {
                case 'semanal':
                    $start = strtotime('monday this week', $t);
                    $key = date('o-\WW', $t);
                    $label = 'sem. ' . date('d/m', $start);
                    $from = date('Y-m-d', $start); $to = date('Y-m-d', strtotime('+6 days', $start));
                    break;
                case 'mensal':
                    $key = sprintf('%d-%02d', $y, $m);
                    $label = self::MONTHS[$m - 1] . '/' . date('y', $t);
                    $from = date('Y-m-01', $t); $to = date('Y-m-t', $t);
                    break;
                case 'trimestral':
                    $q = intdiv($m - 1, 3) + 1;
                    $key = "$y-T$q";
                    $label = "{$q}º tri/" . date('y', $t);
                    $from = sprintf('%d-%02d-01', $y, ($q - 1) * 3 + 1);
                    $to = date('Y-m-t', strtotime(sprintf('%d-%02d-01', $y, $q * 3)));
                    break;
                case 'anual':
                    $key = (string) $y; $label = (string) $y;
                    $from = "$y-01-01"; $to = "$y-12-31";
                    break;
                default: // diário
                    $key = $d['dia']; $label = date('d/m', $t);
                    $from = $to = $d['dia'];
            }
            if (!isset($out[$key])) {
                $out[$key] = ['chave' => $key, 'rotulo' => $label, 'inicio' => $from, 'fim' => $to,
                              'dias_ativos' => 0, 'exercicios' => 0, 'acertos' => 0, 'dominio_medio' => null];
            }
            $out[$key]['dias_ativos']++;
            $out[$key]['exercicios'] += $d['exercicios'];
            $out[$key]['acertos'] += $d['acertos'];
            if ($d['dominio_medio'] !== null) $out[$key]['dominio_medio'] = $d['dominio_medio'];
        }
        return array_values($out);
    }
}
