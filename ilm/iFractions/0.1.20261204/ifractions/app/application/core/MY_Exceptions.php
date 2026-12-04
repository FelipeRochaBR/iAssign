<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * MY_Exceptions — erros do servidor em JSON para as chamadas de API.
 *
 * Por padrão o CodeIgniter responde a qualquer erro (banco, 404, exceção, erro de
 * PHP) com uma página HTML. O JavaScript do site faz response.json() e mostrava
 * "Unexpected token '<', "<!DOCTYPE "... is not valid JSON", sem dizer qual foi o
 * erro. Aqui, quando a chamada é de API (URL com /api/, JSON no Content-Type/Accept,
 * cabeçalho Authorization ou XMLHttpRequest), a resposta passa a ser
 *   {"success": false, "message": "...", "error": {"code": "SERVER_ERROR", "status": 500}}
 * com o status HTTP correto. Páginas normais continuam com a página de erro HTML.
 *
 * O detalhe técnico (mensagem do banco, arquivo) só vai na resposta fora de
 * produção; em qualquer ambiente o erro é gravado no log (application/logs).
 */
class MY_Exceptions extends CI_Exceptions {

    private function _wants_json(): bool {
        if (is_cli()) return false;
        $uri    = $_SERVER['REQUEST_URI'] ?? '';
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $ctype  = $_SERVER['CONTENT_TYPE'] ?? '';
        return strpos($uri, '/api/') !== false
            || stripos($ctype, 'application/json') !== false
            || stripos($accept, 'application/json') !== false
            || isset($_SERVER['HTTP_AUTHORIZATION'])
            || (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
    }

    /** Monta a resposta JSON de erro e devolve o texto. */
    private function _json_error(int $status, string $summary, string $detail): string {
        $status = ($status >= 400 && $status < 600) ? $status : 500;
        set_status_header($status);
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        while (ob_get_level() > $this->ob_level + 1) {
            ob_end_clean(); // descarta qualquer saída parcial antes do erro
        }
        $dev = (defined('ENVIRONMENT') && ENVIRONMENT !== 'production');
        $message = $status === 404
            ? 'Recurso não encontrado.'
            : 'Erro interno do servidor. Tente novamente; se continuar, avise o administrador.';
        if ($dev && $detail !== '') {
            $message .= ' [' . $detail . ']';
        }
        $error = ['code' => $status === 404 ? 'NOT_FOUND' : 'SERVER_ERROR', 'status' => $status];
        if ($dev && $detail !== '') $error['detail'] = $detail;
        return json_encode(['success' => false, 'message' => $message, 'data' => null, 'error' => $error], JSON_UNESCAPED_UNICODE);
    }

    private function _plain($message): string {
        $text = is_array($message) ? implode(' | ', array_slice($message, 0, 2)) : (string) $message;
        return trim(preg_replace('/\s+/', ' ', strip_tags($text)));
    }

    public function show_error($heading, $message, $template = 'error_general', $status_code = 500)
    {
        if ($this->_wants_json()) {
            $detail = $this->_plain($message);
            log_message('error', 'API ' . ($_SERVER['REQUEST_URI'] ?? '') . ' -> ' . $status_code . ' ' . $heading . ': ' . $detail);
            return $this->_json_error((int) $status_code, (string) $heading, $detail);
        }
        return parent::show_error($heading, $message, $template, $status_code);
    }

    public function show_exception($exception)
    {
        if ($this->_wants_json()) {
            $detail = get_class($exception) . ': ' . $exception->getMessage();
            log_message('error', 'API ' . ($_SERVER['REQUEST_URI'] ?? '') . ' exceção ' . $detail);
            echo $this->_json_error(500, 'Exceção', $detail);
            return;
        }
        parent::show_exception($exception);
    }

    public function show_php_error($severity, $message, $filepath, $line)
    {
        if ($this->_wants_json()) {
            $detail = $message . ' (' . basename($filepath) . ':' . $line . ')';
            log_message('error', 'API ' . ($_SERVER['REQUEST_URI'] ?? '') . ' erro PHP ' . $detail);
            echo $this->_json_error(500, 'Erro PHP', $detail);
            return;
        }
        parent::show_php_error($severity, $message, $filepath, $line);
    }
}
