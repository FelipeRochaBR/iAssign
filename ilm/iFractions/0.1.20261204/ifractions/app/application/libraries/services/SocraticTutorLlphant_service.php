<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

use LLPhant\AnthropicConfig;
use LLPhant\Chat\AnthropicChat;
use LLPhant\Chat\OllamaChat;
use LLPhant\Chat\OpenAIChat;
use LLPhant\OllamaConfig;
use LLPhant\OpenAIConfig;

/**
 * SocraticTutorLlphant_service — orquestra o Tutor Socrático via LLPhant,
 * usando SÓ o contexto estruturado vindo do Neo4j (Neo4jKnowledgeGraph_service
 * ::getCognitiveContext()) — não é RAG de documento (LLPhant tradicional),
 * é RAG estruturado: o LLM só interpreta/verbaliza fatos já recuperados via
 * Cypher, nunca inventa conceitos/pré-requisitos/erros fora desse bloco.
 *
 * Caminho adicional, em paralelo ao Tutor IA em Python (TutorIa_service.php) —
 * não o substitui.
 */
class SocraticTutorLlphant_service {

    private $CI;
    private $neo4jKg;

    public function __construct() {
        require_once FCPATH . '../vendor/autoload.php';

        $this->CI =& get_instance();
        $this->CI->config->load('llphant');
        $this->CI->load->library('services/Neo4jKnowledgeGraph_service', null, 'neo4jKgSvc');
        $this->neo4jKg = $this->CI->neo4jKgSvc;
    }

    public function responder(int $alunoId, string $pergunta, ?int $conceitoAtualId = null, ?string $provider = null): array {
        $contexto = $this->neo4jKg->getCognitiveContext($alunoId, $conceitoAtualId);
        $blocoConhecimento = $this->_serializar_contexto($contexto);

        $chat = $this->_build_chat($provider ?: $this->CI->config->item('llphant_default_provider'));
        $chat->setSystemMessage($this->_system_constraint());
        $chat->setModelOption('temperature', 0.2);

        $prompt = $this->_montar_prompt($blocoConhecimento, $pergunta);
        $resposta = $chat->generateText($prompt);

        return ['response' => $resposta, 'contexto' => $contexto];
    }

    private function _system_constraint(): string {
        return "Você é um tutor pedagógico de frações. Você SÓ PODE usar os fatos listados na seção " .
            "'CONHECIMENTO RECUPERADO'. Nunca invente conceitos, pré-requisitos, nomes de erros, ou fatos " .
            "matemáticos que não estejam explicitamente listados ali. Se a informação necessária não estiver " .
            "presente, diga que não possui esse dado — não crie uma resposta plausível. Sua função é apenas " .
            "interpretar e verbalizar de forma acessível para uma criança os fatos fornecidos; você não decide " .
            "o currículo nem introduz conteúdo novo. Conduza pelo Método Socrático: NUNCA revele a resposta " .
            "diretamente, faça uma pergunta por vez, no máximo 3 frases.";
    }

    private function _montar_prompt(string $blocoConhecimento, string $pergunta): string {
        return "CONHECIMENTO RECUPERADO:\n{$blocoConhecimento}\n\n" .
            "PERGUNTA/CONTEXTO DO ALUNO:\n{$pergunta}\n\n" .
            "INSTRUÇÃO DE RESPOSTA: linguagem simples para uma criança, tom encorajador, máximo 3 frases, " .
            "termine com uma pergunta que ajude o aluno a raciocinar sozinho. Lembrete: use só os fatos acima.";
    }

    private function _serializar_contexto(array $c): string {
        $linhas = [];
        $linhas[] = "Nível estimado: {$c['nivel_estimado']}";

        $linhas[] = "Conceitos dominados:";
        foreach ($c['conceitos_dominados'] as $item) {
            $linhas[] = sprintf('- %s: p_know=%.2f, %d tentativas', $item['nome'], $item['p_know'], $item['n_tentativas']);
        }
        if (empty($c['conceitos_dominados'])) { $linhas[] = '- (nenhum ainda)'; }

        $linhas[] = "Conceitos não dominados:";
        foreach ($c['conceitos_nao_dominados'] as $item) {
            $linhas[] = sprintf('- %s: p_know=%.2f, %d tentativas', $item['nome'], $item['p_know'], $item['n_tentativas']);
        }
        if (empty($c['conceitos_nao_dominados'])) { $linhas[] = '- (nenhum registrado)'; }

        if (!empty($c['pre_requisitos_pendentes'])) {
            $linhas[] = "Pré-requisitos pendentes do conceito atual:";
            foreach ($c['pre_requisitos_pendentes'] as $item) {
                $linhas[] = sprintf('- %s: %s (p_know=%.2f)', $item['nome'], $item['status'], $item['p_know']);
            }
        }

        $linhas[] = "Erros recorrentes (últimos 90 dias):";
        foreach ($c['erros_recorrentes'] as $item) {
            $linhas[] = sprintf(
                '- %s: %d ocorrências, última em %s, relacionado a: %s',
                $item['tipo'], $item['ocorrencias'], $item['ultima_vez'], implode(', ', $item['conceitos_relacionados'])
            );
        }
        if (empty($c['erros_recorrentes'])) { $linhas[] = '- (nenhum erro recorrente)'; }

        $linhas[] = "Histórico recente:";
        foreach ($c['historico_recente'] as $item) {
            $linhas[] = sprintf('- %s: %s (%s) em %s', $item['conceito'], $item['resultado'], $item['operador'], $item['data_hora']);
        }
        if (empty($c['historico_recente'])) { $linhas[] = '- (sem tentativas registradas)'; }

        if (!empty($c['conceito_atual'])) {
            $linhas[] = "Conceito atual em discussão: {$c['conceito_atual']['nome']} — {$c['conceito_atual']['descricao']}";
        }

        return implode("\n", $linhas);
    }

    private function _build_chat(string $provider) {
        switch ($provider) {
            case 'anthropic':
                $config = new AnthropicConfig(
                    model: $this->CI->config->item('llphant_anthropic_model'),
                    apiKey: $this->CI->config->item('llphant_anthropic_api_key'),
                );
                return new AnthropicChat($config);

            case 'gemini_experimental':
                if (!$this->CI->config->item('llphant_gemini_experimental')) {
                    throw new Api_exception('PROVIDER_DISABLED', 'Gemini (experimental) está desativado na config', 400);
                }
                $config = new OpenAIConfig();
                $config->apiKey = $this->CI->config->item('llphant_gemini_api_key');
                $config->url = $this->CI->config->item('llphant_gemini_base_url');
                $config->model = $this->CI->config->item('llphant_gemini_model');
                return new OpenAIChat($config);

            case 'ollama':
            default:
                $config = new OllamaConfig();
                $config->url = $this->CI->config->item('llphant_ollama_url');
                $config->model = $this->CI->config->item('llphant_ollama_model');
                return new OllamaChat($config);
        }
    }
}
