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
 * Llm_chat_factory — cria o cliente de chat LLPhant (PHP puro, sem serviço
 * Python) a partir de config/llphant.php. Provedores: anthropic | ollama |
 * gemini_experimental. Compartilhado pelo Tutor IA (TutorIa_service) e pelo
 * Tutor Socrático Neo4j (SocraticTutorLlphant_service).
 */
class Llm_chat_factory {

    private $CI;

    public function __construct() {
        require_once FCPATH . '../vendor/autoload.php';
        $this->CI =& get_instance();
        $this->CI->config->load('llphant');
    }

    public function default_provider(): string {
        return (string) $this->CI->config->item('llphant_default_provider');
    }

    /** Nome do modelo efetivamente usado, para registrar em model_used. */
    public function model_name(?string $provider = null): string {
        switch ($provider ?: $this->default_provider()) {
            case 'anthropic':           return (string) $this->CI->config->item('llphant_anthropic_model');
            case 'gemini_experimental': return (string) $this->CI->config->item('llphant_gemini_model');
            default:                    return (string) $this->CI->config->item('llphant_ollama_model');
        }
    }

    public function build(?string $provider = null) {
        $provider = $provider ?: $this->default_provider();
        switch ($provider) {
            case 'anthropic':
                $apiKey = $this->CI->config->item('llphant_anthropic_api_key');
                if (!$apiKey) {
                    throw new Api_exception('LLM_UNAVAILABLE', 'Chave da Anthropic não configurada (config/llphant_secrets.php)', 503);
                }
                return new AnthropicChat(new AnthropicConfig(
                    model: $this->CI->config->item('llphant_anthropic_model'),
                    apiKey: $apiKey,
                ));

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
