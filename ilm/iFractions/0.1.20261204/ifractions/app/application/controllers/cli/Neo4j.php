<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * cli/Neo4j — comandos de linha de comando (qualquer sistema operacional).
 * Só executa via CLI; pela web responde 404.
 *
 *   php app/index.php cli/neo4j status   verifica a conexão e mostra o que há no grafo
 *   php app/index.php cli/neo4j sync     projeta no Neo4j conceitos, pré-requisitos e domínios do MySQL
 *
 * Usado por tools/neo4j/start.sh e start.ps1 logo após iniciar o Neo4j.
 */
class Neo4j extends CI_Controller {

    public function __construct() {
        parent::__construct();
        if (!is_cli()) {
            show_404();
        }
        ifr_sync_db_timezone($this->db);
        $this->load->library('Neo4jClient', null, 'neo4jCli');
    }

    public function status() {
        if (!$this->neo4jCli->verifyConnectivity()) {
            $this->_out('Neo4j indisponível (veja neo4j_http_url / senha em app/application/config/neo4j.php).', 1);
        }
        $r = $this->neo4jCli->run(
            'OPTIONAL MATCH (c:Conceito) WITH count(c) AS conceitos
             OPTIONAL MATCH ()-[d:DEPENDE_DE]->() WITH conceitos, count(d) AS deps
             OPTIONAL MATCH (a:Aluno) RETURN conceitos, deps, count(a) AS alunos'
        )->first();
        $this->_out(sprintf('Neo4j OK — %d conceito(s), %d pré-requisito(s), %d aluno(s).',
            $r->get('conceitos'), $r->get('deps'), $r->get('alunos')));
    }

    public function sync() {
        if (!$this->neo4jCli->verifyConnectivity()) {
            $this->_out('Neo4j indisponível — inicie-o antes (tools/neo4j/start.sh ou start.ps1).', 1);
        }
        $this->load->library('services/Neo4jKnowledgeGraph_service', null, 'neo4jKgCli');
        $g = $this->neo4jKgCli->syncFromMysql();
        $m = $this->neo4jKgCli->syncMasteryFromMysql();
        @unlink(APPPATH . 'cache/graphkt_validation.json');
        $this->_out(sprintf('Sincronizado: %d conceito(s), %d pré-requisito(s), %d domínio(s) de alunos.',
            $g['conceitos'], $g['dependencias'], $m['dominios']));
    }

    /** php app/index.php cli/neo4j validar — validação estrutural + preditiva do grafo (BKT + Graph KT). */
    public function validar() {
        $this->load->library('services/GraphKt_service', null, 'graphKtCli');
        $e = $this->graphKtCli->validate_structure();
        echo "== Validação estrutural do grafo de conhecimento: " . ($e['valido'] ? 'VÁLIDO' : 'COM PROBLEMAS') . PHP_EOL;
        foreach ($e['verificacoes'] as $c) {
            echo sprintf("  [%s] %s — %s", $c['ok'] ? 'OK ' : ($c['critico'] ? 'ERRO' : 'AVISO'), $c['verificacao'], $c['detalhe']) . PHP_EOL;
        }
        $p = $this->graphKtCli->validate(true);
        echo PHP_EOL . "== Validação preditiva (Graph KT × BKT puro): " . ($p['validado'] ? 'VALIDADO' : 'NÃO VALIDADO') . PHP_EOL;
        echo "  Respostas analisadas: {$p['respostas']} · afetadas pelo grafo: {$p['respostas_afetadas']} (mínimo {$p['minimo']})" . PHP_EOL;
        if ($p['bkt']) echo "  Brier em todas — BKT: {$p['bkt']['brier']} · Graph KT: {$p['graph_kt']['brier']} (menor = melhor)" . PHP_EOL;
        if ($p['bkt_afetadas']) echo "  Brier nas afetadas — BKT: {$p['bkt_afetadas']['brier']} · Graph KT: {$p['graph_kt_afetadas']['brier']}" . PHP_EOL;
        echo "  " . $p['motivo'] . PHP_EOL;
        exit($e['valido'] ? 0 : 1);
    }

    private function _out(string $msg, int $code = 0) {
        fwrite($code ? STDERR : STDOUT, $msg . PHP_EOL);
        exit($code);
    }
}
