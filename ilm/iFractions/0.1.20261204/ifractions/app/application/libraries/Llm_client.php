<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

/**
 * Llm_client — análises pedagógicas com o Llama (Ollama local,
 * config/llphant.php → llphant_ollama_model, padrão llama3.2:3b).
 *
 * Antes este cliente chamava um serviço Python (python/tutor_ia.py em
 * 127.0.0.1:5000) que não existe mais no projeto — por isso o "Diagnóstico IA"
 * respondia sempre "Serviço de IA indisponível". Agora fala direto com o
 * Ollama, mantendo a mesma interface usada por LlmAnalysis_service:
 *
 *   generate_diagnostic()   diagnóstico + recomendações (aba "Diagnóstico IA")
 *   analyze_patterns()      síntese de padrões de erro
 *   classify_error()        classificação semântica de um erro
 *   suggest_relationships() sugestões de novas arestas no grafo de conceitos
 *
 * Regra: o Llama NUNCA calcula estatística — recebe números já computados
 * (BKT, Graph KT, contagens de erro) e só os interpreta. Respostas estruturadas
 * usam o modo JSON do Ollama (format = "json").
 */
class Llm_client {

    private $CI;
    private $ollama;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->library('Ollama_client', null, 'llmOllama');
        $this->ollama = $this->CI->llmOllama;
    }

    public function model_name(): string {
        return $this->ollama->model_name();
    }

    /** O Ollama responde e o modelo configurado está instalado? */
    public function is_online(): bool {
        $this->CI->config->load('llphant', false, true);
        $ch = curl_init(rtrim((string) $this->CI->config->item('llphant_ollama_url'), '/') . '/tags');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 3]);
        $body = curl_exec($ch);
        curl_close($ch);
        $models = $body ? array_column(json_decode($body, true)['models'] ?? [], 'name') : [];
        return in_array($this->model_name(), $models, true);
    }

    /**
     * @param array $masteryVector [{concept_id, label, p_know (null = sem prática), tentativas}]
     * @param array $errorSummary  contagens por categoria de erro
     * @param array $extra         contexto adicional já calculado (ex.: raiz dos erros pelo Graph KT)
     * @return array{parsed: ?array, raw: string, model: string}
     */
    public function generate_diagnostic(string $scopeLabel, array $masteryVector, array $errorSummary, array $extra = []): array {
        $system = "Você é um especialista em didática da matemática (frações) que escreve diagnósticos para professores e estudantes, em português do Brasil.\n"
                . "Use SOMENTE os dados fornecidos, calculados pelo sistema (Bayesian Knowledge Tracing = domínio estimado de 0 a 100%; grafo de pré-requisitos = raiz provável dos erros). "
                . "Não invente números, conceitos nem alunos. Conceitos com p_know nulo ainda não foram praticados — não diga que estão dominados nem que são lacunas.\n"
                . "Responda APENAS com um objeto JSON com duas chaves de texto:\n"
                . "  \"diagnosis\": 1 parágrafo curto (até 5 frases) com o que vai bem, as principais dificuldades e a causa provável;\n"
                . "  \"recommendations\": 3 a 5 recomendações práticas e concretas, uma por linha, começando com \"- \".";
        $data = ['escopo' => $scopeLabel, 'dominio_por_conceito' => $this->_compact_mastery($masteryVector),
                 'erros_por_categoria' => $errorSummary] + $extra;
        return $this->_json_call($system, $data, ['diagnosis', 'recommendations'], 500);
    }

    /** @return array{analysis: string, model: string} */
    public function analyze_patterns(string $scopeLabel, array $conceptStats): array {
        $system = "Você analisa padrões de erro de estudantes em frações, em português do Brasil. "
                . "Use SOMENTE os números fornecidos; não calcule nem invente estatísticas. "
                . "Em até 6 frases: quais conceitos concentram erros, se os erros parecem conceituais ou de procedimento, e o que isso sugere.";
        $text = $this->_chat($system, ['escopo' => $scopeLabel, 'estatisticas_por_conceito' => $this->_compact_mastery($conceptStats)], 350);
        return ['analysis' => $text, 'model' => $this->model_name()];
    }

    /** @return array{parsed: ?array, raw: string, model: string} parsed = {concept_id, error_category, confidence} */
    public function classify_error(string $exerciseDescription, array $conceptCatalog): array {
        $system = "Você classifica erros de estudantes em exercícios de frações. "
                . "Escolha o conceito do catálogo mais ligado ao erro e a categoria: \"conceptual\" (não compreendeu a ideia), "
                . "\"procedural\" (errou um passo do procedimento) ou \"careless\" (distração). "
                . "Responda APENAS com JSON: {\"concept_id\": <id do catálogo>, \"error_category\": \"...\", \"confidence\": <0 a 1>, \"rationale\": \"<1 frase>\"}.";
        return $this->_json_call($system, ['exercicio' => $exerciseDescription, 'catalogo' => $conceptCatalog],
                                 ['concept_id', 'error_category'], 200);
    }

    /** @return array{parsed: ?array, raw: string, model: string} parsed = lista de sugestões */
    public function suggest_relationships(array $nodes, array $existingEdges, array $conditionalProbabilities): array {
        $system = "Você é especialista em currículo de frações. Sugira até 5 relações de pré-requisito QUE AINDA NÃO EXISTEM entre conceitos do catálogo, "
                . "apoiando-se nas probabilidades condicionais de erro fornecidas (P(erro em B | erro em A)). Use só ids do catálogo. "
                . "Responda APENAS com JSON: {\"suggestions\": [{\"source_concept_id\": id, \"target_concept_id\": id, "
                . "\"relationship_type\": \"pré-requisito\", \"rationale\": \"<1 frase>\", \"confidence\": <0 a 1>}]}.";
        $catalog = array_map(function ($n) { return ['id' => (int) $n['id'], 'label' => $n['label']]; }, $nodes);
        $edges = array_map(function ($e) { return [(int) ($e['source'] ?? $e['source_node_id'] ?? 0), (int) ($e['target'] ?? $e['target_node_id'] ?? 0)]; }, $existingEdges);
        $r = $this->_json_call($system, ['catalogo' => $catalog, 'arestas_existentes' => $edges,
                                         'probabilidades_condicionais' => array_slice($conditionalProbabilities, 0, 40)], ['suggestions'], 600);
        $r['parsed'] = is_array($r['parsed']['suggestions'] ?? null) ? $r['parsed']['suggestions'] : null;
        return $r;
    }

    // ─── Internos ────────────────────────────────────────────────────────────

    /** Só o essencial para caber no contexto do modelo 3B: rótulo, domínio (%) e erros. */
    private function _compact_mastery(array $rows): array {
        $out = [];
        foreach ($rows as $r) {
            $p = $r['p_know'] ?? $r['avg_p_know'] ?? null;
            $item = ['conceito' => $r['label'] ?? ('#' . ($r['concept_id'] ?? '?')),
                     'p_know' => $p === null ? null : (int) round($p * 100)];
            foreach (['total_attempts' => 'tentativas', 'errors' => 'erros', 'error_rate' => 'taxa_erro',
                      'students_affected' => 'alunos_afetados', 'tentativas' => 'tentativas', 'game_difficulty' => 'fase'] as $k => $label) {
                if (isset($r[$k]) && $r[$k] !== null && $r[$k] !== 0) $item[$label] = $r[$k];
            }
            $out[] = $item;
        }
        return $out;
    }

    private function _chat(string $system, array $data, int $maxTokens, ?string $format = null): string {
        @set_time_limit(0); // CPU sem GPU: a geração pode passar do max_execution_time do php.ini
        $user = "Dados (JSON):\n" . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\nResponda agora.";
        $text = $this->ollama->chat($system, [['role' => 'user', 'content' => $user]],
                                    ['num_predict' => $maxTokens, 'temperature' => 0.2], $format);
        return trim(preg_replace('/<think>.*?<\/think>/s', '', $text));
    }

    /** Chamada em modo JSON; se o modelo não devolver as chaves exigidas, parsed = null e raw traz o texto. */
    private function _json_call(string $system, array $data, array $requiredKeys, int $maxTokens): array {
        $raw = $this->_chat($system, $data, $maxTokens, 'json');
        $parsed = json_decode($raw, true);
        if (!is_array($parsed) && preg_match('/\{.*\}/s', $raw, $m)) {
            $parsed = json_decode($m[0], true);
        }
        foreach ($requiredKeys as $k) {
            if (!is_array($parsed) || !array_key_exists($k, $parsed)) { $parsed = null; break; }
        }
        // Normaliza listas devolvidas como array em campos de texto
        if (is_array($parsed)) {
            foreach (['diagnosis', 'recommendations'] as $k) {
                if (isset($parsed[$k]) && is_array($parsed[$k])) {
                    $parsed[$k] = implode("\n", array_map(function ($x) { return '- ' . ltrim(is_string($x) ? $x : json_encode($x, JSON_UNESCAPED_UNICODE), '- '); }, $parsed[$k]));
                }
            }
        }
        return ['parsed' => $parsed, 'raw' => $raw, 'model' => $this->model_name()];
    }
}
