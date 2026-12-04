<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * cli/Rag_eval — Engenharia de Avaliação do Tutor/RAG pela linha de comando.
 *
 *   php app/index.php cli/rag_eval gerar             gera o conjunto de ouro a partir dos materiais indexados
 *   php app/index.php cli/rag_eval rodar             avalia recuperação/rastreabilidade/consistência/abstenção (sem LLM)
 *   php app/index.php cli/rag_eval rodar full [N]    avalia também as respostas do LLM (lento; N = nº máx. de perguntas)
 *   php app/index.php cli/rag_eval resumo            última execução
 * Código de saída 1 se a execução não atingir as metas (use em CI antes de promover prompt/modelo).
 */
class Rag_eval extends CI_Controller {

    public function __construct() {
        parent::__construct();
        if (!is_cli()) {
            show_404();
        }
        ifr_sync_db_timezone($this->db);
    }

    public function gerar() {
        $this->load->library('services/EvalDataset_service', null, 'dataset');
        $n = $this->dataset->generate();
        echo "Perguntas novas: conceito {$n['concept']}, cálculo {$n['calc']}, sem resposta {$n['unanswerable']} (total {$n['total']})\n";
        $c = $this->dataset->counts();
        echo "Conjunto de ouro: {$c['total']} perguntas ({$c['answerable']} com resposta, {$c['unanswerable']} sem), {$c['reviewed']} revistas pelo professor.\n";
    }

    public function rodar($mode = 'retrieval', $limit = null) {
        $this->load->library('services/EvalRunner_service', null, 'runner');
        $r = $this->runner->run($mode === 'full' ? 'full' : 'retrieval', $limit ? (int) $limit : null);
        echo "Execução #{$r['run_id']}\n";
        $this->_print($r['summary']);
        exit($r['summary']['passed'] ? 0 : 1);
    }

    public function resumo() {
        $row = $this->db->order_by('id', 'DESC')->get('eval_runs')->row_array();
        if (!$row) { echo "Nenhuma execução ainda.\n"; return; }
        echo "Execução #{$row['id']} ({$row['mode']}) em {$row['started_at']}\n";
        $this->_print(json_decode($row['summary_json'], true) ?: []);
    }

    /** Confere o prompt versionado (config/prompts/<versão>.php) carregado pelo tutor. */
    public function prompt() {
        $this->load->library('services/PedagogicalContext_service', null, 'pcs');
        $this->config->load('prompts/' . PedagogicalContext_service::PROMPT_VERSION, false, true);
        foreach (['role', 'scope', 'rules'] as $k) {
            $v = (string) $this->config->item('tutor_prompt_' . $k);
            printf("%-6s %4d caracteres (~%d tokens)  %s\n", $k, mb_strlen($v), (int) ceil(mb_strlen($v) / 4), mb_substr(str_replace("\n", ' ', $v), 0, 60));
        }
        echo 'versão: ' . $this->config->item('tutor_prompt_version') . ' (constante: ' . PedagogicalContext_service::PROMPT_VERSION . ")\n";
    }

    /** Dados do painel "Qualidade do tutor" (JSON) — útil para conferir o que o painel mostra. */
    public function painel() {
        require_once APPPATH . 'libraries/rag/EvalMetrics.php';
        $this->load->library('services/TutorQuality_service', null, 'quality');
        $d = $this->quality->overview();
        $d['traces'] = array_slice($this->quality->traces(3), 0, 3);
        echo json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    }

    private function _print(array $s): void {
        $pct = function ($v) { return $v === null ? '   n/d' : sprintf('%5.1f%%', $v * 100); };
        $names = ['accuracy' => 'Precisão', 'faithfulness' => 'Fidelidade', 'retrieval' => 'Recuperação (recall@3)', 'traceability' => 'Rastreabilidade',
                  'consistency' => 'Consistência', 'abstention' => 'Abstenção'];
        foreach ($names as $k => $label) {
            $t = $s['targets'][$k] ?? 0;
            $ok = $s[$k] === null ? '—' : ($s[$k] + 1e-9 >= $t ? '✔' : '✖');
            printf("  %-24s %s  (meta %3d%%)  %s\n", $label, $pct($s[$k]), $t * 100, $ok);
        }
        printf("  MRR %.3f | matemática %s | relevância das fontes %s | falsas abstenções %s | latência média %s ms\n",
            $s['mrr'] ?? 0, $pct($s['math_ok'] ?? null), $pct($s['source_relevance'] ?? null), $pct($s['false_abstention'] ?? null), $s['avg_latency_ms'] ?? '-');
        echo "  Perguntas: {$s['questions']} ({$s['answerable']} com resposta, {$s['unanswerable']} sem)\n";
        echo '  ' . ($s['passed'] ? '✔ metas atingidas' : '✖ abaixo da meta: ' . implode(', ', $s['failed'] ?? [])) . "\n";
    }
}
