<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Neo4jKnowledgeGraph_service — núcleo da camada pedagógica em Neo4j: grava
 * tentativas/erros/domínio como grafo, e monta o contexto cognitivo estruturado
 * consumido pelo Tutor Socrático via LLPhant (SocraticTutorLlphant_service).
 *
 * Convive em paralelo com o MySQL (knowledge_graph_nodes/edges, bkt_*,
 * error_patterns) — nada aqui substitui essas tabelas, que continuam sendo a
 * fonte de verdade. O grafo é uma PROJEÇÃO derivada: syncFromMysql() traz os
 * conceitos/pré-requisitos; recordAttempt()/updateMastery() são mirror-writes
 * chamados logo depois das gravações MySQL já existentes (ver GameResult_service
 * ::save() e Save.php), nunca a única gravação.
 *
 * "Pré-requisito" não é um nó — é a mesma aresta DEPENDE_DE entre dois
 * Conceito, lida ao contrário quando se quer a leitura "é pré-requisito de".
 * DOMINA é uma única aresta graduada (p_know + mastered) — não existe aresta
 * separada NÃO_DOMINA. Ver plano aprovado para justificativas completas.
 */
class Neo4jKnowledgeGraph_service {

    // Limiar de domínio (BKT clássico) — não existe hoje um equivalente no
    // MySQL (Bkt_service.php só expõe p_know contínuo, sem corte booleano);
    // este é um valor novo, introduzido só para o campo `mastered` do grafo.
    const MASTERY_THRESHOLD = 0.95;

    private $CI;
    private $neo4j;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->library('Neo4jClient', null, 'neo4jClient');
        $this->neo4j = $this->CI->neo4jClient;
    }

    // ── Bootstrap ────────────────────────────────────────────────────────────

    /**
     * Migra knowledge_graph_nodes/edges (MySQL) para Conceito/DEPENDE_DE
     * (Neo4j), usando os mesmos IDs numéricos — join trivial com bkt_* depois.
     * Idempotente (MERGE). Deve rodar uma vez antes de qualquer recordAttempt().
     */
    public function syncFromMysql(): array {
        $this->_ensure_constraints();

        $conn = $this->CI->db->conn_id;
        $nodesResult = $conn->query("SELECT id, label, description, concept_type, level, is_active FROM knowledge_graph_nodes");
        $nodeCount = 0;
        while ($row = $nodesResult->fetch_assoc()) {
            $this->neo4j->run(
                'MERGE (c:Conceito {conceito_id: $id})
                 SET c.nome = $nome, c.descricao = $descricao, c.operador = $operador,
                     c.nivel_dificuldade = $nivel, c.ativo = $ativo',
                [
                    'id' => (int) $row['id'],
                    'nome' => $row['label'],
                    'descricao' => $row['description'],
                    'operador' => $row['concept_type'],
                    'nivel' => $row['level'] !== null ? (int) $row['level'] : null,
                    'ativo' => (bool) $row['is_active'],
                ]
            );
            $nodeCount++;
        }

        $edgesResult = $conn->query("SELECT source_node_id, target_node_id, relationship_type, weight FROM knowledge_graph_edges");
        $edgeCount = 0;
        while ($row = $edgesResult->fetch_assoc()) {
            // knowledge_graph_edges guarda "X é pré-requisito de Y" como source=X, target=Y
            // (relationship_type='pré-requisito' entre outros) — DEPENDE_DE no Neo4j é a
            // direção inversa ("Y depende de X"), então invertemos source/target aqui.
            $this->neo4j->run(
                'MATCH (dependente:Conceito {conceito_id: $targetId})
                 MATCH (requisito:Conceito {conceito_id: $sourceId})
                 MERGE (dependente)-[r:DEPENDE_DE]->(requisito)
                 SET r.peso = $peso, r.tipo_original = $tipo',
                [
                    'sourceId' => (int) $row['source_node_id'],
                    'targetId' => (int) $row['target_node_id'],
                    'peso' => $row['weight'] !== null ? (float) $row['weight'] : 1.0,
                    'tipo' => $row['relationship_type'],
                ]
            );
            $edgeCount++;
        }

        return ['conceitos' => $nodeCount, 'dependencias' => $edgeCount];
    }

    /**
     * Projeta no Neo4j o domínio já calculado no MySQL (bkt_student_mastery) —
     * usado ao ligar o Neo4j depois de o sistema já ter histórico. Idempotente.
     */
    public function syncMasteryFromMysql(): array {
        $rows = $this->CI->db->query(
            "SELECT m.student_id, m.concept_id, m.p_know, m.opportunities
               FROM bkt_student_mastery m JOIN users u ON u.id = m.student_id"
        )->result_array();
        foreach (array_chunk($rows, 500) as $chunk) {
            $this->neo4j->run(
                'UNWIND $rows AS r
                 MATCH (c:Conceito {conceito_id: r.concept_id})
                 MERGE (a:Aluno {aluno_id: r.student_id})
                   ON CREATE SET a.criado_em = datetime()
                 MERGE (a)-[d:DOMINA]->(c)
                 SET d.p_know = r.p_know, d.mastered = (r.p_know >= $threshold),
                     d.n_tentativas = r.opportunities, d.atualizado_em = datetime()',
                ['rows' => array_map(function ($r) {
                    return ['student_id' => (int) $r['student_id'], 'concept_id' => (int) $r['concept_id'],
                            'p_know' => (float) $r['p_know'], 'opportunities' => (int) $r['opportunities']];
                }, $chunk), 'threshold' => self::MASTERY_THRESHOLD]
            );
        }
        return ['dominios' => count($rows)];
    }

    private function _ensure_constraints(): void {
        $constraints = [
            'CREATE CONSTRAINT aluno_id      IF NOT EXISTS FOR (a:Aluno)      REQUIRE a.aluno_id IS UNIQUE',
            'CREATE CONSTRAINT conceito_id   IF NOT EXISTS FOR (c:Conceito)   REQUIRE c.conceito_id IS UNIQUE',
            'CREATE CONSTRAINT habilidade_id IF NOT EXISTS FOR (h:Habilidade) REQUIRE h.habilidade_id IS UNIQUE',
            'CREATE CONSTRAINT exercicio_id  IF NOT EXISTS FOR (ex:Exercicio) REQUIRE ex.exercicio_id IS UNIQUE',
            'CREATE CONSTRAINT tentativa_id  IF NOT EXISTS FOR (t:Tentativa)  REQUIRE t.tentativa_id IS UNIQUE',
            'CREATE CONSTRAINT erro_id       IF NOT EXISTS FOR (e:Erro)       REQUIRE e.erro_id IS UNIQUE',
            'CREATE INDEX tentativa_data     IF NOT EXISTS FOR (t:Tentativa)  ON (t.data_hora)',
        ];
        foreach ($constraints as $cypher) {
            $this->neo4j->run($cypher);
        }
    }

    // ── Operação 1: registrar tentativa ─────────────────────────────────────

    /**
     * @param array $tentativa {
     *   alunoId, tentativaId (=game_results.id), conceitoId, gameName, operador,
     *   dificuldade, resultado ('hit'|'error'|'timeout'), dataHora,
     *   habilidadeId?: string|null,
     *   erro?: ['erroId', 'tipo', 'categoria', 'descricao']|null
     * }
     */
    public function recordAttempt(array $tentativa): void {
        if (empty($tentativa['conceitoId'])) {
            return; // sem conceito mapeado, nada a gravar (mesma regra do BKT em Bkt_service::update)
        }

        $exercicioId = $tentativa['gameName'] . ':' . $tentativa['operador'] . ':' . $tentativa['dificuldade'];

        $summary = $this->neo4j->run(
            'MATCH (c:Conceito {conceito_id: $conceitoId})
             MERGE (a:Aluno {aluno_id: $alunoId})
               ON CREATE SET a.criado_em = datetime()
             MERGE (ex:Exercicio {exercicio_id: $exercicioId})
               ON CREATE SET ex.game_name = $gameName, ex.operador = $operador, ex.dificuldade = $dificuldade
             CREATE (t:Tentativa {
               tentativa_id: $tentativaId, resultado: $resultado, operador: $operador,
               dificuldade: $dificuldade, game_name: $gameName, data_hora: datetime($dataHora)
             })
             CREATE (a)-[:TENTOU]->(t)
             CREATE (t)-[:AVALIA]->(c)
             CREATE (t)-[:AVALIA]->(ex)
             RETURN t.tentativa_id AS tentativaId',
            [
                'conceitoId' => (int) $tentativa['conceitoId'],
                'alunoId' => (int) $tentativa['alunoId'],
                'exercicioId' => $exercicioId,
                'gameName' => $tentativa['gameName'],
                'operador' => $tentativa['operador'],
                'dificuldade' => (string) $tentativa['dificuldade'],
                'tentativaId' => (int) $tentativa['tentativaId'],
                'resultado' => $tentativa['resultado'],
                'dataHora' => $tentativa['dataHora'] ?? date('c'),
            ]
        );
        if ($summary->count() === 0) {
            // conceito_id desconhecido do grafo (syncFromMysql desatualizado) — falha alto
            // e claro em vez de silenciosamente não gravar nada, conforme o plano aprovado.
            throw new RuntimeException("Neo4j: conceito_id {$tentativa['conceitoId']} não encontrado — rode syncFromMysql().");
        }

        if (!empty($tentativa['habilidadeId'])) {
            $this->neo4j->run(
                'MATCH (t:Tentativa {tentativa_id: $tentativaId})
                 MATCH (h:Habilidade {habilidade_id: $habilidadeId})
                 CREATE (t)-[:AVALIA]->(h)',
                ['tentativaId' => (int) $tentativa['tentativaId'], 'habilidadeId' => $tentativa['habilidadeId']]
            );
        }

        if ($tentativa['resultado'] !== 'hit' && !empty($tentativa['erro'])) {
            $erro = $tentativa['erro'];
            $this->neo4j->run(
                'MATCH (a:Aluno {aluno_id: $alunoId})
                 MATCH (c:Conceito {conceito_id: $conceitoId})
                 MERGE (e:Erro {erro_id: $erroId})
                   ON CREATE SET e.tipo = $tipo, e.categoria = $categoria, e.descricao = $descricao
                 MERGE (e)-[:ORIGEM_EM]->(c)
                 CREATE (a)-[:COMETEU_ERRO {tentativa_id: $tentativaId, data_hora: datetime($dataHora)}]->(e)',
                [
                    'alunoId' => (int) $tentativa['alunoId'],
                    'conceitoId' => (int) $tentativa['conceitoId'],
                    'erroId' => $erro['erroId'],
                    'tipo' => $erro['tipo'],
                    'categoria' => $erro['categoria'],
                    'descricao' => $erro['descricao'] ?? '',
                    'tentativaId' => (int) $tentativa['tentativaId'],
                    'dataHora' => $tentativa['dataHora'] ?? date('c'),
                ]
            );
        }
    }

    // ── Operação 2: espelhar domínio BKT ────────────────────────────────────

    /** Espelha (não recalcula) o p_know já computado por Bkt_service::update() — evita duas fontes da mesma matemática. */
    public function updateMastery(int $alunoId, int $conceitoId, float $pKnowAnterior, float $pKnowNovo): array {
        $result = $this->neo4j->run(
            'MERGE (a:Aluno {aluno_id: $alunoId})
               ON CREATE SET a.criado_em = datetime()
             WITH a
             MATCH (c:Conceito {conceito_id: $conceitoId})
             MERGE (a)-[d:DOMINA]->(c)
               ON CREATE SET d.n_tentativas = 0
             SET d.p_know_anterior = coalesce(d.p_know, $pKnowAnterior),
                 d.p_know = $pKnowNovo,
                 d.mastered = ($pKnowNovo >= $threshold),
                 d.n_tentativas = d.n_tentativas + 1,
                 d.atualizado_em = datetime()
             RETURN d.p_know AS pKnow, d.mastered AS mastered',
            [
                'alunoId' => $alunoId, 'conceitoId' => $conceitoId,
                'pKnowAnterior' => $pKnowAnterior, 'pKnowNovo' => $pKnowNovo,
                'threshold' => self::MASTERY_THRESHOLD,
            ]
        );
        if ($result->count() === 0) {
            return [];
        }
        $row = $result->first();
        return ['p_know' => $row->get('pKnow'), 'mastered' => $row->get('mastered')];
    }

    // ── Operação 3: contexto cognitivo para RAG ─────────────────────────────

    public function getCognitiveContext(int $alunoId, ?int $conceitoAtualId = null): array {
        $mastery = $this->neo4j->run(
            'MATCH (a:Aluno {aluno_id: $alunoId})-[d:DOMINA]->(c:Conceito)
             RETURN c.conceito_id AS conceitoId, c.nome AS nome, d.p_know AS pKnow,
                    d.mastered AS mastered, d.n_tentativas AS nTentativas
             ORDER BY d.p_know DESC',
            ['alunoId' => $alunoId]
        );

        $dominados = [];
        $naoDominados = [];
        $somaPKnow = 0.0;
        $total = 0;
        foreach ($mastery as $row) {
            $item = [
                'conceito_id' => $row->get('conceitoId'), 'nome' => $row->get('nome'),
                'p_know' => $row->get('pKnow'), 'n_tentativas' => $row->get('nTentativas'),
            ];
            if ($row->get('mastered')) { $dominados[] = $item; } else { $naoDominados[] = $item; }
            $somaPKnow += $row->get('pKnow');
            $total++;
        }
        $media = $total > 0 ? $somaPKnow / $total : null;
        $nivel = $media === null ? 'sem_dados' : ($media >= 0.8 ? 'avancado' : ($media >= 0.5 ? 'intermediario' : 'iniciante'));

        $errosResult = $this->neo4j->run(
            'MATCH (a:Aluno {aluno_id: $alunoId})-[ce:COMETEU_ERRO]->(e:Erro)
             WHERE ce.data_hora >= datetime() - duration(\'P90D\')
             WITH e, count(ce) AS ocorrencias, max(ce.data_hora) AS ultimaVez
             MATCH (e)-[:ORIGEM_EM]->(c:Conceito)
             RETURN e.erro_id AS erroId, e.tipo AS tipo, e.descricao AS descricao,
                    ocorrencias, toString(ultimaVez) AS ultimaVez, collect(DISTINCT c.nome) AS conceitosRelacionados
             ORDER BY ocorrencias DESC LIMIT 5',
            ['alunoId' => $alunoId]
        );
        $erros = [];
        foreach ($errosResult as $row) {
            $erros[] = [
                'erro_id' => $row->get('erroId'), 'tipo' => $row->get('tipo'),
                'descricao' => $row->get('descricao'), 'ocorrencias' => $row->get('ocorrencias'),
                'ultima_vez' => $row->get('ultimaVez'),
                'conceitos_relacionados' => (array) $row->get('conceitosRelacionados'),
            ];
        }

        $historicoResult = $this->neo4j->run(
            'MATCH (a:Aluno {aluno_id: $alunoId})-[:TENTOU]->(t:Tentativa)-[:AVALIA]->(c:Conceito)
             RETURN t.tentativa_id AS tentativaId, c.nome AS conceito, t.resultado AS resultado,
                    t.operador AS operador, toString(t.data_hora) AS dataHora
             ORDER BY t.data_hora DESC LIMIT 10',
            ['alunoId' => $alunoId]
        );
        $historico = [];
        foreach ($historicoResult as $row) {
            $historico[] = [
                'tentativa_id' => $row->get('tentativaId'), 'conceito' => $row->get('conceito'),
                'resultado' => $row->get('resultado'), 'operador' => $row->get('operador'),
                'data_hora' => $row->get('dataHora'),
            ];
        }

        $context = [
            'aluno_id' => $alunoId,
            'nivel_estimado' => $nivel,
            'conceitos_dominados' => $dominados,
            'conceitos_nao_dominados' => $naoDominados,
            'pre_requisitos_pendentes' => [],
            'erros_recorrentes' => $erros,
            'historico_recente' => $historico,
        ];

        if ($conceitoAtualId !== null) {
            $context['pre_requisitos_pendentes'] = $this->getUnmetPrerequisites($alunoId, $conceitoAtualId);
            $atualResult = $this->neo4j->run(
                'MATCH (c:Conceito {conceito_id: $id}) RETURN c.nome AS nome, c.descricao AS descricao',
                ['id' => $conceitoAtualId]
            );
            $atual = $atualResult->count() > 0 ? $atualResult->first() : null;
            $context['conceito_atual'] = $atual ? ['conceito_id' => $conceitoAtualId, 'nome' => $atual->get('nome'), 'descricao' => $atual->get('descricao')] : null;
        }

        return $context;
    }

    // ── Operação 4: pré-requisitos não atendidos ────────────────────────────

    /** Pré-requisitos DIRETOS (1 nível) ainda não dominados — cascateia naturalmente a cada nova chamada. */
    public function getUnmetPrerequisites(int $alunoId, int $conceitoId): array {
        $result = $this->neo4j->run(
            'MATCH (alvo:Conceito {conceito_id: $conceitoId})-[:DEPENDE_DE]->(pre:Conceito)
             OPTIONAL MATCH (a:Aluno {aluno_id: $alunoId})-[d:DOMINA]->(pre)
             WITH pre, d
             WHERE d IS NULL OR d.mastered = false
             RETURN pre.conceito_id AS conceitoId, pre.nome AS nome,
                    coalesce(d.p_know, 0.0) AS pKnow,
                    CASE WHEN d IS NULL THEN \'nunca_tentado\' ELSE \'nao_dominado\' END AS status
             ORDER BY pKnow ASC',
            ['alunoId' => $alunoId, 'conceitoId' => $conceitoId]
        );
        $pendentes = [];
        foreach ($result as $row) {
            $pendentes[] = [
                'conceito_id' => $row->get('conceitoId'), 'nome' => $row->get('nome'),
                'p_know' => $row->get('pKnow'), 'status' => $row->get('status'),
            ];
        }
        return $pendentes;
    }

    // ── Visualização: grafo completo + domínio do aluno ─────────────────────

    /**
     * Todo o grafo de Conceito/DEPENDE_DE (não só o que o aluno já tentou) +
     * domínio do aluno onde houver — formato pronto para window.renderKnowledgeGraph()
     * (js/grafos/knowledge-graph-d3.js), que já existe e já sabe colorir por
     * p_know via o parâmetro masteryStats. Reaproveita esse renderizador em vez
     * de duplicar lógica de D3.
     */
    public function getGraphForVisualization(int $alunoId): array {
        $nodesResult = $this->neo4j->run(
            'MATCH (c:Conceito) WHERE c.ativo = true
             RETURN c.conceito_id AS id, c.nome AS label, c.operador AS concept_type, c.nivel_dificuldade AS level'
        );
        $nodes = [];
        foreach ($nodesResult as $row) {
            $nodes[] = [
                'id' => (string) $row->get('id'), 'label' => $row->get('label'),
                'concept_type' => $row->get('concept_type'), 'level' => $row->get('level'),
            ];
        }

        $edgesResult = $this->neo4j->run(
            'MATCH (dependente:Conceito)-[r:DEPENDE_DE]->(requisito:Conceito)
             RETURN dependente.conceito_id AS dependencyConceptId, requisito.conceito_id AS conceptId, r.peso AS peso'
        );
        $edges = [];
        foreach ($edgesResult as $row) {
            $edges[] = [
                'source' => (string) $row->get('dependencyConceptId'), 'target' => (string) $row->get('conceptId'),
                'weight' => $row->get('peso'),
            ];
        }

        $masteryResult = $this->neo4j->run(
            'MATCH (a:Aluno {aluno_id: $alunoId})-[d:DOMINA]->(c:Conceito)
             RETURN c.conceito_id AS conceptId, d.p_know AS pKnow, d.mastered AS mastered',
            ['alunoId' => $alunoId]
        );
        $mastery = [];
        foreach ($masteryResult as $row) {
            $mastery[] = ['concept_id' => (string) $row->get('conceptId'), 'p_know' => $row->get('pKnow'), 'mastered' => $row->get('mastered')];
        }

        // Erro do aluno + o(s) conceito(s) de origem (ORIGEM_EM) — só os erros
        // deste aluno, não o catálogo inteiro de erros do sistema.
        $errosResult = $this->neo4j->run(
            'MATCH (a:Aluno {aluno_id: $alunoId})-[ce:COMETEU_ERRO]->(e:Erro)
             WITH e, count(ce) AS ocorrencias, max(ce.data_hora) AS ultimaVez
             MATCH (e)-[:ORIGEM_EM]->(c:Conceito)
             RETURN e.erro_id AS erroId, e.tipo AS tipo, e.categoria AS categoria, e.descricao AS descricao,
                    ocorrencias, toString(ultimaVez) AS ultimaVez, c.conceito_id AS conceitoId',
            ['alunoId' => $alunoId]
        );
        $errorNodes = [];
        $errorEdges = [];
        foreach ($errosResult as $row) {
            $errorNodes[] = [
                'id' => 'erro_' . $row->get('erroId'),
                'label' => $row->get('tipo'),
                'categoria' => $row->get('categoria'),
                'descricao' => $row->get('descricao'),
                'ocorrencias' => $row->get('ocorrencias'),
                'ultima_vez' => $row->get('ultimaVez'),
            ];
            $errorEdges[] = [
                'source' => 'erro_' . $row->get('erroId'),
                'target' => (string) $row->get('conceitoId'),
            ];
        }

        return [
            'nodes' => $nodes, 'edges' => $edges, 'mastery' => $mastery,
            'error_nodes' => $errorNodes, 'error_edges' => $errorEdges,
        ];
    }

    /**
     * Mesmo formato de getGraphForVisualization(), mas agregado sobre uma lista
     * de alunos (turma/professor/sistema) em vez de um único aluno — mastery vem
     * como avg_p_know por conceito (não p_know individual) e os nós de erro
     * trazem students_affected (não ultima_vez de uma ocorrência específica).
     * window.renderKnowledgeGraph() já foi projetado pra aceitar os dois formatos.
     */
    public function getGraphForVisualizationAggregate(array $alunoIds, ?string $operador = null): array {
        $alunoIds = array_values(array_unique(array_map('intval', $alunoIds)));

        $nodesCypher = 'MATCH (c:Conceito) WHERE c.ativo = true';
        $nodesParams = [];
        if ($operador !== null && $operador !== '') {
            $nodesCypher .= ' AND c.operador = $operador';
            $nodesParams['operador'] = $operador;
        }
        $nodesCypher .= ' RETURN c.conceito_id AS id, c.nome AS label, c.operador AS concept_type, c.nivel_dificuldade AS level';
        $nodesResult = $this->neo4j->run($nodesCypher, $nodesParams);
        $nodes = [];
        foreach ($nodesResult as $row) {
            $nodes[] = [
                'id' => (string) $row->get('id'), 'label' => $row->get('label'),
                'concept_type' => $row->get('concept_type'), 'level' => $row->get('level'),
            ];
        }

        $edgesResult = $this->neo4j->run(
            'MATCH (dependente:Conceito)-[r:DEPENDE_DE]->(requisito:Conceito)
             RETURN dependente.conceito_id AS dependencyConceptId, requisito.conceito_id AS conceptId, r.peso AS peso'
        );
        $edges = [];
        foreach ($edgesResult as $row) {
            $edges[] = [
                'source' => (string) $row->get('dependencyConceptId'), 'target' => (string) $row->get('conceptId'),
                'weight' => $row->get('peso'),
            ];
        }

        $mastery = [];
        $errorNodes = [];
        $errorEdges = [];
        if (!empty($alunoIds)) {
            $masteryResult = $this->neo4j->run(
                'MATCH (a:Aluno)-[d:DOMINA]->(c:Conceito) WHERE a.aluno_id IN $alunoIds
                 RETURN c.conceito_id AS conceptId, avg(d.p_know) AS avgPKnow, count(d) AS studentCount,
                        sum(CASE WHEN d.mastered THEN 1 ELSE 0 END) AS masteredCount',
                ['alunoIds' => $alunoIds]
            );
            foreach ($masteryResult as $row) {
                $mastery[] = [
                    'concept_id' => (string) $row->get('conceptId'), 'avg_p_know' => $row->get('avgPKnow'),
                    'student_count' => $row->get('studentCount'), 'mastered_count' => $row->get('masteredCount'),
                ];
            }

            $errosResult = $this->neo4j->run(
                'MATCH (a:Aluno)-[ce:COMETEU_ERRO]->(e:Erro) WHERE a.aluno_id IN $alunoIds
                 WITH e, count(DISTINCT a) AS studentsAffected, count(ce) AS ocorrencias
                 MATCH (e)-[:ORIGEM_EM]->(c:Conceito)
                 RETURN e.erro_id AS erroId, e.tipo AS tipo, e.categoria AS categoria, e.descricao AS descricao,
                        ocorrencias, studentsAffected, c.conceito_id AS conceitoId
                 ORDER BY studentsAffected DESC
                 LIMIT 50',
                ['alunoIds' => $alunoIds]
            );
            foreach ($errosResult as $row) {
                $errorNodes[] = [
                    'id' => 'erro_' . $row->get('erroId'),
                    'label' => $row->get('tipo'),
                    'categoria' => $row->get('categoria'),
                    'descricao' => $row->get('descricao'),
                    'ocorrencias' => $row->get('ocorrencias'),
                    'students_affected' => $row->get('studentsAffected'),
                ];
                $errorEdges[] = [
                    'source' => 'erro_' . $row->get('erroId'),
                    'target' => (string) $row->get('conceitoId'),
                ];
            }
        }

        return [
            'nodes' => $nodes, 'edges' => $edges, 'mastery' => $mastery,
            'error_nodes' => $errorNodes, 'error_edges' => $errorEdges,
            'student_count' => count($alunoIds),
        ];
    }
}
