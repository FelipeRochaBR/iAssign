<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * diretor/Supervisao — visão pedagógica agregada (somente leitura) para o
 * Diretor Pedagógico e o Administrador.
 *
 * Filtros comuns (query string):
 *   dias      período em dias (7, 30, 90, 365; 0 = desde o início). Padrão 30.
 *   class_id  restringe aos alunos matriculados (ativos) nessa turma.
 *
 *   GET overview        professores e turmas (alunos, exercícios, taxa de acerto, última atividade)
 *                       + resumo dos estudantes independentes
 *   GET resumo          indicadores do período, comparados com o período anterior de mesmo tamanho
 *   GET evolucao        exercícios e taxa de acerto por semana (semanas=12)
 *   GET conteudos       desempenho por jogo/operação, categorias de erro e domínio BKT por conceito
 *   GET alunos_atencao  alunos com baixo desempenho, sem atividade recente ou que nunca praticaram
 *
 * O desempenho é calculado pelos alunos matriculados (game_results.class_id
 * nem sempre é preenchido pelos jogos).
 */
class Supervisao extends Auth_Controller {

    /** Taxa de acerto abaixo disto (com exercícios suficientes) = baixo desempenho. */
    const LOW_RATE      = 50;
    /** Mínimo de exercícios no período para avaliar a taxa de acerto. */
    const MIN_EXERCISES = 5;
    /** Dias sem praticar para considerar o aluno inativo. */
    const INACTIVE_DAYS = 14;
    /** p_know do BKT a partir do qual o conceito conta como dominado. */
    const MASTERY       = 0.95;

    public function __construct() {
        parent::__construct();
        $this->require_authentication_api(IFR_SUPERVISOR_ROLES);
    }

    // ─── Professores e turmas ───────────────────────────────────────────────

    public function overview() {
        [$since, $sinceBind] = $this->_since_clause('gr.created_at');

        $turmas = $this->db->query(
            "SELECT c.id, c.name, c.school_year, c.semester, c.grade_level, c.is_active,
                    p.full_name AS professor,
                    COUNT(DISTINCT e.student_id)                              AS alunos,
                    COUNT(gr.id)                                              AS exercicios,
                    SUM(gr.result = 'hit')                                    AS acertos,
                    COUNT(DISTINCT gr.student_id)                             AS alunos_ativos,
                    MAX(gr.created_at)                                        AS ultima_atividade
               FROM classes c
               JOIN users p           ON p.id = c.professor_id
          LEFT JOIN enrollments e     ON e.class_id = c.id AND e.is_active = 1
          LEFT JOIN game_results gr   ON gr.student_id = e.student_id {$since}
              GROUP BY c.id
              ORDER BY c.is_active DESC, c.school_year DESC, c.name",
            $sinceBind
        )->result_array();

        $professores = $this->db->query(
            "SELECT p.id, p.full_name, p.email, p.is_active,
                    (SELECT COUNT(*) FROM classes c WHERE c.professor_id = p.id AND c.is_active = 1) AS turmas,
                    COUNT(DISTINCT s.student_id) AS alunos,
                    COUNT(gr.id)                 AS exercicios,
                    SUM(gr.result = 'hit')       AS acertos,
                    MAX(gr.created_at)           AS ultima_atividade
               FROM users p
          LEFT JOIN (SELECT DISTINCT c.professor_id, e.student_id
                       FROM classes c
                       JOIN enrollments e ON e.class_id = c.id AND e.is_active = 1) s
                 ON s.professor_id = p.id
          LEFT JOIN game_results gr ON gr.student_id = s.student_id {$since}
              WHERE p.role = 'professor'
              GROUP BY p.id
              ORDER BY p.full_name",
            $sinceBind
        )->result_array();

        $independentes = $this->db->query(
            "SELECT COUNT(DISTINCT u.id) AS alunos,
                    COUNT(gr.id)          AS exercicios,
                    SUM(gr.result = 'hit') AS acertos
               FROM users u
          LEFT JOIN game_results gr ON gr.student_id = u.id {$since}
              WHERE u.role = 'student' AND u.modalidade_acesso = 'independente'",
            $sinceBind
        )->row_array();
        $independentes['ativos'] = (int) $this->db->where('role', 'student')
            ->where('modalidade_acesso', 'independente')->where('is_active', 1)->count_all_results('users');

        $this->send_json(true, 'Visão de supervisão carregada', [
            'dias'          => $this->_dias(),
            'professores'   => array_map([$this, '_with_rate'], $professores),
            'turmas'        => array_map([$this, '_with_rate'], $turmas),
            'independentes' => $this->_with_rate($independentes),
        ]);
    }

    // ─── Indicadores do período ─────────────────────────────────────────────

    public function resumo() {
        $dias = $this->_dias();
        [$scope, $scopeBind] = $this->_student_scope('gr.student_id');

        // Período atual e anterior (mesmo tamanho) numa só passada.
        if ($dias > 0) {
            $row = $this->db->query(
                "SELECT SUM(gr.created_at >= NOW() - INTERVAL ? DAY)                         AS ex,
                        SUM(gr.created_at >= NOW() - INTERVAL ? DAY AND gr.result = 'hit')   AS hits,
                        COUNT(DISTINCT IF(gr.created_at >= NOW() - INTERVAL ? DAY, gr.student_id, NULL)) AS ativos,
                        SUM(gr.created_at <  NOW() - INTERVAL ? DAY)                         AS ex_prev,
                        SUM(gr.created_at <  NOW() - INTERVAL ? DAY AND gr.result = 'hit')   AS hits_prev,
                        COUNT(DISTINCT IF(gr.created_at < NOW() - INTERVAL ? DAY, gr.student_id, NULL)) AS ativos_prev
                   FROM game_results gr
                  WHERE gr.created_at >= NOW() - INTERVAL ? DAY {$scope}",
                array_merge([$dias, $dias, $dias, $dias, $dias, $dias, 2 * $dias], $scopeBind)
            )->row_array();
        } else {
            $row = $this->db->query(
                "SELECT COUNT(*) AS ex, SUM(gr.result = 'hit') AS hits, COUNT(DISTINCT gr.student_id) AS ativos,
                        NULL AS ex_prev, NULL AS hits_prev, NULL AS ativos_prev
                   FROM game_results gr WHERE 1=1 {$scope}",
                $scopeBind
            )->row_array();
        }

        [$uScope, $uBind] = $this->_student_scope('u.id');
        $alunos = (int) $this->db->query(
            "SELECT COUNT(*) AS n FROM users u WHERE u.role = 'student' AND u.is_active = 1 {$uScope}", $uBind
        )->row()->n;

        $classId = $this->_class_id();
        if ($classId) {
            $turmas = 1;
            $professores = 1;
        } else {
            $turmas = (int) $this->db->where('is_active', 1)->count_all_results('classes');
            $professores = (int) $this->db->where('role', 'professor')->where('is_active', 1)->count_all_results('users');
        }

        $rate     = $this->_rate($row['hits'], $row['ex']);
        $ratePrev = $this->_rate($row['hits_prev'], $row['ex_prev']);

        $this->send_json(true, 'Resumo do período', [
            'dias'            => $dias,
            'alunos'          => $alunos,
            'alunos_ativos'   => (int) $row['ativos'],
            'alunos_ativos_prev' => $row['ativos_prev'] === null ? null : (int) $row['ativos_prev'],
            'professores'     => $professores,
            'turmas'          => $turmas,
            'exercicios'      => (int) $row['ex'],
            'exercicios_prev' => $row['ex_prev'] === null ? null : (int) $row['ex_prev'],
            'taxa_acerto'     => $rate,
            'taxa_acerto_prev'=> $ratePrev,
            'alunos_atencao'  => count($this->_attention_list()),
        ]);
    }

    // ─── Evolução semanal ───────────────────────────────────────────────────

    public function evolucao() {
        $semanas = max(4, min(52, (int) ($this->input->get('semanas') ?: 12)));
        [$scope, $scopeBind] = $this->_student_scope('gr.student_id');

        $rows = $this->db->query(
            "SELECT YEARWEEK(gr.created_at, 3) AS yw,
                    COUNT(*) AS exercicios, SUM(gr.result = 'hit') AS acertos,
                    COUNT(DISTINCT gr.student_id) AS alunos
               FROM game_results gr
              WHERE gr.created_at >= NOW() - INTERVAL ? WEEK {$scope}
              GROUP BY yw",
            array_merge([$semanas], $scopeBind)
        )->result_array();
        $byWeek = array_column($rows, null, 'yw');

        // Preenche semanas sem atividade para o gráfico não "pular" semanas.
        $out = [];
        $monday = new DateTime('monday this week');
        for ($i = $semanas - 1; $i >= 0; $i--) {
            $d  = (clone $monday)->modify("-{$i} week");
            $yw = $d->format('o') . $d->format('W');
            $r  = $byWeek[$yw] ?? ['exercicios' => 0, 'acertos' => 0, 'alunos' => 0];
            $out[] = [
                'semana'      => $d->format('Y-m-d'),
                'exercicios'  => (int) $r['exercicios'],
                'alunos'      => (int) $r['alunos'],
                'taxa_acerto' => $this->_rate($r['acertos'], $r['exercicios']),
            ];
        }
        $this->send_json(true, 'Evolução semanal', $out);
    }

    // ─── Conteúdos ──────────────────────────────────────────────────────────

    public function conteudos() {
        [$since, $sinceBind] = $this->_since_clause('gr.created_at');
        [$scope, $scopeBind] = $this->_student_scope('gr.student_id');
        $bind = array_merge($sinceBind, $scopeBind);

        $jogos = $this->db->query(
            "SELECT gr.game_name, COALESCE(gr.operator, '') AS operator,
                    COUNT(*) AS exercicios, SUM(gr.result = 'hit') AS acertos,
                    COUNT(DISTINCT gr.student_id) AS alunos,
                    ROUND(AVG(gr.time_spent)) AS tempo_medio
               FROM game_results gr
              WHERE 1=1 {$since} {$scope}
              GROUP BY gr.game_name, operator
              ORDER BY exercicios DESC",
            $bind
        )->result_array();
        foreach ($jogos as &$j) {
            $j['exercicios']  = (int) $j['exercicios'];
            $j['alunos']      = (int) $j['alunos'];
            $j['tempo_medio'] = $j['tempo_medio'] === null ? null : (int) $j['tempo_medio'];
            $j['taxa_acerto'] = $this->_rate($j['acertos'], $j['exercicios']);
            unset($j['acertos']);
        }
        unset($j);

        $erros = $this->db->query(
            "SELECT COALESCE(ep.error_category, 'procedural') AS categoria, COUNT(*) AS total
               FROM error_patterns ep
               JOIN game_results gr ON gr.id = ep.game_result_id
              WHERE 1=1 {$since} {$scope}
              GROUP BY categoria
              ORDER BY total DESC",
            $bind
        )->result_array();
        foreach ($erros as &$e) { $e['total'] = (int) $e['total']; }
        unset($e);

        // Domínio (BKT) — estado atual, independe do período.
        [$mScope, $mBind] = $this->_student_scope('m.student_id');
        $conceitos = $this->db->query(
            "SELECT n.id, n.label, n.level,
                    COUNT(DISTINCT m.student_id) AS alunos,
                    ROUND(AVG(m.p_know) * 100, 1) AS dominio_medio,
                    SUM(m.p_know >= ?) AS dominaram
               FROM bkt_student_mastery m
               JOIN knowledge_graph_nodes n ON n.id = m.concept_id
              WHERE 1=1 {$mScope}
              GROUP BY n.id
              ORDER BY dominio_medio ASC",
            array_merge([self::MASTERY], $mBind)
        )->result_array();
        foreach ($conceitos as &$c) {
            $c['alunos']        = (int) $c['alunos'];
            $c['dominaram']     = (int) $c['dominaram'];
            $c['dominio_medio'] = (float) $c['dominio_medio'];
        }
        unset($c);

        $this->send_json(true, 'Desempenho por conteúdo', [
            'jogos'     => $jogos,
            'erros'     => $erros,
            'conceitos' => $conceitos,
            'limiar_dominio' => self::MASTERY,
        ]);
    }

    // ─── Alunos que precisam de atenção ─────────────────────────────────────

    public function alunos_atencao() {
        $this->send_json(true, 'Alunos que precisam de atenção', [
            'criterios' => [
                'taxa_minima'     => self::LOW_RATE,
                'min_exercicios'  => self::MIN_EXERCISES,
                'dias_inatividade'=> self::INACTIVE_DAYS,
            ],
            'alunos' => $this->_attention_list(),
        ]);
    }

    /**
     * Alunos ativos (conta ativa) no escopo que se enquadram em pelo menos um critério:
     *  - baixo_desempenho: ≥ MIN_EXERCISES exercícios no período e taxa < LOW_RATE %
     *  - inativo:          praticou alguma vez, mas não nos últimos INACTIVE_DAYS dias
     *  - nunca_praticou:   conta com mais de INACTIVE_DAYS dias e nenhum exercício
     */
    private function _attention_list(): array {
        $dias = $this->_dias();
        [$uScope, $uBind] = $this->_student_scope('u.id');
        $periodCond = $dias > 0 ? 'gr.created_at >= NOW() - INTERVAL ? DAY' : '1=1';
        $periodBind = $dias > 0 ? [$dias, $dias] : [];

        $rows = $this->db->query(
            "SELECT u.id, u.full_name, u.modalidade_acesso, u.created_at,
                    SUM({$periodCond})                         AS ex_periodo,
                    SUM({$periodCond} AND gr.result = 'hit')   AS hits_periodo,
                    COUNT(gr.id)                               AS ex_total,
                    MAX(gr.created_at)                         AS ultima_atividade,
                    (SELECT GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ', ')
                       FROM enrollments e JOIN classes c ON c.id = e.class_id
                      WHERE e.student_id = u.id AND e.is_active = 1)           AS turmas,
                    (SELECT GROUP_CONCAT(DISTINCT p.full_name ORDER BY p.full_name SEPARATOR ', ')
                       FROM enrollments e JOIN classes c ON c.id = e.class_id JOIN users p ON p.id = c.professor_id
                      WHERE e.student_id = u.id AND e.is_active = 1)           AS professores
               FROM users u
          LEFT JOIN game_results gr ON gr.student_id = u.id
              WHERE u.role = 'student' AND u.is_active = 1 {$uScope}
              GROUP BY u.id",
            array_merge($periodBind, $uBind)
        )->result_array();

        $now = time();
        $inactiveSecs = self::INACTIVE_DAYS * 86400;
        $out = [];
        foreach ($rows as $r) {
            $ex   = (int) $r['ex_periodo'];
            $rate = $this->_rate($r['hits_periodo'], $ex);
            $last = $r['ultima_atividade'] ? strtotime($r['ultima_atividade']) : null;
            $motivos = [];

            if ($ex >= self::MIN_EXERCISES && $rate !== null && $rate < self::LOW_RATE) {
                $motivos[] = 'baixo_desempenho';
            }
            if ($last !== null && ($now - $last) > $inactiveSecs) {
                $motivos[] = 'inativo';
            }
            if ((int) $r['ex_total'] === 0 && ($now - strtotime($r['created_at'])) > $inactiveSecs) {
                $motivos[] = 'nunca_praticou';
            }
            if (!$motivos) continue;

            $out[] = [
                'id'               => (int) $r['id'],
                'full_name'        => $r['full_name'],
                'modalidade'       => $r['modalidade_acesso'],
                'turmas'           => $r['turmas'],
                'professores'      => $r['professores'],
                'exercicios'       => $ex,
                'taxa_acerto'      => $rate,
                'ultima_atividade' => $r['ultima_atividade'],
                'dias_sem_praticar'=> $last === null ? null : (int) floor(($now - $last) / 86400),
                'motivos'          => $motivos,
            ];
        }

        // Baixo desempenho primeiro, depois quem está há mais tempo sem praticar.
        usort($out, function ($a, $b) {
            $pa = in_array('baixo_desempenho', $a['motivos'], true) ? 0 : 1;
            $pb = in_array('baixo_desempenho', $b['motivos'], true) ? 0 : 1;
            if ($pa !== $pb) return $pa <=> $pb;
            return ($b['dias_sem_praticar'] ?? PHP_INT_MAX) <=> ($a['dias_sem_praticar'] ?? PHP_INT_MAX);
        });
        return $out;
    }

    // ─── Helpers ────────────────────────────────────────────────────────────

    private function _dias(): int {
        $d = $this->input->get('dias');
        if ($d === null || $d === '') return 30;
        return max(0, min(3650, (int) $d));
    }

    private function _class_id(): int {
        return max(0, (int) $this->input->get('class_id'));
    }

    /** "AND col >= NOW() - INTERVAL ? DAY" conforme o período (vazio quando dias=0). */
    private function _since_clause(string $col): array {
        $dias = $this->_dias();
        return $dias > 0 ? [" AND {$col} >= NOW() - INTERVAL ? DAY", [$dias]] : ['', []];
    }

    /** Restringe aos alunos matriculados na turma do filtro (vazio sem filtro). */
    private function _student_scope(string $col): array {
        $classId = $this->_class_id();
        if (!$classId) return ['', []];
        return [" AND {$col} IN (SELECT student_id FROM enrollments WHERE class_id = ? AND is_active = 1)", [$classId]];
    }

    private function _rate($hits, $total): ?float {
        return !empty($total) ? round(100 * (int) $hits / (int) $total, 1) : null;
    }

    private function _with_rate(array $row): array {
        foreach (['id', 'alunos', 'exercicios', 'acertos', 'turmas', 'is_active', 'ativos', 'alunos_ativos'] as $k) {
            if (array_key_exists($k, $row)) $row[$k] = (int) $row[$k];
        }
        $row['taxa_acerto'] = $this->_rate($row['acertos'] ?? 0, $row['exercicios'] ?? 0);
        return $row;
    }
}
