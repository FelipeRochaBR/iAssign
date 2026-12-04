<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * GraphKt_service — Graph Knowledge Tracing sobre o BKT.
 *
 * Princípio: acertar uma questão avançada NÃO significa dominar os seus
 * pré-requisitos. Por isso há duas grandezas separadas e nunca misturadas:
 *
 *   domínio     P(L) do BKT clássico (Bkt_service), só de respostas diretas no
 *               próprio conceito. É o único valor que pode marcar "dominado".
 *               Este serviço nunca grava nada em bkt_student_mastery.
 *
 *   estimativa  indício sobre conceitos ligados, calculado sob demanda a partir
 *               do histórico, por um modelo bayesiano explícito de pré-requisito
 *               ("noisy-AND", tipo DINA): se o aluno NÃO domina o pré-requisito A
 *               de C, com probabilidade w (peso da aresta, produto no caminho)
 *               ele só acerta C por chute (G_C); caso contrário responde como
 *               quem domina A.
 *                  P(acerto | A)  = P1 = P(L_C)(1−S_C) + (1−P(L_C))G_C
 *                  P(acerto | ¬A) = P0 = w·G_C + (1−w)·P1
 *               Cada resposta em C atualiza P(A) pelo Teorema de Bayes, com
 *               verossimilhança temperada (a k-ésima resposta vinda do mesmo
 *               conceito pesa 1/k — respostas repetidas não são independentes),
 *               limitada a [ESTIMATE_FLOOR, ESTIMATE_CAP]: o grafo sozinho nunca
 *               leva um conceito a "dominado".
 *
 * Validação (validate): reprocessa todo o histórico e compara, nas respostas
 * reais, o erro de previsão (Brier e log-loss) do BKT puro com o do Graph KT
 * (BKT que, na primeira resposta de um conceito, parte da estimativa do grafo
 * em vez do prior fixo). A estimativa só passa a influenciar previsões,
 * bloqueios e recomendações quando o modelo está VALIDADO (amostra mínima e
 * erro menor que o do BKT puro). Senão, é mostrada apenas como indício.
 */
class GraphKt_service {

    const MASTERED = 0.95;   // = Neo4jKnowledgeGraph_service::MASTERY_THRESHOLD
    const READY    = 0.6;    // = Bkt_service::LOCK_THRESHOLD
    const GAP      = 0.4;    // lacuna

    const MAX_DEPTH      = 4;
    const ESTIMATE_CAP   = 0.85;
    const ESTIMATE_FLOOR = 0.05;

    /** Validação: nº mínimo de respostas afetadas pelo grafo para aceitar o modelo. */
    const MIN_VALIDATION = 30;
    const VALIDATION_TTL = 600; // s de cache em application/cache

    const TARGET_P = 0.7;    // teste adaptativo: P(acerto) ideal

    const OPERATOR_LABELS = [
        'plus' => 'Adição', 'minus' => 'Subtração', 'equal' => 'Equivalência',
        'mixed' => 'Operação mista', 'times' => 'Multiplicação',
        'divide' => 'Divisão', 'div' => 'Divisão',
        'plane' => 'Frações no plano', 'first' => '1º quadrante', 'full' => '4 quadrantes',
        'fractions_mixed' => 'Frações mistas',
    ];

    const PLAYABLE_GAME_OPERATIONS = [
        'plus' => ['', 'plus'],
        'minus' => ['', 'minus'],
        'equal' => ['', 'equal'],
        'times' => ['squareThree', 'times'],
        'divide' => ['squareFour', 'divide'],
        'plane' => ['planeOne', 'first'],
        'fractions_mixed' => ['mixedOne', 'mixed'],
    ];

    private $CI;
    private $repo;
    private $graph = null;
    private $params = null;
    private $validation = null;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->model('repositories/Bkt_repository', 'gktBkt');
        $this->repo = $this->CI->gktBkt;
    }

    // ═══ Grafo ═══════════════════════════════════════════════════════════════

    /** Conceitos + pré-requisitos: do Neo4j quando disponível e sincronizado, senão do MySQL. */
    public function graph(): array {
        if ($this->graph !== null) return $this->graph;

        $nodes = []; $edges = []; $source = 'mysql';
        try {
            $this->CI->load->library('Neo4jClient', null, 'gktNeo4j');
            if ($this->CI->gktNeo4j->isAvailable()) {
                $res = $this->CI->gktNeo4j->runMany([
                    ['MATCH (c:Conceito) WHERE c.ativo = true
                      RETURN c.conceito_id AS id, c.nome AS label, c.descricao AS description,
                             c.operador AS concept_type, c.nivel_dificuldade AS level', []],
                    ['MATCH (dep:Conceito)-[r:DEPENDE_DE]->(req:Conceito)
                      RETURN req.conceito_id AS source, dep.conceito_id AS target,
                             coalesce(r.peso, 1.0) AS weight, r.tipo_original AS type', []],
                ]);
                foreach ($res[0] as $r) {
                    $nodes[(int) $r->get('id')] = ['id' => (int) $r->get('id'), 'label' => $r->get('label'),
                        'description' => $r->get('description'), 'concept_type' => $r->get('concept_type'), 'level' => (int) $r->get('level')];
                }
                foreach ($res[1] as $r) {
                    $edges[] = ['source' => (int) $r->get('source'), 'target' => (int) $r->get('target'),
                                'weight' => (float) $r->get('weight'), 'type' => $r->get('type')];
                }
                if ($nodes) $source = 'neo4j';
            }
        } catch (\Throwable $e) {
            log_message('info', 'Graph KT: Neo4j indisponível, usando MySQL — ' . $e->getMessage());
            $nodes = []; $edges = [];
        }

        if (!$nodes) {
            foreach ($this->CI->db->query("SELECT id, label, description, concept_type, level FROM knowledge_graph_nodes WHERE is_active = 1")->result_array() as $r) {
                $nodes[(int) $r['id']] = ['id' => (int) $r['id'], 'label' => $r['label'], 'description' => $r['description'],
                                          'concept_type' => $r['concept_type'], 'level' => (int) $r['level']];
            }
            foreach ($this->CI->db->query("SELECT source_node_id, target_node_id, relationship_type, weight FROM knowledge_graph_edges")->result_array() as $r) {
                // knowledge_graph_edges: source = pré-requisito, target = conceito que depende dele.
                $edges[] = ['source' => (int) $r['source_node_id'], 'target' => (int) $r['target_node_id'],
                            'weight' => $r['weight'] !== null ? (float) $r['weight'] : 1.0, 'type' => $r['relationship_type']];
            }
        }

        $prereqs = []; $dependents = [];
        foreach ($edges as $e) {
            if (!isset($nodes[$e['source']], $nodes[$e['target']]) || $e['source'] === $e['target']) continue;
            $w = max(0.0, min(1.0, $e['weight']));
            $prereqs[$e['target']][]   = ['id' => $e['source'], 'weight' => $w, 'type' => $e['type']];
            $dependents[$e['source']][] = ['id' => $e['target'], 'weight' => $w, 'type' => $e['type']];
        }
        $this->graph = ['nodes' => $nodes, 'edges' => $edges, 'prereqs' => $prereqs, 'dependents' => $dependents, 'source' => $source];
        $this->graph['downstream'] = [];
        $this->graph['ancestors'] = [];
        foreach ($nodes as $id => $_) {
            $this->graph['downstream'][$id] = count($this->_reach($id, 'dependents', 10));
            $this->graph['ancestors'][$id]  = $this->_reach($id, 'prereqs', self::MAX_DEPTH);
        }
        return $this->graph;
    }

    /** Alcance no grafo com menor profundidade e caminho de maior peso (produto). [id => depth, weight, path] */
    private function _reach(int $start, string $dir, int $maxDepth): array {
        $best = [];
        $frontier = [[$start, 1.0, [$start]]];
        for ($depth = 1; $depth <= $maxDepth && $frontier; $depth++) {
            $next = [];
            foreach ($frontier as [$node, $w, $path]) {
                foreach ($this->graph[$dir][$node] ?? [] as $e) {
                    $nid = $e['id'];
                    if ($nid === $start || in_array($nid, $path, true)) continue;
                    $nw = $w * $e['weight'];
                    if (!isset($best[$nid]) || $nw > $best[$nid]['weight']) {
                        $np = array_merge($path, [$nid]);
                        $best[$nid] = ['depth' => min($best[$nid]['depth'] ?? $depth, $depth), 'weight' => $nw, 'path' => $np];
                        $next[] = [$nid, $nw, $np];
                    }
                }
            }
            $frontier = $next;
        }
        return $best;
    }

    private function _params(): array {
        if ($this->params !== null) return $this->params;
        $this->params = [];
        foreach ($this->CI->db->get('bkt_skill_params')->result_array() as $r) {
            $this->params[(int) $r['concept_id']] = ['p_l0' => (float) $r['p_l0'], 'p_t' => (float) $r['p_t'],
                                                     'p_g' => (float) $r['p_g'], 'p_s' => (float) $r['p_s']];
        }
        return $this->params;
    }

    private function _p(int $cid): array {
        return $this->_params()[$cid] ?? ['p_l0' => 0.3, 'p_t' => 0.2, 'p_g' => 0.25, 'p_s' => 0.1];
    }

    // ═══ Modelo: BKT + inferência noisy-AND pelo grafo ═══════════════════════

    private function _bkt_step(float $pL, bool $correct, array $p): float {
        $post = $this->_posterior($pL, $correct, $p['p_g'], $p['p_s']);
        return $post + (1 - $post) * $p['p_t'];
    }

    private function _posterior(float $pL, bool $correct, float $pG, float $pS): float {
        $num = $correct ? $pL * (1 - $pS) : $pL * $pS;
        $den = $correct ? $num + (1 - $pL) * $pG : $num + (1 - $pL) * (1 - $pG);
        return $den > 0 ? $num / $den : $pL;
    }

    private function _p_correct(float $pL, array $p): float {
        return $pL * (1 - $p['p_s']) + (1 - $pL) * $p['p_g'];
    }

    /**
     * Reprocessa as respostas de UM aluno (ordem cronológica) e devolve:
     *  bkt[c]       P(L) do BKT puro (deve coincidir com bkt_student_mastery)
     *  est[a]       estimativa pelo grafo (log-odds acumulado, com teto/piso)
     *  ev[a]        nº de respostas que contribuíram e de quais conceitos vieram
     *  gkt[c]       P(L) do Graph KT (BKT que parte da estimativa na 1ª resposta)
     *  preds        [y, p_bkt, p_gkt, afetada] para cada resposta (validação)
     */
    private function _replay(array $events): array {
        $g = $this->graph();
        $bkt = []; $gkt = []; $logit = []; $ev = []; $srcCount = []; $preds = [];

        foreach ($events as $e) {
            $c = (int) $e['concept_id'];
            if (!isset($g['nodes'][$c])) continue;
            $p = $this->_p($c);
            $y = $e['result'] === 'hit';

            $pcBkt = $bkt[$c] ?? $p['p_l0'];
            $affected = !isset($gkt[$c]) && isset($logit[$c]);
            $pcGkt = $gkt[$c] ?? $this->_estimate_value($logit[$c] ?? null, $p['p_l0']);
            $preds[] = [$y ? 1 : 0, $this->_p_correct($pcBkt, $p), $this->_p_correct($pcGkt, $p), $affected];

            // Inferência noisy-AND nos pré-requisitos, com o P(L_C) do BKT antes da resposta.
            $P1 = $this->_p_correct($pcBkt, $p);
            foreach ($g['ancestors'][$c] as $a => $info) {
                $w = $info['weight'];
                $P0 = $w * $p['p_g'] + (1 - $w) * $P1;
                $L1 = $y ? $P1 : 1 - $P1;
                $L0 = $y ? $P0 : 1 - $P0;
                if ($L0 <= 0 || $L1 <= 0) continue;
                $k = ($srcCount[$a][$c] = ($srcCount[$a][$c] ?? 0) + 1);
                $prior = $logit[$a] ?? $this->_logit($this->_p($a)['p_l0']);
                $logit[$a] = $prior + log($L1 / $L0) / $k; // verossimilhança temperada 1/k
                $lo = $this->_logit(self::ESTIMATE_FLOOR); $hi = $this->_logit(self::ESTIMATE_CAP);
                $logit[$a] = max($lo, min($hi, $logit[$a]));
                $ev[$a]['n'] = ($ev[$a]['n'] ?? 0) + 1;
                $ev[$a]['de'][$c] = true;
                $ev[$a][$y ? 'acertos' : 'erros'] = ($ev[$a][$y ? 'acertos' : 'erros'] ?? 0) + 1;
            }

            $bkt[$c] = $this->_bkt_step($pcBkt, $y, $p);
            $gkt[$c] = $this->_bkt_step($pcGkt, $y, $p);
        }

        $est = [];
        foreach ($logit as $a => $l) $est[$a] = $this->_sigmoid($l);
        return ['bkt' => $bkt, 'gkt' => $gkt, 'est' => $est, 'ev' => $ev, 'preds' => $preds];
    }

    private function _estimate_value(?float $logit, float $prior): float {
        return $logit === null ? $prior : $this->_sigmoid($logit);
    }
    private function _logit(float $p): float { $p = max(1e-6, min(1 - 1e-6, $p)); return log($p / (1 - $p)); }
    private function _sigmoid(float $x): float { return 1 / (1 + exp(-$x)); }

    // ═══ Validação offline ═══════════════════════════════════════════════════

    /**
     * Compara BKT puro × Graph KT nas respostas reais de todos os alunos.
     * Brier = média de (p − y)²; log-loss = −média de y·ln p + (1−y)·ln(1−p).
     * "Afetadas" = respostas em que o Graph KT tinha informação do grafo e o
     * BKT não (primeira resposta num conceito que já tinha estimativa).
     */
    public function validate(bool $fresh = false): array {
        if ($this->validation !== null && !$fresh) return $this->validation;
        $cache = APPPATH . 'cache/graphkt_validation.json';
        if (!$fresh && is_file($cache) && time() - filemtime($cache) < self::VALIDATION_TTL) {
            $v = json_decode((string) file_get_contents($cache), true);
            if (is_array($v)) return $this->validation = $v;
        }

        $byStudent = [];
        foreach ($this->repo->history_for_students() as $h) $byStudent[(int) $h['student_id']][] = $h;

        $all = []; $aff = [];
        foreach ($byStudent as $events) {
            foreach ($this->_replay($events)['preds'] as $pr) {
                $all[] = $pr;
                if ($pr[3]) $aff[] = $pr;
            }
        }
        $m = function (array $rows, int $col) {
            if (!$rows) return null;
            $b = 0; $l = 0;
            foreach ($rows as $r) {
                $p = max(1e-4, min(1 - 1e-4, $r[$col]));
                $b += ($p - $r[0]) ** 2;
                $l -= $r[0] ? log($p) : log(1 - $p);
            }
            return ['brier' => round($b / count($rows), 4), 'log_loss' => round($l / count($rows), 4)];
        };

        $bktA = $m($aff, 1); $gktA = $m($aff, 2);
        $validated = count($aff) >= self::MIN_VALIDATION && $gktA && $gktA['brier'] < $bktA['brier'];
        $reason = count($aff) < self::MIN_VALIDATION
            ? sprintf('Amostra insuficiente: %d resposta(s) em que o grafo podia ajudar (mínimo %d). Até lá, as estimativas pelo grafo aparecem só como indício e as decisões usam o BKT puro.', count($aff), self::MIN_VALIDATION)
            : ($validated ? 'O Graph KT prevê melhor que o BKT puro nas respostas reais — estimativas do grafo ativadas nas decisões.'
                          : 'O Graph KT não superou o BKT puro nas respostas reais — as decisões continuam só com o BKT.');

        $this->validation = [
            'validado' => $validated, 'motivo' => $reason,
            'respostas' => count($all), 'respostas_afetadas' => count($aff), 'minimo' => self::MIN_VALIDATION,
            'bkt' => $m($all, 1), 'graph_kt' => $m($all, 2),
            'bkt_afetadas' => $bktA, 'graph_kt_afetadas' => $gktA,
            'calculado_em' => date('Y-m-d H:i:s'),
        ];
        @file_put_contents($cache, json_encode($this->validation));
        return $this->validation;
    }

    // ═══ Validação estrutural do grafo de conhecimento ═══════════════════════

    /**
     * Verifica se o grafo é um modelo de pré-requisitos consistente — independe
     * de quantas respostas existem (ao contrário de validate(), que é preditiva):
     *  1. sem ciclos (um conceito não pode ser, direta ou indiretamente, pré-requisito de si mesmo)
     *  2. arestas só entre conceitos ativos e sem duplicatas
     *  3. pesos das arestas em ]0, 1] (são probabilidades do modelo noisy-AND)
     *  4. todo conceito ativo tem parâmetros BKT válidos: P(L0), P(T) em [0,1];
     *     P(G) < 0,5, P(S) < 0,5 e P(G) + P(S) < 1 (senão o BKT não distingue quem sabe de quem chuta)
     *  5. conceitos isolados (sem nenhuma ligação) — aviso
     *  6. cada operação dos jogos está mapeada para um conceito
     *  7. Neo4j idêntico ao MySQL (mesmos conceitos e mesmas dependências), quando disponível
     */
    public function validate_structure(): array {
        $checks = [];
        $add = function (string $nome, bool $ok, string $detalhe, bool $critico = true) use (&$checks) {
            $checks[] = ['verificacao' => $nome, 'ok' => $ok, 'critico' => $critico, 'detalhe' => $detalhe];
        };

        // Sempre contra o MySQL (fonte de verdade), independentemente de onde graph() leu.
        $nodes = [];
        foreach ($this->CI->db->query("SELECT id, label FROM knowledge_graph_nodes WHERE is_active = 1")->result_array() as $r) $nodes[(int) $r['id']] = $r['label'];
        $edges = $this->CI->db->query("SELECT source_node_id s, target_node_id t, weight w FROM knowledge_graph_edges")->result_array();

        // 1. Ciclos (DFS com cores)
        $adj = [];
        foreach ($edges as $e) $adj[(int) $e['s']][] = (int) $e['t'];
        $color = []; $cycle = null;
        $dfs = function ($u, $stack) use (&$dfs, &$color, &$cycle, $adj) {
            $color[$u] = 1; $stack[] = $u;
            foreach ($adj[$u] ?? [] as $v) {
                if ($cycle) return;
                if (($color[$v] ?? 0) === 1) { $cycle = array_merge(array_slice($stack, array_search($v, $stack, true)), [$v]); return; }
                if (($color[$v] ?? 0) === 0) $dfs($v, $stack);
            }
            $color[$u] = 2;
        };
        foreach (array_keys($nodes) as $n) if (!$cycle && ($color[$n] ?? 0) === 0) $dfs($n, []);
        $add('Sem ciclos de pré-requisito', $cycle === null,
             $cycle ? 'Ciclo: ' . implode(' → ', array_map(function ($i) use ($nodes) { return $nodes[$i] ?? "#$i"; }, $cycle)) : 'O grafo é acíclico (DAG).');

        // 2. Arestas válidas e sem duplicatas
        $bad = []; $seen = []; $dup = 0;
        foreach ($edges as $e) {
            if (!isset($nodes[(int) $e['s']], $nodes[(int) $e['t']]) || (int) $e['s'] === (int) $e['t']) $bad[] = "{$e['s']}→{$e['t']}";
            $k = $e['s'] . '>' . $e['t'];
            if (isset($seen[$k])) $dup++;
            $seen[$k] = true;
        }
        $add('Arestas entre conceitos ativos', !$bad, $bad ? 'Inválidas: ' . implode(', ', $bad) : count($edges) . ' aresta(s) válidas.');
        $add('Sem arestas duplicadas', $dup === 0, $dup ? "$dup duplicata(s)." : 'Nenhuma duplicata.');

        // 3. Pesos
        $badW = array_filter($edges, function ($e) { return $e['w'] !== null && ((float) $e['w'] <= 0 || (float) $e['w'] > 1); });
        $add('Pesos das arestas em ]0, 1]', !$badW, $badW ? count($badW) . ' peso(s) fora do intervalo.' : 'Todos os pesos são probabilidades válidas.');

        // 4. Parâmetros BKT
        $params = $this->_params(); $badP = [];
        foreach ($nodes as $id => $label) {
            $p = $params[$id] ?? null;
            if (!$p) { $badP[] = "$label (sem parâmetros)"; continue; }
            foreach (['p_l0', 'p_t', 'p_g', 'p_s'] as $k) if ($p[$k] < 0 || $p[$k] > 1) $badP[] = "$label ($k fora de [0,1])";
            if ($p['p_g'] >= 0.5 || $p['p_s'] >= 0.5 || $p['p_g'] + $p['p_s'] >= 1) $badP[] = "$label (P(G)/P(S) não identificáveis)";
        }
        $add('Parâmetros BKT válidos em todos os conceitos', !$badP, $badP ? implode('; ', $badP) : count($nodes) . ' conceito(s) com P(L0), P(T), P(G), P(S) válidos.');

        // 5. Isolados
        $linked = [];
        foreach ($edges as $e) { $linked[(int) $e['s']] = true; $linked[(int) $e['t']] = true; }
        $iso = array_values(array_diff_key($nodes, $linked));
        $add('Nenhum conceito isolado', !$iso, $iso ? 'Isolados: ' . implode(', ', $iso) : 'Todos os conceitos estão ligados ao grafo.', false);

        // 6. Operações dos jogos
        $play = $this->_playable_concepts();
        $missing = array_values(array_diff(array_keys(self::PLAYABLE_GAME_OPERATIONS), array_values($play)));
        $mapped = [];
        foreach ($play as $cid => $key) $mapped[] = self::OPERATOR_LABELS[$key] . ' → ' . ($nodes[$cid] ?? "#$cid");
        $add('Jogos ativos mapeados para conceitos', !$missing,
             $missing ? 'Sem conceito: ' . implode(', ', $missing) : implode(', ', $mapped));

        // 7. Neo4j × MySQL
        try {
            $this->CI->load->library('Neo4jClient', null, 'gktNeo4j');
            if ($this->CI->gktNeo4j->isAvailable()) {
                $res = $this->CI->gktNeo4j->runMany([
                    ['MATCH (c:Conceito) WHERE c.ativo = true RETURN collect(c.conceito_id) AS ids', []],
                    ['MATCH (d:Conceito)-[:DEPENDE_DE]->(r:Conceito) RETURN collect(toString(r.conceito_id) + ">" + toString(d.conceito_id)) AS ks', []],
                ]);
                $neoIds = array_map('intval', (array) $res[0]->first()->get('ids'));
                $neoEdges = (array) $res[1]->first()->get('ks');
                $myEdges = array_keys($seen);
                $diffN = array_merge(array_diff(array_keys($nodes), $neoIds), array_diff($neoIds, array_keys($nodes)));
                $diffE = array_merge(array_diff($myEdges, $neoEdges), array_diff($neoEdges, $myEdges));
                $add('Neo4j sincronizado com o MySQL', !$diffN && !$diffE,
                     (!$diffN && !$diffE) ? count($neoIds) . ' conceitos e ' . count($neoEdges) . ' dependências idênticos nos dois bancos.'
                                         : 'Diferenças — conceitos: ' . implode(',', $diffN) . ' · dependências: ' . implode(',', $diffE) . ' (rode: php app/index.php cli/neo4j sync)');
            } else {
                $add('Neo4j sincronizado com o MySQL', false, 'Neo4j indisponível no momento — o sistema usa o grafo do MySQL.', false);
            }
        } catch (\Throwable $e) {
            $add('Neo4j sincronizado com o MySQL', false, 'Erro ao consultar o Neo4j: ' . $e->getMessage(), false);
        }

        $criticalFail = array_filter($checks, function ($c) { return $c['critico'] && !$c['ok']; });
        return ['valido' => !$criticalFail, 'verificacoes' => $checks, 'conceitos' => count($nodes), 'dependencias' => count($edges)];
    }

    // ═══ Estado do aluno ═════════════════════════════════════════════════════

    /**
     * Valores por conceito:
     *  dominio     BKT gravado (null se nunca praticou)        → único que marca "dominado"
     *  estimativa  indício pelo grafo (null se nenhuma evidência chegou ao conceito)
     *  efetivo     dominio; senão estimativa (se modelo validado); senão prior do BKT
     */
    private function _concept_values(int $studentId, ?array $events = null, ?array $stored = null): array {
        $g = $this->graph();
        $validated = $this->validate()['validado'];
        $events = $events ?? $this->repo->history_for_students([$studentId]);
        $stored = $stored ?? array_column($this->repo->stored_mastery([$studentId]), null, 'concept_id');
        $rep = $this->_replay($events);

        $out = [];
        foreach ($g['nodes'] as $id => $_) {
            $p = $this->_p($id);
            $s = $stored[$id] ?? null;
            $dominio = ($s && (int) $s['opportunities'] > 0) ? (float) $s['p_know'] : null;
            $est = isset($rep['est'][$id]) ? round($rep['est'][$id], 3) : null;
            $efetivo = $dominio ?? (($validated && $est !== null) ? $est : $p['p_l0']);
            $out[$id] = [
                'dominio' => $dominio === null ? null : round($dominio, 3),
                'opportunities' => $s ? (int) $s['opportunities'] : 0,
                'estimativa' => $est,
                'evidencias_grafo' => (int) ($rep['ev'][$id]['n'] ?? 0),
                'fontes_grafo' => array_map('intval', array_keys($rep['ev'][$id]['de'] ?? [])),
                'evidencia' => $dominio !== null ? 'direta' : ($est !== null ? 'indicio_grafo' : 'sem_dados'),
                'efetivo' => round($efetivo, 3),
                'prior' => $p['p_l0'],
            ];
        }
        return [$out, $events];
    }

    public function student_state(int $studentId): array {
        $g = $this->graph();
        $val = $this->validate();
        [$v, $events] = $this->_concept_values($studentId);
        $playable = $this->_playable_concepts();

        $series = [];
        foreach ($events as $h) {
            $series[(int) $h['concept_id']][] = ['p' => round((float) $h['p_know_after'], 3), 'result' => $h['result'], 'at' => $h['created_at']];
        }

        $concepts = [];
        foreach ($g['nodes'] as $id => $n) {
            $status = $this->_status($id, $v, $val['validado']);
            $pred = $this->predict($id, $v);
            $s = $series[$id] ?? [];
            $concepts[$id] = array_merge($v[$id], [
                'concept_id' => $id, 'label' => $n['label'], 'level' => $n['level'], 'concept_type' => $n['concept_type'],
                'status' => $status, 'previsao' => $pred,
                'tendencia' => count($s) >= 2 ? round(end($s)['p'] - $s[max(0, count($s) - 4)]['p'], 3) : 0,
                'estrutural' => $g['downstream'][$id] >= 2, 'dependentes' => $g['downstream'][$id],
                'pre_requisitos' => array_map(function ($pre) use ($g, $v) {
                    $x = $v[$pre['id']];
                    return ['concept_id' => $pre['id'], 'label' => $g['nodes'][$pre['id']]['label'],
                            'dominio' => $x['dominio'], 'estimativa' => $x['estimativa'], 'evidencia' => $x['evidencia']];
                }, $g['prereqs'][$id] ?? []),
                'jogavel' => $playable[$id] ?? null,
                'serie' => array_slice($s, -12),
                'fontes_grafo' => array_map(function ($c) use ($g) { return $g['nodes'][$c]['label'] ?? '?'; }, $v[$id]['fontes_grafo']),
            ]);
            $concepts[$id]['explicacao'] = $this->_explain_concept($concepts[$id], $val['validado']);
        }

        $errConcepts = []; $lastErrorGr = [];
        $cut = strtotime('-30 days');
        foreach ($events as $h) { // ordem cronológica: o último erro de cada conceito sobrescreve
            if ($h['result'] !== 'hit' && strtotime($h['created_at']) >= $cut) {
                $errConcepts[(int) $h['concept_id']] = ($errConcepts[(int) $h['concept_id']] ?? 0) + 1;
                if (!empty($h['game_result_id'])) $lastErrorGr[(int) $h['concept_id']] = (int) $h['game_result_id'];
            }
        }
        $this->_categorize($concepts, $g, $errConcepts);
        arsort($errConcepts);
        $diagnosticos = [];
        foreach (array_slice(array_keys($errConcepts), 0, 4) as $cid) {
            $d = $this->diagnose($cid, $v, $val['validado']);
            if ($d) {
                $d['erros_30d'] = $errConcepts[$cid];
                $d['ultimo_erro_game_result_id'] = $lastErrorGr[$cid] ?? null; // contexto para o Tutor IA
                $diagnosticos[] = $d;
            }
        }

        $measured = array_filter($concepts, function ($c) { return $c['dominio'] !== null; });
        $avg = $measured ? array_sum(array_column($measured, 'dominio')) / count($measured) : null;
        $preds = array_map(function ($c) { return $c['previsao']['p_acerto']; }, $measured);
        $count = function ($st) use ($concepts) { return count(array_filter($concepts, function ($c) use ($st) { return $c['status'] === $st; })); };

        // Nível = domínio E cobertura: média do domínio medido sobre os conceitos que o
        // sistema consegue medir (os jogáveis + qualquer outro já medido), contando 0 para
        // os ainda não praticados. Assim, ir muito bem em poucos conceitos não vira "avançado".
        $measurable = array_filter($concepts, function ($c) { return $c['jogavel'] !== null || $c['dominio'] !== null; });
        $coverageScore = $measurable
            ? array_sum(array_map(function ($c) { return $c['dominio'] ?? 0; }, $measurable)) / count($measurable)
            : null;
        $nivel = !$measured ? 'sem_dados'
            : ($coverageScore >= 0.8 ? 'avançado' : ($coverageScore >= 0.5 ? 'intermediário' : 'iniciante'));

        return [
            'student_id' => $studentId,
            'graph_source' => $g['source'],
            'validacao' => $val,
            'resumo' => [
                'dominio_medio' => $avg === null ? null : round($avg, 3),
                'conceitos_medidos' => count($measured),
                'nivel' => $nivel,
                'cobertura' => [
                    'medidos' => count($measured),
                    'mensuraveis' => count($measurable),
                    'pontuacao' => $coverageScore === null ? null : round($coverageScore, 3),
                ],
                'dominados' => $count('dominado'), 'em_progresso' => $count('em_progresso'),
                'a_verificar' => $count('a_verificar'), 'prontos' => $count('pronto'),
                'bloqueados' => $count('bloqueado'), 'total' => count($concepts),
                'desempenho_previsto' => $preds ? round(array_sum($preds) / count($preds), 3) : null,
                'respostas' => count($events),
                // Rastreamento individual: as 5 visões do grafo da Trilha
                'categorias' => [
                    'todos' => count($concepts),
                    'dominado' => count(array_filter($concepts, function ($c) { return $c['categoria'] === 'dominado'; })),
                    'desenvolvimento' => count(array_filter($concepts, function ($c) { return $c['categoria'] === 'desenvolvimento'; })),
                    'dificuldade' => count(array_filter($concepts, function ($c) { return $c['categoria'] === 'dificuldade'; })),
                    'prereq_nao_dominado' => count(array_filter($concepts, function ($c) { return $c['prereq_nao_dominado']; })),
                    'nao_praticado' => count(array_filter($concepts, function ($c) { return $c['categoria'] === 'nao_praticado'; })),
                ],
            ],
            'conceitos' => array_values($concepts),
            'arestas' => array_map(function ($e) { return ['source' => $e['source'], 'target' => $e['target'], 'weight' => $e['weight']]; },
                                   array_values(array_filter($g['edges'], function ($e) use ($g) { return isset($g['nodes'][$e['source']], $g['nodes'][$e['target']]); }))),
            'trilha' => $this->_learning_path($concepts),
            'proximos_passos' => $this->_next_steps($concepts),
            'proxima_atividade' => $this->_adaptive_pick($concepts),
            'diagnosticos' => $diagnosticos,
            'erros_cometidos' => $this->_committed_errors($studentId),
            'limiares' => ['dominado' => self::MASTERED, 'pronto' => self::READY, 'lacuna' => self::GAP, 'teto_estimativa' => self::ESTIMATE_CAP],
        ];
    }

    /** Erros cometidos pelo aluno, por conceito e tipo (losangos vermelhos do mapa do percurso). */
    private function _committed_errors(int $studentId): array {
        $rows = $this->CI->db->query(
            "SELECT concept_id, error_category, COUNT(*) AS n, SUM(status <> 'superado') AS pendentes
               FROM error_patterns WHERE student_id = ? AND concept_id IS NOT NULL
              GROUP BY concept_id, error_category ORDER BY n DESC LIMIT 40", [$studentId]
        )->result_array();
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['concept_id' => (int) $r['concept_id'], 'categoria' => $r['error_category'],
                      'ocorrencias' => (int) $r['n'], 'pendentes' => (int) $r['pendentes']];
        }
        return $out;
    }

    /**
     * Categorias do rastreamento individual (grafo da Trilha adaptativa). Só o
     * domínio MEDIDO pelo BKT classifica — o indício do grafo nunca põe um
     * conceito em "dominado" nem em "dificuldade".
     *   dominado         domínio medido ≥ MASTERED
     *   dificuldade      domínio medido < READY, ou erros repetidos recentes
     *                    (≥ 2 em 30 dias) com o domínio caindo
     *   desenvolvimento  domínio medido entre READY e MASTERED
     *   nao_praticado    sem respostas do aluno nesse conceito
     * prereq_nao_dominado (marca, combina com a categoria): o conceito é
     * pré-requisito de outro que o aluno já praticou, e ele mesmo não está
     * dominado (medido abaixo de MASTERED ou ainda sem medição).
     */
    private function _categorize(array &$concepts, array $g, array $errors30d): void {
        $dependents = [];
        foreach ($g['prereqs'] as $cid => $pres) {
            foreach ($pres as $pre) $dependents[$pre['id']][] = $cid;
        }
        foreach ($concepts as $id => &$c) {
            $d = $c['dominio'];
            $errs = $errors30d[$id] ?? 0;
            if ($d === null) $cat = 'nao_praticado';
            elseif ($d >= self::MASTERED) $cat = 'dominado';
            elseif ($d < self::READY || ($errs >= 2 && $c['tendencia'] < 0)) $cat = 'dificuldade';
            else $cat = 'desenvolvimento';

            $practicedDependents = array_values(array_filter($dependents[$id] ?? [], function ($dep) use ($concepts) {
                return isset($concepts[$dep]) && $concepts[$dep]['dominio'] !== null;
            }));
            $c['categoria'] = $cat;
            $c['erros_30d'] = $errs;
            $c['prereq_nao_dominado'] = $cat !== 'dominado' && count($practicedDependents) > 0;
            $c['pre_requisito_de'] = array_map(function ($dep) use ($concepts) { return $concepts[$dep]['label']; }, $practicedDependents);
        }
        unset($c);
    }

    /**
     * Regras do Graph KT por conceito, para qualquer mapa desenhar sem recalcular:
     *   nao_atendido  domínio medido < READY, ou (modelo validado) estimativa < GAP com ≥ 2 evidências
     *   a_verificar   sem domínio medido e sem evidência suficiente contra — não é lacuna comprovada
     *   dominado      só por domínio MEDIDO ≥ MASTERED (nunca por estimativa)
     * @return array{validado: bool, conceitos: array<string, array>}
     */
    public function concept_rules(int $studentId): array {
        $validated = $this->validate()['validado'];
        [$v] = $this->_concept_values($studentId);
        $out = [];
        foreach ($this->graph()['nodes'] as $id => $_) {
            $x = $v[$id];
            $unmet = ($x['dominio'] !== null && $x['dominio'] < self::READY)
                  || ($validated && $x['dominio'] === null && $x['estimativa'] !== null && $x['evidencias_grafo'] >= 2 && $x['estimativa'] < self::GAP);
            $out[(string) $id] = [
                'status' => $this->_status($id, $v, $validated),
                'dominio' => $x['dominio'], 'estimativa' => $x['estimativa'], 'evidencias_grafo' => $x['evidencias_grafo'],
                'evidencia' => $x['evidencia'],
                'dominado' => $x['dominio'] !== null && $x['dominio'] >= self::MASTERED,
                'nao_atendido' => $unmet,
                'a_verificar' => !$unmet && $x['dominio'] === null,
            ];
        }
        return ['validado' => $validated, 'limiares' => ['dominado' => self::MASTERED, 'pronto' => self::READY, 'lacuna' => self::GAP], 'conceitos' => $out];
    }

    // ═══ Exercícios adaptativos no jogo (index.html) ═════════════════════════

    /**
     * Exercícios por conceito jogável:
     * [game_name, operação do menu, níveis, rótulo, operador gravado em game_results].
     */
    const GAME_CATALOG = [
        'plus' => [
            ['squareOne', 'plus', 3, 'Quadrado I', 'plus'],
            ['circleOne', 'plus', 3, 'Círculo I', 'plus'],
            ['circleOne', 'mixed', 3, 'Círculo I', 'mixed'],
        ],
        'minus' => [
            ['squareOne', 'minus', 3, 'Quadrado I', 'minus'],
            ['circleOne', 'minus', 3, 'Círculo I', 'minus'],
        ],
        'equal' => [['squareTwo', 'minus', 5, 'Quadrado II', 'equal']],
        'times' => [['squareThree', 'times', 3, 'Quadrado III', 'times']],
        'divide' => [['squareFour', 'divide', 3, 'Quadrado IV', 'divide']],
        'plane' => [
            ['planeOne', 'first', 3, 'Plano I', 'first'],
            ['planeOne', 'full', 3, 'Plano I', 'full'],
        ],
        'fractions_mixed' => [['mixedOne', 'mixed', 3, 'Misto I', 'mixed']],
    ];
    const MAX_PENDING_EXERCISES = 6;

    /**
     * Gera até $max exercícios do jogo para o estudante, a partir do estado do Graph KT:
     *   reforço     conceito com erros recentes → nível um abaixo do sugerido (reconstruir a confiança)
     *   desafio     próxima atividade do teste adaptativo (P(acerto) ≈ 0,7)
     *   progresso   conceito em progresso/pronto, no nível calibrado pelo domínio medido
     *   confirmacao conceito só indicado pelo grafo ("a verificar") → nível 1, para medir
     * Não repete uma configuração que já está pendente.
     * @return array{criados: array, pendentes: array}
     */
    public function generate_game_exercises(int $studentId, int $max = 3, string $origem = 'trilha', int $boost = 0): array {
        $db = $this->CI->db;
        $pending = $db->where('student_id', $studentId)->where('status', 'pendente')->get('adaptive_exercises')->result_array();
        $taken = [];
        foreach ($pending as $p) $taken[$p['game_name'] . '|' . $p['game_operation'] . '|' . $p['difficulty'] . '|' . $p['game_mode']] = true;
        $room = max(0, min($max, self::MAX_PENDING_EXERCISES - count($pending)));

        $state = $this->student_state($studentId);
        $byId = array_column($state['conceitos'], null, 'concept_id');
        $playable = $this->_playable_concepts();

        $cands = []; // [concept_id, tipo, nivel, motivo]
        foreach ($state['diagnosticos'] as $d) {
            $c = $byId[$d['concept_id']] ?? null;
            if (!$c || !$c['jogavel']) continue;
            $lvl = max(1, $this->_difficulty($c['efetivo']) - 1);
            $cands[] = [$c['concept_id'], 'reforco', $lvl, sprintf('Reforço: %d erro(s) recente(s) em %s. Comece num nível mais leve para consolidar.', $d['erros_30d'], $c['label'])];
        }
        if ($state['proxima_atividade']) {
            $n = $state['proxima_atividade'];
            $cands[] = [$n['concept_id'], 'desafio', $n['dificuldade'], sprintf('Desafio na medida certa em %s: chance de acerto estimada em %d%%.', $n['label'], round($n['p_acerto'] * 100))];
        }
        foreach ($state['conceitos'] as $c) {
            if (!$c['jogavel'] || $c['status'] === 'dominado' || $c['status'] === 'bloqueado') continue;
            if ($c['status'] === 'a_verificar' || $c['dominio'] === null) {
                $cands[] = [$c['concept_id'], 'confirmacao', 1, sprintf('Confirmar %s: ainda não foi medido — uma partida curta mostra se você já domina.', $c['label'])];
            } else {
                $cands[] = [$c['concept_id'], 'progresso', $this->_difficulty($c['dominio']), sprintf('Praticar %s (%d%% medido): faltam cerca de %d exercício(s) para dominar.',
                            $c['label'], round($c['dominio'] * 100), $c['previsao']['exercicios_para_dominar'])];
            }
        }

        $created = []; $usedConcept = [];
        foreach ($cands as [$cid, $tipo, $lvl, $motivo]) {
            if (count($created) >= $room) break;
            if (isset($usedConcept[$cid . $tipo])) continue;
            $op = $playable[$cid] ?? null;
            foreach (self::GAME_CATALOG[$op] ?? [] as [$game, $menuOp, $maxLvl, $nome, $resultOp]) {
                $level = min($maxLvl, max(1, (int) $lvl + $boost)); // $boost: o aluno pediu nível mais avançado
                $key = "$game|$menuOp|$level|a";
                if (isset($taken[$key])) continue;
                $db->insert('adaptive_exercises', [
                    'student_id' => $studentId, 'concept_id' => $cid, 'game_name' => $game, 'game_mode' => 'a',
                    'game_operation' => $menuOp, 'result_operator' => $resultOp, 'difficulty' => $level,
                    'tipo' => $tipo, 'origem' => $origem === 'professor' ? 'professor' : 'trilha', 'motivo' => mb_substr($motivo, 0, 300),
                ]);
                $taken[$key] = true; $usedConcept[$cid . $tipo] = true;
                $created[] = (int) $db->insert_id();
                break; // um exercício por candidato; o próximo candidato pode usar outro jogo
            }
        }
        return ['criados' => count($created), 'limite_atingido' => $room === 0, 'exercicios' => $this->list_game_exercises($studentId)];
    }

    /**
     * O aluno jogou, acertou e NÃO tem erros em nenhum conceito nem pré-requisito:
     * sem erros recentes (diagnósticos), sem lacuna medida (< 0,6) e sem conceito bloqueado.
     * Então a Trilha sobe a complexidade (generate_advanced_exercises).
     */
    public function error_free_state(int $studentId): bool {
        $db = $this->CI->db;
        $hits = (int) $db->where('student_id', $studentId)->where('result', 'hit')->count_all_results('game_results');
        if ($hits === 0) return false;
        $state = $this->student_state($studentId);
        if (!empty($state['diagnosticos'])) return false;
        foreach ($state['conceitos'] as $c) {
            if ($c['status'] === 'bloqueado') return false;
            if ($c['dominio'] !== null && $c['dominio'] < self::READY) return false;
        }
        return true;
    }

    /**
     * Degraus de complexidade: níveis crescentes no modo A, depois no modo B.
     * O modo B inverte a tarefa nos jogos; no Plano I, os quatro quadrantes
     * também são oferecidos após concluir a progressão do primeiro quadrante.
     * @return array<int, array{0:string,1:int}> [modo, nível]
     */
    private function _complexity_ladder(int $maxLevel): array {
        $out = [];
        foreach (['a', 'b'] as $mode) for ($l = 1; $l <= $maxLevel; $l++) $out[] = [$mode, $l];
        return $out;
    }

    /**
     * Sem erros: cria exercícios do degrau SEGUINTE ao mais alto que o aluno já acertou
     * em cada jogo/operação (tipo 'avanco'), a começar pelos conceitos com maior domínio.
     */
    public function generate_advanced_exercises(int $studentId, int $max = 3): array {
        $db = $this->CI->db;
        $pending = $db->where('student_id', $studentId)->where('status', 'pendente')->get('adaptive_exercises')->result_array();
        $taken = [];
        foreach ($pending as $p) $taken[$p['game_name'] . '|' . $p['game_operation'] . '|' . $p['difficulty'] . '|' . $p['game_mode']] = true;
        $room = max(0, min($max, self::MAX_PENDING_EXERCISES - count($pending)));

        $state = $this->student_state($studentId);
        $playable = $this->_playable_concepts();
        $cands = array_values(array_filter($state['conceitos'], function ($c) { return !empty($c['jogavel']); }));
        usort($cands, function ($a, $b) { return ($b['dominio'] ?? -1) <=> ($a['dominio'] ?? -1); });

        $created = [];
        foreach ($cands as $c) {
            if (count($created) >= $room) break;
            $op = $playable[$c['concept_id']] ?? null;
            foreach (self::GAME_CATALOG[$op] ?? [] as [$game, $menuOp, $maxLvl, $nome, $resultOp]) {
                $ladder = $this->_complexity_ladder($maxLvl);
                $best = -1;
                $rows = $db->select('game_mode, game_difficulty')->where(['student_id' => $studentId, 'game_name' => $game, 'operator' => $resultOp, 'result' => 'hit'])
                           ->get('game_results')->result_array();
                foreach ($rows as $r) {
                    $mode = ($r['game_mode'] === 'b') ? 'b' : 'a';
                    $lv = max(1, min($maxLvl, (int) $r['game_difficulty']));
                    $best = max($best, ($mode === 'b' ? $maxLvl : 0) + $lv - 1);
                }
                for ($i = $best + 1; $i < count($ladder); $i++) { // 1º degrau acima do já acertado e ainda não pendente
                    [$mode, $level] = $ladder[$i];
                    $key = "$game|$menuOp|$level|$mode";
                    if (isset($taken[$key])) continue;
                    $motivo = sprintf('Avanço: sem erros nos conceitos nem nos pré-requisitos. Desafio maior em %s — %s, nível %d%s.',
                        $c['label'], $nome, $level, $mode === 'b' ? ' (variante inversa)' : '');
                    $db->insert('adaptive_exercises', [
                        'student_id' => $studentId, 'concept_id' => $c['concept_id'], 'game_name' => $game, 'game_mode' => $mode,
                        'game_operation' => $menuOp, 'result_operator' => $resultOp, 'difficulty' => $level,
                        'tipo' => 'avanco', 'origem' => 'trilha', 'motivo' => mb_substr($motivo, 0, 300),
                    ]);
                    $taken[$key] = true;
                    $created[] = (int) $db->insert_id();
                    break 2; // um exercício por conceito
                }
            }
        }
        return ['criados' => count($created), 'limite_atingido' => $room === 0, 'avanco' => true, 'exercicios' => $this->list_game_exercises($studentId)];
    }

    /** Pendentes (mais antigos primeiro) e os concluídos nos últimos 7 dias. */
    public function list_game_exercises(int $studentId): array {
        $rows = $this->CI->db->query(
            "SELECT e.*, n.label AS concept_label FROM adaptive_exercises e
               LEFT JOIN knowledge_graph_nodes n ON n.id = e.concept_id
              WHERE e.student_id = ? AND (e.status = 'pendente' OR (e.status = 'concluido' AND e.completed_at >= NOW() - INTERVAL 7 DAY))
              ORDER BY e.status = 'pendente' DESC, e.id ASC",
            [$studentId]
        )->result_array();
        $names = [];
        foreach (self::GAME_CATALOG as $games) foreach ($games as $game) $names[$game[0]] = $game[3];
        return array_map(function ($r) use ($names) {
            return [
                'id' => (int) $r['id'], 'concept_id' => $r['concept_id'] !== null ? (int) $r['concept_id'] : null,
                'conceito' => $r['concept_label'], 'game_name' => $r['game_name'], 'jogo' => $names[$r['game_name']] ?? $r['game_name'],
                'game_mode' => $r['game_mode'], 'game_operation' => $r['game_operation'],
                'operacao' => $this->_operation_label($r['game_name'], $r['result_operator']),
                'difficulty' => (int) $r['difficulty'], 'tipo' => $r['tipo'], 'origem' => $r['origem'], 'motivo' => $r['motivo'],
                'status' => $r['status'], 'tentativas' => (int) $r['tentativas'],
                'created_at' => $r['created_at'], 'completed_at' => $r['completed_at'],
            ];
        }, $rows);
    }

    /** Erros mínimos (desde os últimos exercícios gerados pela Trilha) para o botão aparecer. */
    const BUTTON_MIN_ERRORS = 4;

    /**
     * Regras do botão "Gerar novos exercícios" (index.html) — depende do estado real do aluno:
     *   1. professor atribuiu exercícios pendentes ...... aparece (acesso aos novos exercícios)
     *   2. o aluno pediu mais/mais avançados ............ aparece
     *   3. nunca jogou nenhuma partida .................. não aparece
     *   4. tem exercícios pendentes (já começou a jogar)  aparece (para abri-los)
     *   5. concluiu todos com sucesso ................... não aparece sozinho (só por 1 ou 2)
     *   6. ≥ 4 erros desde a última geração da Trilha ... aparece (reforço)
     * @return array{mostrar: bool, motivo: string, erros: int, pendentes: int, concluidos: int, pedido: ?string}
     */
    public function generate_button_state(int $studentId): array {
        $db = $this->CI->db;
        $pend = (int) $db->where('student_id', $studentId)->where('status', 'pendente')->count_all_results('adaptive_exercises');
        $pendProf = (int) $db->where('student_id', $studentId)->where('status', 'pendente')->where('origem', 'professor')->count_all_results('adaptive_exercises');
        $done = (int) $db->where('student_id', $studentId)->where('status', 'concluido')->count_all_results('adaptive_exercises');
        $played = (int) $db->where('student_id', $studentId)->count_all_results('game_results');
        $req = $db->where('student_id', $studentId)->where('atendido_at IS NULL', null, false)->order_by('id', 'DESC')->limit(1)->get('adaptive_exercise_requests')->row_array();
        $last = $db->select_max('created_at', 'm')->where('student_id', $studentId)->where('origem', 'trilha')->get('adaptive_exercises')->row_array();
        $errQ = $db->where('student_id', $studentId)->where_in('result', ['error']);
        if (!empty($last['m'])) $errQ->where('created_at >', $last['m']);
        $errors = (int) $errQ->count_all_results('game_results');

        // sem erros em nenhum conceito/pré-requisito e nada a resolver: a seção #exercicios gera exercícios mais complexos
        $semErros = $pend === 0 && $played > 0 && $this->error_free_state($studentId);
        $out = ['mostrar' => false, 'motivo' => 'sem_necessidade', 'erros' => $errors, 'pendentes' => $pend, 'concluidos' => $done, 'pedido' => $req['tipo'] ?? null, 'sem_erros' => $semErros];
        if ($pendProf > 0)                      return ['mostrar' => true, 'motivo' => 'professor'] + $out;
        if ($req)                               return ['mostrar' => true, 'motivo' => 'solicitado'] + $out;
        if ($played === 0)                      return ['mostrar' => false, 'motivo' => 'sem_jogadas'] + $out;
        if ($pend > 0)                          return ['mostrar' => true, 'motivo' => 'pendentes'] + $out;
        if ($done > 0)                          return ['mostrar' => false, 'motivo' => 'concluidos'] + $out;
        if ($errors >= self::BUTTON_MIN_ERRORS) return ['mostrar' => true, 'motivo' => 'erros'] + $out;
        return $out;
    }

    /** O aluno pede mais exercícios ('mais') ou de nível mais avançado ('avancado'). Um pedido aberto por vez. */
    public function request_more_exercises(int $studentId, string $tipo): void {
        $tipo = $tipo === 'avancado' ? 'avancado' : 'mais';
        $db = $this->CI->db;
        $db->where('student_id', $studentId)->where('atendido_at IS NULL', null, false)->update('adaptive_exercise_requests', ['atendido_at' => date('Y-m-d H:i:s')]);
        $db->insert('adaptive_exercise_requests', ['student_id' => $studentId, 'tipo' => $tipo]);
    }

    /** Gera a pedido do aluno: aplica o pedido aberto (avançado = +1 nível) e o encerra. */
    public function generate_for_student_request(int $studentId, int $max = 3): array {
        $req = $this->CI->db->where('student_id', $studentId)->where('atendido_at IS NULL', null, false)->order_by('id', 'DESC')->limit(1)->get('adaptive_exercise_requests')->row_array();
        // Sem erros em nenhum conceito/pré-requisito → complexidade maior (degrau seguinte dos jogos)
        $r = $this->error_free_state($studentId) ? $this->generate_advanced_exercises($studentId, $max) : null;
        if (!$r || $r['criados'] === 0) {
            $r = $this->generate_game_exercises($studentId, $max, 'trilha', ($req['tipo'] ?? '') === 'avancado' ? 1 : 0);
        }
        if ($req && $r['criados'] > 0) {
            $this->CI->db->where('student_id', $studentId)->where('atendido_at IS NULL', null, false)->update('adaptive_exercise_requests', ['atendido_at' => date('Y-m-d H:i:s')]);
        }
        return $r;
    }

    /**
     * Gestão do professor: exercícios de vários alunos (pendentes + criados nos últimos 90 dias),
     * com aluno, turma(s) e ano letivo. $classIds opcional restringe a turma mostrada de cada aluno.
     */
    public function list_exercises_for(array $studentIds): array {
        $ids = array_values(array_filter(array_map('intval', $studentIds)));
        if (!$ids) return [];
        $in = implode(',', $ids);
        $rows = $this->CI->db->query(
            "SELECT e.*, n.label AS concept_label, u.full_name,
                    (SELECT GROUP_CONCAT(DISTINCT CONCAT(c.name, ' (', c.school_year, '/', c.semester, ')') SEPARATOR ', ')
                       FROM enrollments en JOIN classes c ON c.id = en.class_id
                      WHERE en.student_id = e.student_id AND en.is_active = 1) AS turmas,
                    (SELECT MAX(c.school_year) FROM enrollments en JOIN classes c ON c.id = en.class_id
                      WHERE en.student_id = e.student_id AND en.is_active = 1) AS ano_letivo
               FROM adaptive_exercises e
               JOIN users u ON u.id = e.student_id
               LEFT JOIN knowledge_graph_nodes n ON n.id = e.concept_id
              WHERE e.student_id IN ($in) AND (e.status = 'pendente' OR e.created_at >= NOW() - INTERVAL 90 DAY)
              ORDER BY u.full_name ASC, e.status = 'pendente' DESC, e.id DESC
              LIMIT 600"
        )->result_array();
        $names = [];
        foreach (self::GAME_CATALOG as $games) foreach ($games as $game) $names[$game[0]] = $game[3];
        return array_map(function ($r) use ($names) {
            return [
                'id' => (int) $r['id'], 'student_id' => (int) $r['student_id'], 'aluno' => $r['full_name'],
                'turmas' => $r['turmas'], 'ano_letivo' => $r['ano_letivo'] !== null ? (int) $r['ano_letivo'] : null,
                'conceito' => $r['concept_label'], 'jogo' => $names[$r['game_name']] ?? $r['game_name'],
                'operacao' => $this->_operation_label($r['game_name'], $r['result_operator']),
                'difficulty' => (int) $r['difficulty'], 'tipo' => $r['tipo'], 'origem' => $r['origem'], 'motivo' => $r['motivo'],
                'status' => $r['status'], 'tentativas' => (int) $r['tentativas'],
                'created_at' => $r['created_at'], 'completed_at' => $r['completed_at'],
            ];
        }, $rows);
    }

    /**
     * Chamado depois de gravar uma jogada (Save.php / GameResult_service): a jogada
     * com a mesma configuração do exercício pendente mais antigo conta como tentativa;
     * acerto conclui o exercício.
     */
    public function register_game_attempt(int $studentId, string $gameName, string $operator, int $difficulty, string $result, ?int $gameResultId, string $mode = ''): void {
        $db = $this->CI->db;
        $q = $db->where('student_id', $studentId)->where('status', 'pendente')
                ->where('game_name', $gameName)->where('result_operator', $operator)->where('difficulty', $difficulty);
        if ($mode === 'a' || $mode === 'b') $q->where('game_mode', $mode); // exercício de avanço usa o modo 'b'
        $ex = $q->order_by('id', 'ASC')->limit(1)->get('adaptive_exercises')->row_array();
        if (!$ex) return;
        $upd = ['tentativas' => (int) $ex['tentativas'] + 1];
        if ($result === 'hit') {
            $upd += ['status' => 'concluido', 'game_result_id' => $gameResultId, 'completed_at' => date('Y-m-d H:i:s')];
        }
        $db->where('id', $ex['id'])->update('adaptive_exercises', $upd);
    }

    private function _operation_label(string $gameName, string $operator): string {
        if ($gameName === 'mixedOne' && $operator === 'mixed') return 'Frações mistas';
        if ($gameName === 'planeOne') {
            if ($operator === 'first') return 'Plano cartesiano — 1º quadrante';
            if ($operator === 'full') return 'Plano cartesiano — 4 quadrantes';
            if ($operator === 'plane') return 'Plano cartesiano';
        }
        return self::OPERATOR_LABELS[$operator] ?? $operator;
    }

    public function dismiss_game_exercise(int $studentId, int $exerciseId): bool {
        $this->CI->db->where('id', $exerciseId)->where('student_id', $studentId)->where('status', 'pendente')
                     ->update('adaptive_exercises', ['status' => 'dispensado']);
        return $this->CI->db->affected_rows() > 0;
    }

    // ═══ Etapas de aprendizagem de cada conceito (regras de progressão) ═══════

    /** Acertos para concluir uma etapa (uma rodada completa do jogo). */
    const STAGE_ITEMS = 4;
    /** Conceitos de frações com jogo, na ordem pedagógica pedida: adição, subtração, equivalência, divisão, multiplicação, plano/reta, mistas. */
    const STAGE_ORDER = ['plus', 'minus', 'equal', 'divide', 'times', 'plane', 'fractions_mixed'];
    const RESULT_ALIASES = ['divide' => ['divide', 'div']];

    const STAGE_RULES = [
        'Cada conceito tem 3 etapas (níveis 1, 2 e 3 do jogo); a etapa 4 é gerada a pedido, com atividades mais complexas.',
        'A etapa 1 está sempre disponível. Etapa concluída = todos os exercícios resolvidos (%d acertos).',
        'Com erros na etapa 1, você só pode ir para a etapa 2 depois de concluir a 1; a etapa 3 só abre depois de concluir a 2.',
        'Se concluir a etapa 1 sem nenhum erro, você escolhe: fazer a etapa 2 ou ir direto para a 3.',
        'Terminou uma etapa sem erros? Peça exercícios mais avançados: o sistema gera a etapa 4 do mesmo conceito.',
        'Teve erros? Entenda-os com o Tutor IA; depois de superá-los, peça exercícios personalizados e resolva-os com o tutor ou sozinho.',
    ];

    /** Acertos e erros por etapa (1–3) de um conceito, somando os jogos/operações do catálogo. */
    private function _stage_counts(int $studentId, string $opKey): array {
        $pairs = [];
        foreach (self::GAME_CATALOG[$opKey] ?? [] as [$game, $menuOp, $maxLvl, $nome, $resultOp]) {
            foreach (self::RESULT_ALIASES[$resultOp] ?? [$resultOp] as $o) $pairs[$game . '|' . $o] = [$game, $o];
        }
        $out = [1 => ['hits' => 0, 'erros' => 0], 2 => ['hits' => 0, 'erros' => 0], 3 => ['hits' => 0, 'erros' => 0]];
        if (!$pairs) return $out;
        $cond = []; $bind = [$studentId];
        foreach ($pairs as [$g, $o]) { $cond[] = '(game_name = ? AND operator = ?)'; $bind[] = $g; $bind[] = $o; }
        $rows = $this->CI->db->query(
            'SELECT LEAST(GREATEST(COALESCE(game_difficulty, 1), 1), 3) AS etapa, result, COUNT(*) AS n FROM game_results
              WHERE student_id = ? AND (' . implode(' OR ', $cond) . ') GROUP BY etapa, result', $bind
        )->result_array();
        foreach ($rows as $r) $out[(int) $r['etapa']][$r['result'] === 'hit' ? 'hits' : 'erros'] += (int) $r['n'];
        return $out;
    }

    /**
     * Plano de etapas por conceito: conceitos, pré-requisitos e, em cada etapa, o que o aluno pode fazer agora.
     * Regras: ver STAGE_RULES. Só lê game_results, error_patterns e adaptive_exercises (nada fixo).
     */
    public function stage_plan(int $studentId): array {
        $db = $this->CI->db;
        $state = $this->student_state($studentId);
        $byId = array_column($state['conceitos'], null, 'concept_id');
        $playable = $this->_playable_concepts(); // concept_id => chave da operação

        $pend = []; $sup = [];
        foreach ($db->query('SELECT concept_id, status, COUNT(*) AS n FROM error_patterns WHERE student_id = ? AND concept_id IS NOT NULL GROUP BY concept_id, status', [$studentId])->result_array() as $r) {
            if ($r['status'] === 'superado') $sup[(int) $r['concept_id']] = (int) $r['n'];
            else $pend[(int) $r['concept_id']] = ($pend[(int) $r['concept_id']] ?? 0) + (int) $r['n'];
        }
        $exs = [];
        foreach ($this->list_game_exercises($studentId) as $e) if ($e['concept_id']) $exs[$e['concept_id']][] = $e;

        $base = function (int $cid) use (&$base, $byId): array { // pré-requisitos em cadeia, mais básicos primeiro
            $seen = [];
            $walk = function (int $id) use (&$walk, &$seen, $byId) {
                foreach ($byId[$id]['pre_requisitos'] ?? [] as $p) {
                    if (isset($seen[$p['concept_id']])) continue;
                    $walk($p['concept_id']);
                    $seen[$p['concept_id']] = $p['label'];
                }
            };
            $walk($cid);
            return array_values($seen);
        };

        $byKey = array_flip($playable);
        $out = [];
        foreach (self::STAGE_ORDER as $key) {
            $cid = $byKey[$key] ?? null;
            if ($cid === null || !isset($byId[$cid])) continue;
            $c = $byId[$cid];
            $game = self::GAME_CATALOG[$key][0] ?? null;
            $cnt = $this->_stage_counts($studentId, $key);
            $e = [];
            foreach ([1, 2, 3] as $n) {
                $h = $cnt[$n]['hits']; $er = $cnt[$n]['erros'];
                $e[$n] = ['etapa' => $n, 'acertos' => $h, 'erros' => $er, 'meta' => self::STAGE_ITEMS, 'faltam' => max(0, self::STAGE_ITEMS - $h),
                          'concluida' => $h >= self::STAGE_ITEMS, 'sem_erros' => $h >= self::STAGE_ITEMS && $er === 0, 'iniciada' => $h + $er > 0];
            }
            $e[1]['disponivel'] = true;
            $e[2]['disponivel'] = $e[1]['concluida'];
            $e[3]['disponivel'] = $e[2]['concluida'] || $e[1]['sem_erros'];
            $e[1]['motivo'] = null;
            $e[2]['motivo'] = $e[2]['disponivel'] ? ($e[1]['sem_erros'] ? 'Você concluiu a etapa 1 sem erros: pode fazer a etapa 2 ou ir direto para a 3.' : null)
                : 'Conclua todos os exercícios da etapa 1 para liberar a etapa 2.';
            $e[3]['motivo'] = $e[3]['disponivel'] ? ($e[1]['sem_erros'] && !$e[2]['concluida'] ? 'Liberada porque a etapa 1 foi concluída sem erros.' : null)
                : ($e[1]['concluida'] ? 'Com erros na etapa 1, conclua a etapa 2 para liberar a etapa 3.' : 'Conclua a etapa 1 (e a 2) para liberar a etapa 3.');
            foreach ([1, 2, 3] as $n) {
                $x = &$e[$n];
                $x['estado'] = !$x['disponivel'] ? 'bloqueada' : ($x['sem_erros'] ? 'concluida_sem_erros' : ($x['concluida'] ? 'concluida' : ($x['iniciada'] ? 'em_andamento' : 'disponivel')));
                $x['jogo'] = $game ? ['game_name' => $game[0], 'operation' => $game[1], 'nivel' => $n, 'nome' => $game[3]] : null;
                unset($x);
            }

            $avPend = array_values(array_filter($exs[$cid] ?? [], function ($x) { return $x['tipo'] === 'avanco' && $x['status'] === 'pendente'; }));
            $avDone = count(array_filter($exs[$cid] ?? [], function ($x) { return $x['tipo'] === 'avanco' && $x['status'] === 'concluido'; }));
            $limpa = (bool) array_filter($e, function ($x) { return $x['sem_erros']; });
            $e4 = ['etapa' => 4, 'avancada' => true, 'exercicios' => $avPend, 'concluidos' => $avDone,
                   'pode_solicitar' => $limpa && !$avPend,
                   'estado' => $avPend ? 'gerada' : ($limpa ? ($avDone ? 'concluida' : 'solicitavel') : 'bloqueada'),
                   'motivo' => $limpa ? null : 'Termine uma etapa sem nenhum erro para pedir exercícios mais avançados (etapa 4).'];

            $erros = array_sum(array_column($cnt, 'erros'));
            $pendT = $pend[$cid] ?? 0; $supT = $sup[$cid] ?? 0;
            $pers = array_values(array_filter($exs[$cid] ?? [], function ($x) { return $x['tipo'] !== 'avanco' && $x['status'] === 'pendente'; }));
            if ($erros === 0 && !$pendT && !$supT) $pe = 'sem_erros';
            elseif ($pendT > 0 || $supT === 0) $pe = 'resolver_no_tutor';
            else $pe = 'liberado';
            if ($pers && $pe === 'liberado') $pe = 'gerados';
            $personalizados = ['estado' => $pe, 'erros' => $erros, 'pendentes_tutor' => $pendT, 'superados' => $supT, 'exercicios' => $pers,
                'pode_solicitar' => $pe === 'liberado',
                'motivo' => $pe === 'resolver_no_tutor' ? 'Resolva primeiro os exercícios do Tutor IA para entender seus erros; depois você poderá gerar exercícios personalizados.' : null];

            $atual = 1;
            foreach ([1, 2, 3] as $n) if ($e[$n]['disponivel'] && !$e[$n]['concluida']) { $atual = $n; break; } else $atual = $n;
            $pre = array_map(function ($p) {
                return ['concept_id' => $p['concept_id'], 'label' => $p['label'], 'dominio' => $p['dominio'],
                        'situacao' => $p['dominio'] === null ? 'nao_medido' : ($p['dominio'] >= self::READY ? 'atendido' : 'nao_atendido')];
            }, $c['pre_requisitos']);
            $out[] = ['concept_id' => $cid, 'chave' => $key, 'label' => $c['label'], 'explicacao' => $c['explicacao'], 'dominio' => $c['dominio'],
                'pre_requisitos' => $pre, 'base' => $base($cid), 'jogo' => $game ? ['game_name' => $game[0], 'operation' => $game[1], 'nome' => $game[3]] : null,
                'etapas' => array_values($e), 'etapa4' => $e4, 'personalizados' => $personalizados, 'etapa_atual' => $atual,
                'concluidas' => count(array_filter($e, function ($x) { return $x['concluida']; }))];
        }
        return ['student_id' => $studentId, 'itens_por_etapa' => self::STAGE_ITEMS,
                'regras' => array_map(function ($r) { return sprintf($r, self::STAGE_ITEMS); }, self::STAGE_RULES), 'conceitos' => $out];
    }

    /** Teto de etapa (nível) liberado por jogo/operação, para o menu do jogo: "game|op" => 1..3 (null = sem teto). */
    public function stage_caps(int $studentId): array {
        $caps = [];
        foreach ($this->stage_plan($studentId)['conceitos'] as $c) {
            $max = 1;
            foreach ($c['etapas'] as $e) if ($e['disponivel']) $max = $e['etapa'];
            foreach (self::GAME_CATALOG[$c['chave']] ?? [] as [$game, $menuOp, $maxLvl, $nome, $resultOp]) {
                $caps[$game . '|' . $menuOp] = $max >= 3 ? null : $max;
                foreach (self::RESULT_ALIASES[$resultOp] ?? [$resultOp] as $o) $caps[$game . '|' . $o] = $max >= 3 ? null : $max;
            }
        }
        return $caps;
    }

    /**
     * O aluno pede a etapa 4 ('avancada') ou exercícios personalizados ('personalizada') de um conceito.
     * Valida as regras no servidor; cria os exercícios em adaptive_exercises (aparecem no jogo e na Trilha).
     */
    public function stage_request(int $studentId, int $conceptId, string $acao): array {
        $plan = $this->stage_plan($studentId);
        $c = null;
        foreach ($plan['conceitos'] as $x) if ($x['concept_id'] === $conceptId) $c = $x;
        if (!$c) throw new Api_exception('NOT_FOUND', 'Conceito sem etapas de jogo', 404);
        $db = $this->CI->db;
        $catalog = self::GAME_CATALOG[$c['chave']] ?? [];
        $pending = $db->where('student_id', $studentId)->where('status', 'pendente')->get('adaptive_exercises')->result_array();
        $taken = [];
        foreach ($pending as $p) $taken[$p['game_name'] . '|' . $p['game_operation'] . '|' . $p['difficulty'] . '|' . $p['game_mode']] = true;
        if (count($pending) >= self::MAX_PENDING_EXERCISES) throw new Api_exception('LIMIT', 'Você já tem muitos exercícios pendentes: resolva alguns antes de pedir novos.', 422);

        if ($acao === 'avancada') {
            if (!$c['etapa4']['pode_solicitar']) throw new Api_exception('RULE', $c['etapa4']['motivo'] ?: 'Já existem exercícios da etapa 4 pendentes neste conceito.', 422);
            foreach ($catalog as [$game, $menuOp, $maxLvl, $nome, $resultOp]) {
                $ladder = $this->_complexity_ladder($maxLvl);
                $best = -1;
                $rows = $db->select('game_mode, game_difficulty')->where(['student_id' => $studentId, 'game_name' => $game, 'operator' => $resultOp, 'result' => 'hit'])->get('game_results')->result_array();
                foreach ($rows as $r) { $mode = $r['game_mode'] === 'b' ? 'b' : 'a'; $lv = max(1, min($maxLvl, (int) $r['game_difficulty'])); $best = max($best, ($mode === 'b' ? $maxLvl : 0) + $lv - 1); }
                $best = max($best, $maxLvl - 1); // etapa 4 = acima das 3 etapas: variante inversa (modo B), de nível crescente
                for ($i = $best + 1; $i < count($ladder); $i++) {
                    [$mode, $level] = $ladder[$i];
                    if (isset($taken["$game|$menuOp|$level|$mode"])) continue;
                    $db->insert('adaptive_exercises', ['student_id' => $studentId, 'concept_id' => $conceptId, 'game_name' => $game, 'game_mode' => $mode,
                        'game_operation' => $menuOp, 'result_operator' => $resultOp, 'difficulty' => $level, 'tipo' => 'avanco', 'origem' => 'trilha',
                        'motivo' => mb_substr(sprintf('Etapa 4 de «%s»: você terminou uma etapa sem erros e pediu exercícios mais avançados (%s, nível %d%s).', $c['label'], $nome, $level, $mode === 'b' ? ', variante inversa' : ''), 0, 300)]);
                    return $this->stage_plan($studentId);
                }
            }
            throw new Api_exception('RULE', 'Você já fez todos os degraus de complexidade disponíveis neste conceito. Parabéns!', 422);
        }
        if ($acao === 'personalizada') {
            if (!$c['personalizados']['pode_solicitar']) throw new Api_exception('RULE', $c['personalizados']['motivo'] ?: 'Neste momento não há exercícios personalizados a gerar para este conceito.', 422);
            $stage = 1;
            foreach ($c['etapas'] as $e) if ($e['erros'] > 0) $stage = $e['etapa'];
            foreach ($catalog as [$game, $menuOp, $maxLvl, $nome, $resultOp]) {
                $level = min($maxLvl, $stage);
                if (isset($taken["$game|$menuOp|$level|a"])) continue;
                $db->insert('adaptive_exercises', ['student_id' => $studentId, 'concept_id' => $conceptId, 'game_name' => $game, 'game_mode' => 'a',
                    'game_operation' => $menuOp, 'result_operator' => $resultOp, 'difficulty' => $level, 'tipo' => 'reforco', 'origem' => 'trilha',
                    'motivo' => mb_substr(sprintf('Exercício personalizado de «%s»: você superou os erros com o Tutor IA. Resolva com a ajuda do tutor ou sozinho (%s, nível %d).', $c['label'], $nome, $level), 0, 300)]);
                return $this->stage_plan($studentId);
            }
            throw new Api_exception('LIMIT', 'Já existe um exercício pendente com esta configuração.', 422);
        }
        throw new Api_exception('VALIDATION_ERROR', 'Ação inválida', 400);
    }

    // ═══ Minha Aprendizagem: visão geral da Trilha (reaproveita BKT + Graph KT; nada é calculado em dobro) ═══

    /**
     * Dados do painel «Minha Aprendizagem»: indicadores, mapa de conceitos (dominado / em aprendizagem /
     * recomendado / bloqueado, mais «ainda não iniciado»), próxima atividade, o que já domina, o que precisa de
     * atenção, evolução, conquistas. Tudo vem do estado já calculado (student_state / trail_plan), de
     * game_results, error_patterns e adaptive_exercises — sem valores fixos.
     */
    public function learning_overview(int $studentId): array {
        $db = $this->CI->db;
        $state = $this->student_state($studentId);
        $trail = $this->trail_plan($studentId, $state);
        $byId = array_column($state['conceitos'], null, 'concept_id');
        $this->CI->load->library('services/DashboardStats_service', null, 'ovStats');
        $stats = $this->CI->ovStats->stats_for([$studentId]);

        // Erros do aluno por conceito (tutor): pendentes e superados
        $errPend = []; $errSup = [];
        foreach ($db->query(
            "SELECT concept_id, status, COUNT(*) AS n, MAX(resolved_at) AS resolvido FROM error_patterns
              WHERE student_id = ? AND concept_id IS NOT NULL GROUP BY concept_id, status", [$studentId]
        )->result_array() as $r) {
            if ($r['status'] === 'superado') $errSup[(int) $r['concept_id']] = ['n' => (int) $r['n'], 'em' => $r['resolvido']];
            else $errPend[(int) $r['concept_id']] = ($errPend[(int) $r['concept_id']] ?? 0) + (int) $r['n'];
        }
        // Exercícios do jogo pendentes por conceito
        $exByConcept = [];
        foreach ($this->list_game_exercises($studentId) as $e) {
            if ($e['status'] === 'pendente' && $e['concept_id']) {
                $exByConcept[$e['concept_id']][] = ['id' => $e['id'], 'jogo' => $e['jogo'], 'operacao' => $e['operacao'], 'nivel' => $e['difficulty'], 'tipo' => $e['tipo']];
            }
        }
        // Sequência de dias com atividade
        $days = array_column($db->query("SELECT DISTINCT DATE(created_at) AS d FROM game_results WHERE student_id = ? ORDER BY d DESC LIMIT 120", [$studentId])->result_array(), 'd');
        [$streak, $bestStreak] = $this->_streaks($days);

        $current = $trail['proxima']['concept_id'] ?? null;
        $recommended = array_flip(array_slice(array_column($state['proximos_passos'], 'concept_id'), 0, 2));
        if ($current) $recommended[$current] = true;

        $cards = []; $count = ['dominado' => 0, 'aprendizagem' => 0, 'recomendado' => 0, 'bloqueado' => 0, 'nao_iniciado' => 0];
        foreach ($trail['percurso'] as $step) {
            $cid = $step['concept_id'];
            $c = $byId[$cid];
            if ($c['categoria'] === 'dominado') $estado = 'dominado';
            elseif (in_array($c['categoria'], ['desenvolvimento', 'dificuldade'], true)) $estado = 'aprendizagem';
            elseif (isset($recommended[$cid])) $estado = 'recomendado';
            elseif ($c['status'] === 'bloqueado') $estado = 'bloqueado';
            else $estado = 'nao_iniciado';
            $count[$estado]++;

            $game = $c['jogavel'] ? (self::GAME_CATALOG[$c['jogavel']][0] ?? null) : null;
            $nivel = $game ? min($game[2], max(1, $c['dominio'] === null ? 1 : $this->_difficulty($c['efetivo']))) : null;
            $erros30 = (int) ($c['erros_30d'] ?? 0);
            $pend = $errPend[$cid] ?? 0;
            $dependents = [];
            foreach ($byId as $o) foreach ($o['pre_requisitos'] as $pr) if ($pr['concept_id'] === $cid) $dependents[] = $o['label'];
            $cards[] = [
                'concept_id' => $cid, 'label' => $c['label'], 'level' => $c['level'], 'estado' => $estado,
                'proximo' => $current === $cid,
                'dominio' => $c['dominio'], 'exercicios' => (int) $c['opportunities'],
                'erros_30d' => $erros30, 'erros_pendentes' => $pend,
                'dificuldade' => $c['categoria'] === 'dificuldade' || $erros30 >= 2 || $pend > 0,
                'objetivo' => $step['objetivo'], 'explicacao' => $c['explicacao'],
                'p_acerto' => $c['previsao']['p_acerto'] ?? null, 'tendencia' => $c['tendencia'],
                'pre_requisitos' => array_map(function ($p) {
                    return ['concept_id' => $p['concept_id'], 'label' => $p['label'], 'dominio' => $p['dominio'],
                            'situacao' => $p['dominio'] === null ? 'nao_medido' : ($p['dominio'] >= self::READY ? 'atendido' : 'nao_atendido')];
                }, $c['pre_requisitos']),
                'dependentes' => array_values(array_unique($dependents)),
                'jogo' => $game ? ['game_name' => $game[0], 'operation' => $game[1], 'nivel' => $nivel, 'nome' => $game[3]] : null,
                'exercicios_pendentes' => $exByConcept[$cid] ?? [],
                'superado_em' => $errSup[$cid]['em'] ?? null,
                'serie' => array_map(function ($s) { return ['p' => $s['p'], 'result' => $s['result'], 'at' => $s['at']]; }, $c['serie']),
            ];
        }

        // O que precisa de atenção: erros pendentes, dificuldades recorrentes, domínio baixo, pré-requisito frágil
        $atencao = [];
        foreach ($cards as $k) {
            $fracos = array_values(array_filter($k['pre_requisitos'], function ($p) { return $p['situacao'] === 'nao_atendido'; }));
            if ($k['estado'] === 'dominado' && !$k['erros_pendentes']) continue;
            if (!($k['dificuldade'] || ($k['dominio'] !== null && $k['dominio'] < self::READY) || ($fracos && $k['dominio'] !== null))) continue;
            $msg = $k['erros_pendentes']
                ? sprintf('Você tem %d erro(s) em «%s» para entender melhor. O Tutor IA ajuda você, passo a passo, e depois você tenta de novo no jogo.', $k['erros_pendentes'], $k['label'])
                : ($fracos
                    ? sprintf('«%s» fica mais fácil depois de rever «%s», que é a base dele. Uma partida curta já ajuda.', $k['label'], $fracos[0]['label'])
                    : sprintf('«%s» ainda está em construção: com mais um pouco de prática você chega lá.', $k['label']));
            $atencao[] = ['concept_id' => $k['concept_id'], 'label' => $k['label'], 'dominio' => $k['dominio'], 'erros_30d' => $k['erros_30d'],
                          'erros_pendentes' => $k['erros_pendentes'], 'prerequisitos_fracos' => array_column($fracos, 'label'),
                          'exercicios_pendentes' => count($k['exercicios_pendentes']), 'mensagem' => $msg,
                          'tutor' => $k['erros_pendentes'] > 0, 'jogo' => $k['jogo']];
        }
        usort($atencao, function ($a, $b) { return [$b['erros_pendentes'], $b['erros_30d']] <=> [$a['erros_pendentes'], $a['erros_30d']]; });

        // Conquistas (valorizam a aprendizagem: domínio, dificuldades superadas, constância — não só a quantidade)
        $total = (int) $stats['total_attempts'];
        $hitRate = $total ? $stats['total_hits'] / $total : null;
        $dominados = $count['dominado'];
        $superados = count($errSup);
        $m = function (string $id, string $nome, string $desc, $atual, $meta) {
            return ['id' => $id, 'nome' => $nome, 'descricao' => $desc, 'atual' => min($atual, $meta), 'meta' => $meta, 'conquistada' => $atual >= $meta];
        };
        $medalhas = [
            $m('primeiro_dominio', 'Primeiro domínio', 'Dominou o primeiro conceito.', $dominados, 1),
            $m('tres_dominios', 'Construtor de bases', 'Dominou 3 conceitos.', $dominados, 3),
            $m('cinco_dominios', 'Mestre das frações', 'Dominou 5 conceitos.', $dominados, 5),
            $m('metade_trilha', 'Metade do caminho', 'Concluiu metade da trilha.', (int) round(($trail['estado']['progresso'] ?? 0) * 100), 50),
            $m('superou_dificuldade', 'Virou o jogo', 'Superou uma dificuldade com o Tutor IA ou no jogo.', $superados, 1),
            $m('tres_dificuldades', 'Persistente', 'Superou 3 dificuldades.', $superados, 3),
            $m('sequencia_3', 'Constância', 'Estudou 3 dias seguidos.', $bestStreak, 3),
            $m('sequencia_7', 'Semana de estudo', 'Estudou 7 dias seguidos.', $bestStreak, 7),
            $m('pratica_20', 'Mãos à obra', 'Resolveu 20 exercícios.', $total, 20),
            $m('precisao', 'Pontaria certa', 'Taxa de acerto de 80% ou mais, com pelo menos 20 exercícios.', ($total >= 20 && $hitRate >= 0.8) ? 1 : 0, 1),
        ];
        $conq = count(array_filter($medalhas, function ($x) { return $x['conquistada']; }));
        if ($total === 0) $msg = 'Bem-vindo! Comece pela sua próxima atividade: cada partida mostra ao sistema o que você já sabe.';
        elseif ($atencao && $atencao[0]['erros_pendentes']) $msg = 'Você está no caminho! Que tal entender o seu último erro com o Tutor IA e tentar de novo?';
        elseif ($streak >= 3) $msg = sprintf('%d dias seguidos estudando: continue assim!', $streak);
        elseif ($dominados > 0) $msg = sprintf('Você já domina %d conceito(s). Cada passo conta — siga para a próxima atividade.', $dominados);
        else $msg = 'Bom começo! Quanto mais você pratica, mais o sistema ajusta a trilha ao seu ritmo.';

        return [
            'student_id' => $studentId,
            'indicadores' => [
                'progresso' => $trail['estado']['progresso'], 'concluidas' => $trail['estado']['concluidas'], 'total' => $trail['estado']['total'],
                'dominados' => $dominados, 'em_aprendizagem' => $count['aprendizagem'],
                'nao_iniciados' => (int) ($state['resumo']['categorias']['nao_praticado'] ?? 0),
                'exercicios' => $total, 'acertos' => (int) $stats['total_hits'], 'taxa_acerto' => $hitRate === null ? null : round($hitRate, 3),
                'dominio_medio' => $state['resumo']['dominio_medio'], 'nivel' => $state['resumo']['nivel'],
                'sequencia' => $streak, 'melhor_sequencia' => $bestStreak,
                'dificuldades_superadas' => $superados, 'conquistas' => $conq, 'conquistas_total' => count($medalhas),
            ],
            'contagem_estados' => $count,
            'mapa' => $cards,
            'proxima' => ['atividade' => $trail['atividade'], 'proxima' => $trail['proxima']],
            'dominados' => array_values(array_filter($cards, function ($k) { return $k['estado'] === 'dominado'; })),
            'atencao' => $atencao,
            'evolucao' => [
                'periodos' => $stats['evolucao_periodos'],
                'conceitos' => array_values(array_map(function ($k) { return ['label' => $k['label'], 'dominio' => $k['dominio'], 'estado' => $k['estado']]; },
                    array_filter($cards, function ($k) { return $k['dominio'] !== null; }))),
                'superadas' => array_values(array_map(function ($k) { return ['label' => $k['label'], 'em' => $k['superado_em']]; },
                    array_filter($cards, function ($k) { return !empty($k['superado_em']); }))),
            ],
            'medalhas' => $medalhas,
            'mensagem' => $msg,
        ];
    }

    /** [sequência atual, melhor sequência] de dias seguidos com atividade ($days: 'Y-m-d' do mais recente ao mais antigo). */
    private function _streaks(array $days): array {
        if (!$days) return [0, 0];
        $set = array_flip($days);
        $best = 0; $run = 0; $prev = null;
        foreach (array_reverse($days) as $d) { // do mais antigo ao mais recente
            $run = ($prev !== null && strtotime($d) - strtotime($prev) === 86400) ? $run + 1 : 1;
            $best = max($best, $run);
            $prev = $d;
        }
        $today = date('Y-m-d'); $yest = date('Y-m-d', strtotime('-1 day'));
        $cur = 0;
        $d = isset($set[$today]) ? $today : (isset($set[$yest]) ? $yest : null);
        while ($d !== null && isset($set[$d])) { $cur++; $d = date('Y-m-d', strtotime($d . ' -1 day')); }
        return [$cur, $best];
    }
    public function next_activity(int $studentId): ?array {
        return $this->student_state($studentId)['proxima_atividade'];
    }

    /**
     * dominado     domínio medido ≥ 0,95 (nunca por estimativa)
     * bloqueado    pré-requisito com domínio medido < 0,6, ou (modelo validado)
     *              estimativa < 0,4 com ≥ 2 evidências
     * em_progresso domínio medido entre 0,6 e 0,95
     * a_verificar  nunca praticado, mas o grafo indica provável domínio — confirmar com uma atividade curta
     * pronto       pré-requisitos atendidos (ou sem dados contra), ainda por aprender
     */
    private function _status(int $id, array $v, bool $validated): string {
        $x = $v[$id];
        if ($x['dominio'] !== null && $x['dominio'] >= self::MASTERED) return 'dominado';
        foreach ($this->graph['prereqs'][$id] ?? [] as $pre) {
            $y = $v[$pre['id']];
            if ($y['dominio'] !== null && $y['dominio'] < self::READY) return 'bloqueado';
            if ($validated && $y['dominio'] === null && $y['estimativa'] !== null && $y['evidencias_grafo'] >= 2 && $y['estimativa'] < self::GAP) return 'bloqueado';
        }
        if ($x['dominio'] !== null) return $x['dominio'] >= self::READY ? 'em_progresso' : 'pronto';
        if ($x['estimativa'] !== null && $x['estimativa'] >= self::READY) return 'a_verificar';
        return 'pronto';
    }

    /** P(acerto) = P(L)(1−S) + (1−P(L))G com o valor efetivo; nº de exercícios até 0,95 pelo P(T). */
    public function predict(int $id, array $v): array {
        $p = $this->_p($id);
        $pL = $v[$id]['efetivo'];
        $sumW = 0; $sum = 0;
        foreach ($this->graph['prereqs'][$id] ?? [] as $pre) {
            $sumW += $pre['weight'];
            $sum  += $pre['weight'] * $v[$pre['id']]['efetivo'];
        }
        $n = 0;
        if ($pL < self::MASTERED && $p['p_t'] > 0) $n = (int) ceil(log((1 - self::MASTERED) / (1 - $pL)) / log(1 - $p['p_t']));
        return [
            'p_acerto' => round($this->_p_correct($pL, $p), 3),
            'prontidao' => $sumW > 0 ? round($sum / $sumW, 3) : 1.0,
            'exercicios_para_dominar' => max(0, $n),
        ];
    }

    // ═══ Diagnóstico da raiz do erro ═════════════════════════════════════════

    /**
     * Para um conceito com erros, percorre os pré-requisitos (até 4 níveis):
     * suspeita = (1 − valor) × peso do caminho, onde valor = domínio medido ou,
     * na falta dele, a estimativa do grafo (pesa metade se o modelo não estiver
     * validado). Prioriza lacunas medidas, depois as da "fronteira" (cujos
     * próprios pré-requisitos estão atendidos — por onde a recuperação começa).
     */
    public function diagnose(int $conceptId, array $v, bool $validated): array {
        $g = $this->graph();
        $node = $g['nodes'][$conceptId] ?? null;
        if (!$node) return [];

        $cands = [];
        foreach ($g['ancestors'][$conceptId] as $aid => $info) {
            $x = $v[$aid];
            if ($x['dominio'] !== null) { $val = $x['dominio']; $kind = 'direta'; $f = 1.0; }
            elseif ($x['estimativa'] !== null) { $val = $x['estimativa']; $kind = 'indicio_grafo'; $f = $validated ? 0.8 : 0.5; }
            elseif ($info['depth'] <= 2) { $val = $x['prior']; $kind = 'sem_dados'; $f = 0.3; }
            else continue;
            if ($val >= self::READY) continue;

            $frontier = true;
            foreach ($g['prereqs'][$aid] ?? [] as $pre) {
                $y = $v[$pre['id']];
                if (($y['dominio'] ?? $y['estimativa'] ?? 1) < self::READY) { $frontier = false; break; }
            }
            $cands[] = ['concept_id' => $aid, 'label' => $g['nodes'][$aid]['label'], 'valor' => round($val, 3),
                        'evidencia' => $kind, 'depth' => $info['depth'], 'fronteira' => $frontier,
                        'suspeita' => round((1 - $val) * $info['weight'] * $f, 3), 'path' => array_reverse($info['path'])];
        }
        $rank = ['direta' => 0, 'indicio_grafo' => 1, 'sem_dados' => 2];
        usort($cands, function ($a, $b) use ($rank) {
            return [$rank[$a['evidencia']], $a['fronteira'] ? 0 : 1, -$a['suspeita']] <=> [$rank[$b['evidencia']], $b['fronteira'] ? 0 : 1, -$b['suspeita']];
        });

        $own = $v[$conceptId];
        $root = $cands[0] ?? null;
        $labels = function (array $ids) use ($g) { return array_map(function ($i) use ($g) { return $g['nodes'][$i]['label']; }, $ids); };
        $nivel = function ($r) { return $r['depth'] === 1 ? 'direto' : "indireto ({$r['depth']} níveis abaixo)"; };

        if ($root && $root['evidencia'] === 'direta') {
            $veredito = 'pre_requisito';
            $txt = sprintf('O erro em "%s" provavelmente vem de "%s" — pré-requisito %s com domínio medido de %d%%. Reforçar "%s" primeiro deve destravar o caminho: %s.',
                $node['label'], $root['label'], $nivel($root), round($root['valor'] * 100), $root['label'], implode(' → ', $labels($root['path'])));
        } elseif ($root && $root['evidencia'] === 'indicio_grafo') {
            $veredito = 'indicio_pre_requisito';
            $txt = sprintf('Há indício (pelo grafo, %s) de que "%s" — pré-requisito %s — ainda não está consolidado (estimativa %d%%, não é domínio medido). Confirme com uma atividade curta de "%s" antes de concluir. Caminho: %s.',
                $validated ? 'modelo validado' : 'modelo ainda não validado', $root['label'], $nivel($root), round($root['valor'] * 100), $root['label'], implode(' → ', $labels($root['path'])));
        } elseif ($root) {
            $veredito = 'verificar_pre_requisito';
            $txt = sprintf('Não há dados sobre "%s" (pré-requisito %s de "%s"). Vale verificá-lo antes de concluir que a dificuldade está no próprio conceito. Caminho: %s.',
                $root['label'], $nivel($root), $node['label'], implode(' → ', $labels($root['path'])));
        } else {
            $veredito = 'proprio_conceito';
            $txt = sprintf('Os pré-requisitos de "%s" não mostram lacunas; a dificuldade parece estar no próprio conceito (domínio medido %s). Vale praticar "%s" com apoio do Tutor IA.',
                $node['label'], $own['dominio'] === null ? 'ainda sem dados' : round($own['dominio'] * 100) . '%', $node['label']);
        }

        return ['concept_id' => $conceptId, 'label' => $node['label'], 'dominio' => $own['dominio'], 'veredito' => $veredito,
                'raiz' => $root, 'caminho' => $root ? $labels($root['path']) : [$node['label']],
                'outros_suspeitos' => array_slice($cands, 1, 3), 'explicacao' => $txt];
    }

    // ═══ Trilha adaptativa em 6 componentes (grafo-conhecimento.html#trilha) ═

    /**
     * Plano da trilha do aluno, a partir do estado do BKT + Graph KT:
     *   estado      nível, progresso, etapas concluídas / por concluir, etapa atual
     *   percurso    sequência adaptativa (pré-requisitos primeiro) com o estado de cada etapa
     *   proxima     próximo conceito recomendado: objetivo, justificativa, pré-requisitos
     *   atividade   exercício, nível, tipo, objetivo e o link para iniciar
     *   seguintes   conteúdo seguinte e posterior, objetivos e condições para avançar
     *   ajustes     o que mudou após cada exercício, reorganização, pré-requisitos e dificuldade
     * Só o domínio MEDIDO conclui uma etapa; indício do grafo nunca conta como domínio.
     */
    public function trail_plan(int $studentId, ?array $state = null): array {
        $state = $state ?? $this->student_state($studentId); // $state: já calculado por quem chama (evita refazer o BKT/Graph KT)
        $g = $this->graph();
        $byId = array_column($state['conceitos'], null, 'concept_id');
        $desc = function ($id) use ($g) { return $g['nodes'][$id]['description'] ?? ''; };
        $objective = function ($c) use ($desc) {
            return trim($desc($c['concept_id'])) . ' Meta: domínio medido de ' . round(self::MASTERED * 100) . '% nas suas respostas.';
        };

        // Sequência: o que já foi dominado (por nível) e depois a trilha adaptativa (pré-requisitos primeiro)
        $done = array_values(array_filter($state['conceitos'], function ($c) { return $c['categoria'] === 'dominado'; }));
        usort($done, function ($a, $b) { return [$a['level'], $a['concept_id']] <=> [$b['level'], $b['concept_id']]; });
        $pending = array_map(function ($t) use ($byId) { return $byId[$t['concept_id']]; }, $state['trilha']);

        $next = $state['proxima_atividade'];
        $recommended = array_flip(array_column($state['proximos_passos'], 'concept_id'));
        $current = null;
        if ($next) $current = $byId[$next['concept_id']];
        if (!$current) foreach ($pending as $c) if ($c['dominio'] !== null) { $current = $c; break; }
        if (!$current && $pending) $current = $pending[0];

        $etapas = [];
        foreach (array_merge($done, $pending) as $i => $c) {
            if ($c['categoria'] === 'dominado') $estado = 'concluida';
            elseif ($current && $c['concept_id'] === $current['concept_id']) $estado = 'atual';
            elseif (in_array($c['categoria'], ['desenvolvimento', 'dificuldade'], true)) $estado = 'em_desenvolvimento';
            elseif (isset($recommended[$c['concept_id']])) $estado = 'recomendada';
            else $estado = 'proxima';
            $etapas[] = ['ordem' => $i + 1, 'concept_id' => $c['concept_id'], 'label' => $c['label'], 'level' => $c['level'],
                         'estado' => $estado, 'categoria' => $c['categoria'], 'dominio' => $c['dominio'],
                         'jogavel' => $c['jogavel'] !== null, 'objetivo' => $desc($c['concept_id'])];
        }
        $total = count($etapas);
        $concl = count($done);

        // 3 + 4. Próxima aprendizagem e atividade
        $proxima = null; $atividade = null;
        if ($current) {
            $prereqs = array_map(function ($p) {
                $ok = $p['dominio'] !== null && $p['dominio'] >= self::READY;
                return ['concept_id' => $p['concept_id'], 'label' => $p['label'], 'dominio' => $p['dominio'], 'estimativa' => $p['estimativa'],
                        'situacao' => $p['dominio'] === null ? 'nao_medido' : ($ok ? 'atendido' : 'nao_atendido')];
            }, $current['pre_requisitos']);
            $why = [];
            if ($next && $next['concept_id'] === $current['concept_id']) $why[] = $next['motivo'];
            foreach ($state['proximos_passos'] as $s) if ($s['concept_id'] === $current['concept_id']) $why[] = $s['motivo'];
            if ($current['erros_30d']) $why[] = sprintf('Você teve %d erro(s) neste conceito nos últimos 30 dias.', $current['erros_30d']);
            if ($current['estrutural']) $why[] = sprintf('É base para %d outro(s) conceito(s) da trilha.', $current['dependentes']);
            $proxima = ['concept_id' => $current['concept_id'], 'label' => $current['label'], 'objetivo' => $objective($current),
                        'dominio' => $current['dominio'], 'p_acerto' => $current['previsao']['p_acerto'],
                        'justificativa' => array_values(array_unique($why)) ?: ['É o próximo conceito na ordem da trilha: os pré-requisitos não mostram lacunas.'],
                        'pre_requisitos' => $prereqs];

            $op = $current['jogavel'];
            $lvl = $next && $next['concept_id'] === $current['concept_id'] ? $next['dificuldade']
                 : ($current['dominio'] === null ? 1 : $this->_difficulty($current['efetivo']));
            if ($current['dominio'] === null) $tipo = ['confirmacao', 'Confirmação', 'Medir se você já domina o conceito com uma partida curta.'];
            elseif ($current['categoria'] === 'dificuldade' || $current['erros_30d'] >= 2) { $tipo = ['reforco', 'Reforço', 'Consolidar o conceito num nível mais leve antes de avançar.']; $lvl = max(1, $lvl - 1); }
            elseif ($current['previsao']['p_acerto'] >= 0.6 && $current['previsao']['p_acerto'] <= 0.8) $tipo = ['desafio', 'Desafio na medida certa', 'Chance de acerto perto de 70%: desafiador sem ser frustrante.'];
            else $tipo = ['pratica', 'Prática', 'Praticar até o domínio medido chegar a 95%.'];
            $game = $op ? (self::GAME_CATALOG[$op][0] ?? null) : null;
            $falta = $current['previsao']['exercicios_para_dominar'];
            $atividade = [
                'concept_id' => $current['concept_id'], 'label' => $current['label'],
                'tipo' => $tipo[0], 'tipo_label' => $tipo[1], 'tipo_descricao' => $tipo[2],
                'jogavel' => (bool) $game,
                'jogo' => $game ? $game[3] : null, 'game_name' => $game ? $game[0] : null, 'game_operation' => $game ? $game[1] : null,
                'operacao' => $op ? (self::OPERATOR_LABELS[$op] ?? $op) : null,
                'nivel' => $game ? min($game[2], max(1, (int) $lvl)) : null,
                'objetivo' => $current['dominio'] === null
                    ? sprintf('Confirmar o domínio de "%s" (ainda não medido).', $current['label'])
                    : sprintf('Levar o domínio medido de "%s" de %d%% para %d%%%s.', $current['label'], round($current['dominio'] * 100), round(self::MASTERED * 100),
                              $falta > 0 ? sprintf(' — cerca de %d exercício(s) certo(s)', $falta) : ''),
                'materiais' => $this->_materials_for($current['label']),
            ];
        }

        // 5. Etapas seguintes (depois da atual, na ordem da trilha)
        $after = [];
        $seen = false;
        foreach ($pending as $c) {
            if ($current && $c['concept_id'] === $current['concept_id']) { $seen = true; continue; }
            if ($seen || !$current) $after[] = $c;
        }
        if ($current && !$seen) $after = array_values(array_filter($pending, function ($c) use ($current) { return $c['concept_id'] !== $current['concept_id']; }));
        $seguintes = [];
        foreach (array_slice($after, 0, 2) as $k => $c) {
            $cond = [];
            if ($current) $cond[] = sprintf('Concluir "%s" (domínio medido ≥ %d%%).', $current['label'], round(self::MASTERED * 100));
            foreach ($c['pre_requisitos'] as $p) {
                if ($p['dominio'] === null) $cond[] = sprintf('Praticar "%s" (pré-requisito ainda não medido).', $p['label']);
                elseif ($p['dominio'] < self::READY) $cond[] = sprintf('Reforçar "%s" — pré-requisito com %d%% (mínimo %d%%).', $p['label'], round($p['dominio'] * 100), round(self::READY * 100));
            }
            if (count($cond) <= 1) $cond[] = 'Pré-requisitos já atendidos.';
            $seguintes[] = ['posicao' => $k === 0 ? 'seguinte' : 'posterior', 'concept_id' => $c['concept_id'], 'label' => $c['label'],
                            'objetivo' => $objective($c), 'condicoes' => $cond, 'jogavel' => $c['jogavel'] !== null];
        }

        return [
            'student_id' => $studentId,
            'estado' => [
                'nivel' => $state['resumo']['nivel'], 'cobertura' => $state['resumo']['cobertura'] ?? null,
                'progresso' => $total ? round($concl / $total, 3) : 0,
                'concluidas' => $concl, 'por_concluir' => $total - $concl, 'total' => $total,
                'em_desenvolvimento' => count(array_filter($etapas, function ($e) { return in_array($e['estado'], ['atual', 'em_desenvolvimento'], true) && $e['dominio'] !== null; })),
                'atual' => $current ? ['concept_id' => $current['concept_id'], 'label' => $current['label'], 'dominio' => $current['dominio']] : null,
                'dominio_medio' => $state['resumo']['dominio_medio'],
            ],
            'percurso' => $etapas,
            'proxima' => $proxima,
            'atividade' => $atividade,
            'seguintes' => $seguintes,
            'ajustes' => $this->_trail_adjustments($studentId, $state, $byId),
        ];
    }

    /** 7. Ajuste: últimas respostas e o que mudaram; pré-requisitos a rever; dificuldade adaptada. */
    private function _trail_adjustments(int $studentId, array $state, array $byId): array {
        $rows = $this->CI->db->query(
            "SELECT h.concept_id, h.result, h.p_know_before, h.p_know_after, h.created_at, g.game_difficulty, g.operator
               FROM bkt_mastery_history h LEFT JOIN game_results g ON g.id = h.game_result_id
              WHERE h.student_id = ? ORDER BY h.created_at DESC, h.id DESC LIMIT 8",
            [$studentId]
        )->result_array();
        $band = function ($p) { return $p >= self::MASTERED ? 'dominado' : ($p >= self::READY ? 'em desenvolvimento' : 'com dificuldade'); };
        $atualizacoes = []; $mudancas = [];
        foreach ($rows as $r) {
            $cid = (int) $r['concept_id'];
            $b = (float) $r['p_know_before']; $a = (float) $r['p_know_after'];
            $change = $band($b) !== $band($a) ? sprintf('passou de "%s" para "%s"', $band($b), $band($a)) : null;
            $atualizacoes[] = ['label' => $byId[$cid]['label'] ?? '?', 'resultado' => $r['result'], 'antes' => round($b, 3), 'depois' => round($a, 3),
                               'variacao' => round($a - $b, 3), 'nivel' => $r['game_difficulty'] !== null ? (int) $r['game_difficulty'] : null,
                               'quando' => $r['created_at'], 'mudanca' => $change];
            if ($change) $mudancas[] = ($byId[$cid]['label'] ?? '?') . ' ' . $change;
        }

        $revisao = [];
        foreach ($state['conceitos'] as $c) {
            if ($c['prereq_nao_dominado']) {
                $revisao[] = ['label' => $c['label'], 'dominio' => $c['dominio'],
                              'motivo' => 'Pré-requisito de ' . implode(', ', $c['pre_requisito_de']) . ', ainda não dominado.'];
            }
        }
        foreach ($state['diagnosticos'] as $d) {
            if (in_array($d['veredito'], ['pre_requisito', 'indicio_pre_requisito'], true) && $d['raiz']) {
                $revisao[] = ['label' => $d['raiz']['label'], 'dominio' => $d['raiz']['evidencia'] === 'direta' ? $d['raiz']['valor'] : null,
                              'motivo' => sprintf('Raiz provável dos erros em "%s".', $d['label'])];
            }
        }
        $uniq = [];
        foreach ($revisao as $r) $uniq[$r['label']] = $uniq[$r['label']] ?? $r;

        $lastLevel = [];
        foreach ($this->CI->db->query(
            "SELECT operator, game_difficulty FROM game_results WHERE student_id = ? ORDER BY created_at DESC, id DESC", [$studentId]
        )->result_array() as $r) {
            if (!isset($lastLevel[$r['operator']])) $lastLevel[$r['operator']] = (int) $r['game_difficulty'];
        }
        $dificuldade = [];
        foreach ($state['conceitos'] as $c) {
            if (!$c['jogavel']) continue;
            $rec = $c['dominio'] === null ? 1 : $this->_difficulty($c['efetivo']);
            $game = self::GAME_CATALOG[$c['jogavel']][0] ?? null;
            $resultOperator = $game ? $game[4] : $c['jogavel'];
            $dificuldade[] = ['label' => $c['label'], 'operacao' => self::OPERATOR_LABELS[$c['jogavel']] ?? $c['jogavel'],
                              'dominio' => $c['dominio'], 'nivel_recomendado' => $rec, 'ultimo_nivel' => $lastLevel[$resultOperator] ?? null];
        }

        return [
            'atualizacoes' => $atualizacoes,
            'mudancas_de_estado' => $mudancas,
            'ordem_atual' => array_slice(array_column($state['trilha'], 'label'), 0, 6),
            'revisao_pre_requisitos' => array_values($uniq),
            'dificuldade' => $dificuldade,
            'regra_dificuldade' => 'Nível 1 com domínio abaixo de 50%, nível 2 entre 50% e 80%, nível 3 a partir de 80% (conceito ainda não medido começa no nível 1).',
        ];
    }

    // ═══ Análise de erros (grafo-conhecimento.html#erros) ════════════════════

    /** Tipos de dificuldade — regras sobre dados MEDIDOS, nunca palpite. */
    const DIFFICULTY_TYPES = [
        'compreensao' => ['Compreensão do conceito', 'Errou quando o domínio medido do conceito ainda estava baixo (< 40%): a ideia ainda não foi compreendida.'],
        'procedimento' => ['Aplicação do procedimento', 'Errou com domínio parcial (40–80%): entende a ideia, mas ainda erra ao aplicá-la.'],
        'deslize' => ['Deslize / distração', 'Errou algo que já vinha acertando (domínio ≥ 80% antes da resposta).'],
        'pressa' => ['Resposta apressada', 'Respondeu muito rápido em relação aos próprios acertos (≤ metade do tempo habitual).'],
        'tempo' => ['Tempo esgotado', 'O tempo acabou antes de responder.'],
        'nivel' => ['Dificuldade ao subir de nível', 'Errou num nível acima do mais alto em que já tinha acertado.'],
        'pre_requisito' => ['Lacuna em pré-requisito', 'Um pré-requisito do conceito tem domínio medido baixo — a raiz provável dos erros está nele.'],
    ];
    /** Tipos que descrevem o CONCEITO (contados por conceito), não cada resposta errada. */
    const CONCEPT_LEVEL_TYPES = ['pre_requisito'];

    /**
     * Análise de erros do aluno: taxas de erro/acerto por conceito, erros
     * recorrentes, tipos de dificuldade, relação com pré-requisitos (diagnose)
     * e recomendações — tudo calculado; o Llama só interpreta (GraphKtAdvisor).
     */
    public function error_analysis(int $studentId): array {
        $state = $this->student_state($studentId);
        $byId = array_column($state['conceitos'], null, 'concept_id');
        $val = $this->validate();
        [$v] = $this->_concept_values($studentId);

        $rows = $this->CI->db->query(
            "SELECT h.concept_id, h.result, h.p_know_before, h.created_at,
                    g.game_name, g.operator, g.game_difficulty, g.time_spent
               FROM bkt_mastery_history h
               JOIN game_results g ON g.id = h.game_result_id
              WHERE h.student_id = ?
              ORDER BY h.created_at, h.id",
            [$studentId]
        )->result_array();

        // tempo habitual de acerto (mediana) para detectar respostas apressadas
        $hitTimes = array_values(array_filter(array_map(function ($r) { return $r['result'] === 'hit' ? (int) $r['time_spent'] : 0; }, $rows)));
        sort($hitTimes);
        $median = $hitTimes ? $hitTimes[intdiv(count($hitTimes), 2)] : 0;
        $rushLimit = $median > 0 ? max(2, $median / 2) : 0;

        $names = [];
        foreach (self::GAME_CATALOG as $games) foreach ($games as $game) $names[$game[0]] = $game[3];

        $per = [];
        foreach ($rows as $r) {
            $cid = (int) $r['concept_id'];
            if (!isset($byId[$cid])) continue;
            $p = &$per[$cid];
            if ($p === null) $p = ['respostas' => 0, 'acertos' => 0, 'erros' => 0, 'tempo_esgotado' => 0, 'tipos' => [], 'config' => [],
                                   'nivel_max_acerto' => 0, 'seq' => 0, 'seq_max' => 0, 'ultimo_erro' => null,
                                   't_hit' => [], 't_err' => []];
            $p['respostas']++;
            if ((int) $r['time_spent'] > 0) $p[$r['result'] === 'hit' ? 't_hit' : 't_err'][] = (int) $r['time_spent'];
            $lvl = (int) $r['game_difficulty'];
            if ($r['result'] === 'hit') { $p['acertos']++; $p['seq'] = 0; $p['nivel_max_acerto'] = max($p['nivel_max_acerto'], $lvl); continue; }

            $p['erros']++;
            $p['seq']++;
            $p['seq_max'] = max($p['seq_max'], $p['seq']);
            $p['ultimo_erro'] = $r['created_at'];
            $key = $r['game_name'] . '|' . $r['operator'] . '|' . $lvl;
            $p['config'][$key] = ($p['config'][$key] ?? 0) + 1;

            $pk = (float) $r['p_know_before'];
            if ($r['result'] === 'timeout') { $type = 'tempo'; $p['tempo_esgotado']++; }
            elseif ($rushLimit && (int) $r['time_spent'] > 0 && (int) $r['time_spent'] <= $rushLimit) $type = 'pressa';
            elseif ($p['nivel_max_acerto'] > 0 && $lvl > $p['nivel_max_acerto']) $type = 'nivel';
            elseif ($pk >= 0.8) $type = 'deslize';
            elseif ($pk < 0.4) $type = 'compreensao';
            else $type = 'procedimento';
            $p['tipos'][$type] = ($p['tipos'][$type] ?? 0) + 1;
        }
        unset($p);

        $opLabel = self::OPERATOR_LABELS;
        $conceitos = []; $recorrentesAll = []; $tiposAll = [];
        foreach ($per as $cid => $p) {
            $c = $byId[$cid];

            // erros recorrentes: mesma configuração (jogo + operação + nível) errada 2+ vezes
            $rec = [];
            foreach ($p['config'] as $key => $n) {
                if ($n < 2) continue;
                [$gm, $op, $lvl] = explode('|', $key);
                $rec[] = ['jogo' => $names[$gm] ?? $gm, 'game_name' => $gm, 'operacao' => $this->_operation_label($gm, $op), 'nivel' => (int) $lvl, 'erros' => $n, 'conceito' => $c['label']];
            }
            usort($rec, function ($a, $b) { return $b['erros'] <=> $a['erros']; });

            // relação com os pré-requisitos (raiz provável do erro)
            $diag = $p['erros'] ? $this->diagnose($cid, $v, $val['validado']) : null;

            arsort($p['tipos']);
            $tipos = [];
            foreach ($p['tipos'] as $t => $n) {
                $tipos[] = ['tipo' => $t, 'label' => self::DIFFICULTY_TYPES[$t][0], 'descricao' => self::DIFFICULTY_TYPES[$t][1], 'n' => $n, 'escopo' => 'erro'];
                $tiposAll[$t] = ($tiposAll[$t] ?? 0) + $n;
            }
            // característica do conceito: pré-requisito com domínio medido baixo (n = 1 conceito)
            if ($diag && $diag['veredito'] === 'pre_requisito') {
                $tipos[] = ['tipo' => 'pre_requisito', 'label' => self::DIFFICULTY_TYPES['pre_requisito'][0],
                            'descricao' => self::DIFFICULTY_TYPES['pre_requisito'][1], 'n' => 1, 'escopo' => 'conceito'];
                $tiposAll['pre_requisito'] = ($tiposAll['pre_requisito'] ?? 0) + 1;
            }

            $item = [
                'concept_id' => $cid, 'label' => $c['label'], 'level' => $c['level'],
                'respostas' => $p['respostas'], 'acertos' => $p['acertos'], 'erros' => $p['erros'],
                'taxa_erro' => round($p['erros'] / $p['respostas'], 3), 'taxa_acerto' => round($p['acertos'] / $p['respostas'], 3),
                'erros_30d' => $c['erros_30d'], 'sequencia_max_erros' => $p['seq_max'], 'ultimo_erro' => $p['ultimo_erro'],
                'tempo_esgotado' => $p['tempo_esgotado'],
                'tempo_medio_acerto_s' => $p['t_hit'] ? round(array_sum($p['t_hit']) / count($p['t_hit']), 1) : null,
                'tempo_medio_erro_s' => $p['t_err'] ? round(array_sum($p['t_err']) / count($p['t_err']), 1) : null,
                'dominio' => $c['dominio'], 'categoria' => $c['categoria'],
                'recorrentes' => $rec, 'tipos' => $tipos,
                'pre_requisitos' => $c['pre_requisitos'],
                'relacao_pre_requisitos' => $diag ? ['veredito' => $diag['veredito'], 'explicacao' => $diag['explicacao'],
                                                     'caminho' => $diag['caminho'], 'raiz' => $diag['raiz'] ? $diag['raiz']['label'] : null] : null,
                'atividade' => $this->_activity_for($c),
                'materiais' => $p['erros'] ? $this->_materials_for($c['label']) : [],
            ];
            $item['recomendacoes'] = $this->_error_recommendations($item, $c);
            $conceitos[] = $item;
            foreach ($rec as $r) $recorrentesAll[] = $r;
        }
        usort($conceitos, function ($a, $b) { return [$b['taxa_erro'], $b['erros']] <=> [$a['taxa_erro'], $a['erros']]; });
        usort($recorrentesAll, function ($a, $b) { return $b['erros'] <=> $a['erros']; });
        arsort($tiposAll);

        $tot = array_sum(array_column($conceitos, 'respostas'));
        $err = array_sum(array_column($conceitos, 'erros'));
        return [
            'student_id' => $studentId,
            'resumo' => [
                'respostas' => $tot, 'erros' => $err, 'acertos' => $tot - $err,
                'tempo_esgotado' => array_sum(array_column($conceitos, 'tempo_esgotado')),
                'taxa_erro' => $tot ? round($err / $tot, 3) : null, 'taxa_acerto' => $tot ? round(($tot - $err) / $tot, 3) : null,
                'conceitos_com_erro' => count(array_filter($conceitos, function ($c) { return $c['erros'] > 0; })),
                'tempo_habitual_acerto_s' => $median ?: null,
            ],
            'conceitos' => $conceitos,
            'recorrentes' => array_slice($recorrentesAll, 0, 8),
            'tipos' => array_map(function ($t, $n) {
                return ['tipo' => $t, 'label' => self::DIFFICULTY_TYPES[$t][0], 'descricao' => self::DIFFICULTY_TYPES[$t][1], 'n' => $n,
                        'escopo' => in_array($t, self::CONCEPT_LEVEL_TYPES, true) ? 'conceito' : 'erro'];
            }, array_keys($tiposAll), $tiposAll),
            'relacoes' => array_values(array_map(function ($c) {
                return ['concept_id' => $c['concept_id'], 'label' => $c['label'], 'erros' => $c['erros']] + $c['relacao_pre_requisitos'];
            }, array_filter($conceitos, function ($c) { return $c['relacao_pre_requisitos'] !== null; }))),
        ];
    }

    /** Recomendações determinísticas para superar as dificuldades de um conceito. */
    private function _error_recommendations(array $a, array $c): array {
        $out = [];
        $rel = $a['relacao_pre_requisitos'];
        if ($rel && $rel['veredito'] === 'pre_requisito' && $rel['raiz']) {
            $out[] = sprintf('Reforce primeiro "%s": é a raiz provável dos erros em "%s" (caminho: %s).', $rel['raiz'], $a['label'], implode(' → ', $rel['caminho']));
        } elseif ($rel && in_array($rel['veredito'], ['indicio_pre_requisito', 'verificar_pre_requisito'], true) && $rel['raiz']) {
            $out[] = sprintf('Faça uma atividade curta de "%s" para confirmar se esse pré-requisito está consolidado.', $rel['raiz']);
        }
        foreach (array_slice($a['recorrentes'], 0, 1) as $r) {
            $out[] = sprintf('Você errou %d vezes em %s · %s · nível %d: refaça esse exercício%s até acertar.',
                $r['erros'], $r['jogo'], $r['operacao'], $r['nivel'], $r['nivel'] > 1 ? ' (comece pelo nível ' . ($r['nivel'] - 1) . ')' : '');
        }
        $types = array_column($a['tipos'], 'tipo');
        if (in_array('compreensao', $types, true)) $out[] = sprintf('Reveja a ideia de "%s" com o material de apoio e converse com o Tutor IA antes de voltar ao jogo.', $a['label']);
        if (in_array('procedimento', $types, true)) $out[] = 'Resolva devagar, passo a passo, e confira cada passo antes de confirmar a resposta.';
        if (in_array('deslize', $types, true) || in_array('pressa', $types, true)) $out[] = 'Você já sabe boa parte: leia o enunciado com calma e revise a resposta antes de confirmar.';
        if (in_array('tempo', $types, true)) $out[] = 'Pratique no nível 1 para ganhar confiança e ritmo antes de subir de nível.';
        if (in_array('nivel', $types, true)) $out[] = 'Consolide o nível anterior (acertos seguidos) antes de voltar ao nível mais alto.';
        if ($a['atividade']['tipo'] === 'jogo' && $a['categoria'] !== 'dominado') $out[] = 'Próxima prática sugerida: ' . $a['atividade']['texto'] . '.';
        if (!$out) $out[] = sprintf('Continue praticando "%s" — não há dificuldade relevante registrada.', $a['label']);
        return array_values(array_unique($out));
    }

    // ═══ Trilha, próximos passos e teste adaptativo ══════════════════════════

    private function _difficulty(float $pL): int { return $pL < 0.5 ? 1 : ($pL < 0.8 ? 2 : 3); }

    private function _next_steps(array $byId): array {
        // Primeiro o que já está em progresso (medido), depois o próximo conceito
        // da trilha e, no máximo, UMA confirmação de conceito só indicado pelo grafo.
        $order = ['em_progresso' => 0, 'pronto' => 1, 'a_verificar' => 2];
        $cands = array_filter($byId, function ($c) use ($order) { return isset($order[$c['status']]); });
        uasort($cands, function ($a, $b) use ($order) {
            return [$order[$a['status']], $a['jogavel'] ? 0 : 1, $a['level'], abs($a['previsao']['p_acerto'] - self::TARGET_P)]
               <=> [$order[$b['status']], $b['jogavel'] ? 0 : 1, $b['level'], abs($b['previsao']['p_acerto'] - self::TARGET_P)];
        });
        $picked = []; $verify = 0;
        foreach ($cands as $c) {
            if ($c['status'] === 'a_verificar' && $verify++ >= 1) continue;
            $picked[] = $c;
            if (count($picked) >= 4) break;
        }
        $out = [];
        foreach ($picked as $c) {
            if ($c['status'] === 'a_verificar') {
                $reason = sprintf('O grafo indica provável domínio (estimativa %d%%), mas ainda não foi medido: uma atividade curta confirma — sem isso não contamos como dominado.', round($c['estimativa'] * 100));
            } elseif ($c['status'] === 'em_progresso') {
                $reason = sprintf('Em progresso (%d%% medido); faltam cerca de %d exercício(s) para dominar.', round($c['dominio'] * 100), $c['previsao']['exercicios_para_dominar']);
            } else {
                $reason = 'Os pré-requisitos não mostram lacunas — é o próximo conceito natural da trilha.';
            }
            if ($c['estrutural']) $reason .= sprintf(' É base para %d outro(s) conceito(s).', $c['dependentes']);
            $out[] = ['concept_id' => $c['concept_id'], 'label' => $c['label'], 'status' => $c['status'],
                      'dominio' => $c['dominio'], 'estimativa' => $c['estimativa'], 'p_acerto' => $c['previsao']['p_acerto'],
                      'atividade' => $this->_activity_for($c), 'materiais' => $this->_materials_for($c['label']), 'motivo' => $reason];
        }
        return $out;
    }

    private function _activity_for(array $c): array {
        if ($c['jogavel']) {
            $d = $c['status'] === 'a_verificar' ? 1 : $this->_difficulty($c['efetivo']);
            $op = self::OPERATOR_LABELS[$c['jogavel']] ?? $c['jogavel'];
            return ['tipo' => 'jogo', 'operador' => $c['jogavel'], 'operador_label' => $op, 'dificuldade' => $d,
                    'texto' => $c['status'] === 'a_verificar' ? "Atividade curta de {$op} (nível 1) para confirmar" : "Jogar {$op} no nível {$d}"];
        }
        return ['tipo' => 'estudo', 'texto' => 'Estudar o material de apoio e pedir ao Tutor IA um exercício sobre "' . $c['label'] . '"'];
    }

    /** Teste adaptativo: conceito jogável com P(acerto) mais próximo de 0,7 (máxima informação útil). */
    private function _adaptive_pick(array $byId): ?array {
        $best = null;
        foreach ($byId as $c) {
            if (!$c['jogavel'] || $c['status'] === 'dominado') continue;
            $score = abs($c['previsao']['p_acerto'] - self::TARGET_P) + ($c['status'] === 'bloqueado' ? 0.5 : 0);
            if ($best === null || $score < $best[0]) $best = [$score, $c];
        }
        if (!$best) return null;
        $c = $best[1];
        return ['concept_id' => $c['concept_id'], 'label' => $c['label'], 'operador' => $c['jogavel'],
                'operador_label' => self::OPERATOR_LABELS[$c['jogavel']] ?? $c['jogavel'],
                'dificuldade' => $this->_difficulty($c['efetivo']), 'p_acerto' => $c['previsao']['p_acerto'],
                'motivo' => sprintf('Chance de acerto estimada em %d%% — perto do ideal de %d%%: desafiador sem ser frustrante.',
                                    round($c['previsao']['p_acerto'] * 100), round(self::TARGET_P * 100))];
    }

    /** Ordem topológica dos conceitos não dominados (pré-requisitos antes). */
    private function _learning_path(array $byId): array {
        $g = $this->graph;
        $pending = array_filter($byId, function ($c) { return $c['status'] !== 'dominado'; });
        $in = [];
        foreach ($pending as $id => $_) {
            $in[$id] = count(array_filter($g['prereqs'][$id] ?? [], function ($p) use ($pending) { return isset($pending[$p['id']]); }));
        }
        $order = [];
        while ($in) {
            $ready = array_keys(array_filter($in, function ($d) { return $d === 0; })) ?: [array_key_first($in)];
            usort($ready, function ($a, $b) use ($byId) { return [$byId[$a]['level'], $byId[$a]['efetivo']] <=> [$byId[$b]['level'], $byId[$b]['efetivo']]; });
            $id = $ready[0];
            $order[] = ['concept_id' => $id, 'label' => $byId[$id]['label'], 'status' => $byId[$id]['status'], 'level' => $byId[$id]['level']];
            unset($in[$id]);
            foreach ($g['dependents'][$id] ?? [] as $d) if (isset($in[$d['id']])) $in[$d['id']]--;
        }
        return $order;
    }

    private function _explain_concept(array $c, bool $validated): string {
        if ($c['dominio'] !== null) {
            $t = sprintf('Domínio medido: %d%% (%d resposta(s) neste conceito).', round($c['dominio'] * 100), $c['opportunities']);
        } elseif ($c['estimativa'] !== null) {
            $t = sprintf('Ainda não praticado. Indício pelo grafo: %d%%, a partir de %d resposta(s) em %s — %s.',
                round($c['estimativa'] * 100), $c['evidencias_grafo'], implode(', ', $c['fontes_grafo']),
                $validated ? 'modelo validado' : 'modelo ainda não validado, usado só como indício');
        } else {
            $t = 'Ainda sem evidências.';
        }
        if ($c['status'] === 'bloqueado') {
            $miss = [];
            foreach ($c['pre_requisitos'] as $pr) {
                if ($pr['dominio'] !== null && $pr['dominio'] < self::READY) $miss[] = sprintf('%s %d%%', $pr['label'], round($pr['dominio'] * 100));
                elseif ($validated && $pr['dominio'] === null && $pr['estimativa'] !== null && $pr['estimativa'] < self::GAP) $miss[] = sprintf('%s ~%d%%', $pr['label'], round($pr['estimativa'] * 100));
            }
            $t .= ' Bloqueado até reforçar: ' . implode(', ', $miss) . '.';
        }
        $t .= sprintf(' Chance de acertar a próxima questão: %d%%.', round($c['previsao']['p_acerto'] * 100));
        if ($c['dominio'] !== null && $c['previsao']['exercicios_para_dominar'] > 0) {
            $t .= sprintf(' Cerca de %d exercício(s) para dominar.', $c['previsao']['exercicios_para_dominar']);
        }
        return $t;
    }

    private function _playable_concepts(): array {
        static $map = null;
        if ($map !== null) return $map;
        require_once APPPATH . 'libraries/domain/ErrorClassifier.php';
        $map = [];
        foreach (self::PLAYABLE_GAME_OPERATIONS as $key => [$gameName, $operator]) {
            $cid = ec_map_concept_id($this->CI->db->conn_id, $gameName, $operator);
            if ($cid !== null && !isset($map[$cid])) $map[$cid] = $key;
        }
        return $map;
    }

    private function _materials_for(string $label): array {
        $key = preg_replace('/^(Frações?|Conceito de|de)\s+/iu', '', $label);
        $key = trim(preg_replace('/\s+(de|e)\s+Frações?$/iu', '', $key)) ?: $label;
        $like = '%' . $this->CI->db->escape_like_str($key) . '%';
        $rows = $this->CI->db->query(
            "SELECT title, file_path, language FROM didactic_materials
              WHERE indexing_status <> 'error' AND (title LIKE ? OR topic LIKE ? OR subtopic LIKE ? OR keywords LIKE ?)
              ORDER BY (language = 'pt') DESC, id DESC LIMIT 2",
            [$like, $like, $like, $like]
        )->result_array();
        return array_map(function ($r) { return ['titulo' => $r['title'], 'lingua' => $r['language'], 'url' => static_url($r['file_path'])]; }, $rows);
    }

    // ═══ Dashboard do professor: visão de um grupo de alunos ══════════════════

    /**
     * Mesmo formato que o dashboard do estudante usa (state + perf), para um grupo de alunos.
     * Só conta domínio MEDIDO: a média de um conceito é a dos alunos que o praticaram
     * (o indício do grafo nunca entra). A "próxima atividade" aqui é a recomendação para a
     * turma: o conceito jogável com maior defasagem.
     */
    public function class_dashboard(array $studentIds): array {
        $g = $this->graph();
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds))));
        $playable = $this->_playable_concepts();

        $vals = [];
        $answers = [];
        if ($ids) {
            foreach ($this->repo->stored_mastery($ids) as $m) {
                if ((int) $m['opportunities'] > 0) $vals[(int) $m['concept_id']][] = (float) $m['p_know'];
            }
            $ph = implode(',', array_fill(0, count($ids), '?'));
            foreach ($this->CI->db->query(
                "SELECT concept_id, COUNT(*) AS respostas, SUM(result = 'hit') AS acertos
                   FROM bkt_mastery_history WHERE student_id IN ($ph) GROUP BY concept_id", $ids
            )->result_array() as $r) {
                $answers[(int) $r['concept_id']] = ['respostas' => (int) $r['respostas'], 'acertos' => (int) $r['acertos']];
            }
        }

        $conceitos = []; $perf = []; $cat = ['dominado' => 0, 'desenvolvimento' => 0, 'dificuldade' => 0];
        $measuredMeans = []; $measurable = [];
        foreach ($g['nodes'] as $id => $n) {
            $v = $vals[$id] ?? [];
            $mean = $v ? array_sum($v) / count($v) : null;
            $below = count(array_filter($v, function ($x) { return $x < self::READY; }));
            $conceitos[] = ['concept_id' => $id, 'label' => $n['label'], 'level' => $n['level'],
                            'dominio' => $mean === null ? null : round($mean, 3), 'alunos' => count($v), 'abaixo' => $below,
                            'jogavel' => $playable[$id] ?? null];
            if ($mean !== null) {
                $measuredMeans[$id] = $mean;
                $cat[$mean >= self::MASTERED ? 'dominado' : ($mean >= self::READY ? 'desenvolvimento' : 'dificuldade')]++;
            }
            if ($mean !== null || isset($playable[$id])) $measurable[$id] = $mean ?? 0.0;
            if (isset($answers[$id])) $perf[] = ['concept_id' => $id, 'label' => $n['label'], 'level' => $n['level']] + $answers[$id];
        }

        $avg = $measuredMeans ? array_sum($measuredMeans) / count($measuredMeans) : null;
        $score = $measurable ? array_sum($measurable) / count($measurable) : null;
        $nivel = $avg === null ? 'sem_dados' : ($score >= 0.8 ? 'avançado' : ($score >= 0.5 ? 'intermediário' : 'iniciante'));

        // Recomendação para a turma: conceito jogável medido e abaixo do domínio com a menor média;
        // sem nenhum, um jogável que ninguém praticou ainda (para medir).
        $pick = null;
        foreach ($conceitos as $c) {
            if ($c['jogavel'] === null) continue;
            if ($c['dominio'] !== null && $c['dominio'] < self::MASTERED && ($pick === null || $pick['dominio'] === null || $c['dominio'] < $pick['dominio'])) $pick = $c;
        }
        if ($pick === null) foreach ($conceitos as $c) if ($c['jogavel'] !== null && $c['dominio'] === null) { $pick = $c; break; }
        $next = null;
        if ($pick) {
            $next = ['concept_id' => $pick['concept_id'], 'label' => $pick['label'], 'turma' => true,
                     'operador_label' => self::OPERATOR_LABELS[$pick['jogavel']] ?? $pick['jogavel'],
                     'dificuldade' => $this->_difficulty($pick['dominio'] ?? 0.3), 'p_acerto' => null,
                     'motivo' => $pick['dominio'] === null
                        ? 'Nenhum aluno praticou este conceito ainda: proponha uma atividade curta para medir o domínio da turma.'
                        : sprintf('%d de %d aluno(s) com dados estão abaixo de %d%% em "%s" (média %d%%): vale trabalhar este conceito com a turma.',
                                  $pick['abaixo'], $pick['alunos'], self::READY * 100, $pick['label'], round($pick['dominio'] * 100))];
        }

        return [
            'state' => [
                'resumo' => [
                    'nivel' => $nivel, 'dominio_medio' => $avg === null ? null : round($avg, 3),
                    'conceitos_medidos' => count($measuredMeans), 'total' => count($conceitos), 'dominados' => $cat['dominado'],
                    'categorias' => $cat,
                    'cobertura' => ['medidos' => count($measuredMeans), 'mensuraveis' => count($measurable), 'pontuacao' => $score === null ? null : round($score, 3)],
                ],
                'conceitos' => $conceitos,
                'proxima_atividade' => $next,
            ],
            'perf' => ['conceitos' => $perf],
        ];
    }

    // ═══ Turma: desempenho coletivo, alertas precoces, gargalos ══════════════

    public function class_state(array $studentIds): array {
        $g = $this->graph();
        $val = $this->validate();
        $studentIds = array_values(array_unique(array_map('intval', $studentIds)));
        $names = [];
        if ($studentIds) {
            foreach ($this->CI->db->select('id, full_name')->where_in('id', $studentIds)->get('users')->result_array() as $u) $names[(int) $u['id']] = $u['full_name'];
        }
        $hist = []; foreach ($this->repo->history_for_students($studentIds) as $h) $hist[(int) $h['student_id']][] = $h;
        $stored = []; foreach ($this->repo->stored_mastery($studentIds) as $m) $stored[(int) $m['student_id']][(int) $m['concept_id']] = $m;

        $values = []; $alunos = []; $alertas = [];
        foreach ($studentIds as $sid) {
            [$v] = $this->_concept_values($sid, $hist[$sid] ?? [], $stored[$sid] ?? []);
            $values[$sid] = $v;

            $byC = [];
            foreach (array_reverse($hist[$sid] ?? []) as $h) $byC[(int) $h['concept_id']][] = $h; // mais novo primeiro
            $a = [];
            foreach ($g['nodes'] as $cid => $n) {
                $x = $v[$cid];
                $h = array_values(array_filter($byC[$cid] ?? [], function ($r) { return strtotime($r['created_at']) >= strtotime('-60 days'); }));
                $structural = $g['downstream'][$cid] >= 2;
                if (count($h) >= 3) {
                    $drop = (float) $h[0]['p_know_after'] - (float) $h[2]['p_know_before'];
                    if ($drop <= -0.1) $a[] = ['tipo' => 'queda_continua', 'gravidade' => $structural ? 'alta' : 'media', 'concept_id' => $cid, 'label' => $n['label'],
                        'texto' => sprintf('Domínio de "%s" caiu %d p.p. nas últimas 3 respostas%s.', $n['label'], round(-$drop * 100), $structural ? ' (conceito estrutural)' : '')];
                    $errs = count(array_filter(array_slice($h, 0, 5), function ($r) { return $r['result'] !== 'hit'; }));
                    if ($errs >= 3) $a[] = ['tipo' => 'erros_repetidos', 'gravidade' => 'media', 'concept_id' => $cid, 'label' => $n['label'],
                        'texto' => sprintf('%d erros nas últimas %d tentativas em "%s".', $errs, min(5, count($h)), $n['label'])];
                }
                if ($structural && $x['dominio'] !== null && $x['dominio'] < self::GAP) {
                    $a[] = ['tipo' => 'lacuna_estrutural', 'gravidade' => 'alta', 'concept_id' => $cid, 'label' => $n['label'],
                        'texto' => sprintf('Lacuna medida em "%s" (%d%%), base de %d conceito(s).', $n['label'], round($x['dominio'] * 100), $g['downstream'][$cid])];
                } elseif ($structural && $val['validado'] && $x['dominio'] === null && $x['estimativa'] !== null && $x['evidencias_grafo'] >= 2 && $x['estimativa'] < self::GAP) {
                    $a[] = ['tipo' => 'indicio_lacuna', 'gravidade' => 'media', 'concept_id' => $cid, 'label' => $n['label'],
                        'texto' => sprintf('Indício (grafo) de lacuna em "%s" (~%d%%) — confirmar com uma atividade.', $n['label'], round($x['estimativa'] * 100))];
                }
            }

            $measured = array_filter($v, function ($x) { return $x['dominio'] !== null; });
            $preds = [];
            foreach ($measured as $cid => $_) $preds[] = $this->predict($cid, $v)['p_acerto'];
            $alunos[] = [
                'student_id' => $sid, 'full_name' => $names[$sid] ?? ('Aluno #' . $sid),
                'dominio_medio' => $measured ? round(array_sum(array_column($measured, 'dominio')) / count($measured), 3) : null,
                'conceitos_medidos' => count($measured),
                'dominados' => count(array_filter($measured, function ($x) { return $x['dominio'] >= self::MASTERED; })),
                'desempenho_previsto' => $preds ? round(array_sum($preds) / count($preds), 3) : null,
                'respostas' => count($hist[$sid] ?? []),
                'alertas' => count($a),
                'gravidade' => in_array('alta', array_column($a, 'gravidade'), true) ? 'alta' : ($a ? 'media' : null),
            ];
            foreach ($a as $x) $alertas[] = array_merge($x, ['student_id' => $sid, 'full_name' => $names[$sid] ?? ('Aluno #' . $sid)]);
        }

        // Mapa coletivo + gargalos (só alunos com domínio medido; indício entra se o modelo estiver validado)
        $maxDown = max(1, ...array_values($g['downstream'] ?: [0]));
        $mapa = []; $gargalos = [];
        foreach ($g['nodes'] as $cid => $n) {
            $vals = [];
            foreach ($values as $v) {
                $x = $v[$cid];
                if ($x['dominio'] !== null) $vals[] = $x['dominio'];
                elseif ($val['validado'] && $x['estimativa'] !== null) $vals[] = $x['estimativa'];
            }
            $below = count(array_filter($vals, function ($x) { return $x < self::READY; }));
            $mapa[] = ['concept_id' => $cid, 'label' => $n['label'], 'level' => $n['level'],
                       'media' => $vals ? round(array_sum($vals) / count($vals), 3) : null, 'alunos' => count($vals),
                       'dominaram' => count(array_filter($vals, function ($x) { return $x >= self::MASTERED; }))];
            if (!$vals) continue;
            $ratio = $below / count($vals);
            $down = $g['downstream'][$cid];
            $gargalos[] = ['concept_id' => $cid, 'label' => $n['label'], 'level' => $n['level'],
                'media' => round(array_sum($vals) / count($vals), 3), 'abaixo' => $below, 'alunos_com_dados' => count($vals),
                'percentual_abaixo' => round(100 * $ratio), 'dependentes' => $down,
                'score' => round($ratio * (0.4 + 0.6 * $down / $maxDown), 3),
                'explicacao' => sprintf('%d de %d aluno(s) com dados estão abaixo de %d%% — e o conceito é base direta ou indireta de %d outro(s).',
                                        $below, count($vals), self::READY * 100, $down)];
        }
        $gargalos = array_values(array_filter($gargalos, function ($x) { return $x['abaixo'] > 0; }));
        usort($gargalos, function ($a, $b) { return $b['score'] <=> $a['score']; });
        usort($alertas, function ($a, $b) { return [$a['gravidade'] === 'alta' ? 0 : 1, $a['full_name']] <=> [$b['gravidade'] === 'alta' ? 0 : 1, $b['full_name']]; });
        usort($alunos, function ($a, $b) { return [-$a['alertas'], $a['dominio_medio'] ?? 2] <=> [-$b['alertas'], $b['dominio_medio'] ?? 2]; });

        return [
            'graph_source' => $g['source'], 'validacao' => $val,
            'total_alunos' => count($studentIds),
            'mapa' => $mapa,
            'arestas' => array_map(function ($e) { return ['source' => $e['source'], 'target' => $e['target'], 'weight' => $e['weight']]; }, $g['edges']),
            'gargalos' => array_slice($gargalos, 0, 8),
            'alertas' => $alertas,
            'alunos' => $alunos,
        ];
    }
}
