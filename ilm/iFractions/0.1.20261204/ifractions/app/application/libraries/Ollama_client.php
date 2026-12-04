<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

/**
 * Ollama_client — cliente HTTP mínimo (cURL, PHP puro) para o Ollama local.
 *
 * Usado pelo Tutor IA no lugar do LLPhant: o vendor/ do Composer exige
 * PHP >= 8.2 e o XAMPP roda 8.0, então qualquer `require vendor/autoload.php`
 * é fatal. Aqui só há cURL + JSON.
 *
 *   chat(system, messages[], options)  → /api/chat   (texto da resposta)
 *   embed(texts[], model)              → /api/embed  (vetores) — opcional
 */
class Ollama_client {

    private $CI;
    private $baseUrl;
    private $model;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->config->load('llphant', false, true);
        $this->baseUrl = rtrim((string) $this->CI->config->item('llphant_ollama_url'), '/') . '/';
        $this->model   = (string) $this->CI->config->item('llphant_ollama_model');
    }

    public function model_name(): string {
        return $this->model;
    }

    /**
     * @param array $messages [['role' => 'user'|'assistant', 'content' => string], ...]
     * @param array $options  temperature, num_predict, num_ctx …
     * @param string|null $format 'json' = o Ollama força a resposta a ser um JSON válido
     */
    public function chat(string $system, array $messages, array $options = [], ?string $format = null): string {
        $payload = [
            'model'      => $this->model,
            'messages'   => array_merge([['role' => 'system', 'content' => $system]], $messages),
            'stream'     => false,
            'think'      => false, // qwen3 e afins: sem raciocínio interno (gastaria os tokens antes da resposta)
            'keep_alive' => $this->CI->config->item('ollama_keep_alive') ?: '30m',
            'options'    => array_merge([
                'num_ctx'     => (int) ($this->CI->config->item('ollama_num_ctx') ?: 4096),
                'num_predict' => (int) ($this->CI->config->item('ollama_num_predict') ?: 220),
            ], $options),
        ];
        if ($format !== null) {
            $payload['format'] = $format;
        }
        $timeout = (int) ($this->CI->config->item('ollama_timeout') ?: 280);
        // No Windows o max_execution_time conta tempo real: sem isto o PHP aborta antes do cURL.
        @set_time_limit($timeout + 40);
        $resp = $this->_post('chat', $payload, $timeout);
        $text = trim((string) ($resp['message']['content'] ?? ''));
        if ($text === '') {
            throw new Api_exception('LLM_UNAVAILABLE', 'O modelo local não devolveu resposta', 503);
        }
        return $text;
    }

    /**
     * Embeddings (opcional). Devolve null se o servidor/modelo não os suportar —
     * o RAG continua só com BM25.
     * @return float[][]|null
     */
    public function embed(array $texts, string $model): ?array {
        if (!$texts || $model === '') return null;
        try {
            $resp = $this->_post('embed', ['model' => $model, 'input' => array_values($texts), 'keep_alive' => $this->CI->config->item('ollama_keep_alive') ?: '8h'], 120);
        } catch (Api_exception $e) {
            log_message('info', 'Ollama embed indisponível: ' . $e->getMessage());
            return null;
        }
        $vecs = $resp['embeddings'] ?? null;
        return is_array($vecs) && count($vecs) === count($texts) ? $vecs : null;
    }

    private function _post(string $endpoint, array $payload, int $timeout): array {
        $ch = curl_init($this->baseUrl . $endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $timeout,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        // Ligou ao servidor mas esgotou o tempo ≠ servidor parado.
        $slow = curl_errno($ch) === CURLE_OPERATION_TIMEDOUT && curl_getinfo($ch, CURLINFO_CONNECT_TIME) > 0;
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false) {
            log_message('error', "Ollama {$endpoint}: {$err}");
            if ($slow) {
                throw new Api_exception('LLM_UNAVAILABLE', 'O modelo local demorou demasiado a responder. Aguarde um momento e tente novamente.', 503);
            }
            throw new Api_exception('LLM_UNAVAILABLE', 'Não foi possível contactar o modelo local (Ollama). Verifique se está em execução.', 503);
        }
        $json = json_decode($body, true);
        if ($code >= 400 || !is_array($json)) {
            $msg = is_array($json) && isset($json['error']) ? $json['error'] : substr((string) $body, 0, 200);
            log_message('error', "Ollama {$endpoint} HTTP {$code}: {$msg}");
            throw new Api_exception('LLM_UNAVAILABLE', 'O modelo local respondeu com erro: ' . $msg, 503);
        }
        return $json;
    }
}
