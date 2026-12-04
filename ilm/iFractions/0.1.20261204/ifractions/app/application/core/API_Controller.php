<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

/**
 * API_Controller
 * LInE - Free Education, Private Data
 *
 * Base de todos os controllers de api/v1/*. Responsável por:
 *  - autenticação via JWT (Authorization: Bearer <token>)
 *  - envelope JSON padronizado (sucesso e erro)
 *  - log de cada requisição em api_request_logs
 *
 * Erros de negócio são sinalizados lançando Api_exception (ver
 * application/libraries/Api_exception.php) a partir de qualquer camada
 * (service, repository); este controller captura e converte no envelope
 * de erro padronizado — os controllers de recurso não precisam de try/catch
 * repetido em cada método.
 */
class API_Controller extends CI_Controller {

    const API_VERSION = 'v1';

    /** @var stdClass|null Payload do JWT decodificado (sub, role, email, ...) */
    protected $auth_user = null;

    private $_start_time;
    private $_responded = false;

    public function __construct() {
        parent::__construct();
        $this->_start_time = microtime(true);
        $this->load->library('jwt');
        $this->load->database();
        ifr_sync_db_timezone($this->db);
        $this->load->library('security_audit');
        $this->load->library('ifr_guard');
        $this->ifr_guard->run();         // HTTPS, CORS restrito, CSRF (origem), host e rate limiting

        header('Content-Type: application/json; charset=utf-8');
    }

    /**
     * Chamar no início de qualquer método que exija autenticação.
     *
     * @param string|array|null $roles Papéis permitidos (null = qualquer autenticado)
     */
    protected function authenticate($roles = null) {
        $token = $this->jwt->bearer_from_headers();
        if (!$token) {
            $this->error_response('UNAUTHORIZED', 'Token de acesso ausente', 401);
        }

        $payload = $this->jwt->decode($token);
        if (!$payload) {
            $this->error_response('UNAUTHORIZED', 'Token de acesso inválido ou expirado', 401);
        }
        if (($payload->type ?? '') !== 'access') {
            $this->error_response('UNAUTHORIZED', 'Tipo de token inválido para esta operação', 401);
        }

        if ($roles !== null) {
            $allowed = is_array($roles) ? $roles : [$roles];
            if (!in_array($payload->role, $allowed, true)) {
                $this->error_response('FORBIDDEN', 'Você não tem permissão para acessar este recurso', 403);
            }
        }

        $this->auth_user = $payload;
        return $payload;
    }

    /**
     * Lança uma exceção de negócio padronizada — capturada centralmente por
     * run_safely(), que os controllers de recurso usam para envolver cada ação.
     */
    protected function fail($code, $message, $httpStatus = 400, $details = null) {
        throw new Api_exception($code, $message, $httpStatus, $details);
    }

    /**
     * Executa $callback e converte qualquer Api_exception / erro inesperado
     * no envelope de erro padronizado, sem precisar de try/catch em cada
     * método de cada controller de recurso.
     */
    protected function run_safely(callable $callback) {
        try {
            $callback();
        } catch (Api_exception $e) {
            $this->error_response($e->code, $e->getMessage(), $e->httpStatus, $e->details);
        } catch (\Throwable $e) {
            log_message('error', 'API uncaught: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $this->error_response('INTERNAL_ERROR', 'Erro interno do servidor', 500);
        }
    }

    protected function success_response($data = null, $httpStatus = 200, $message = null) {
        $this->_respond(true, $httpStatus, [
            'success' => true,
            'data'    => $data,
            'message' => $message,
            'meta'    => $this->_meta(),
        ]);
    }

    protected function error_response($code, $message, $httpStatus = 400, $details = null) {
        $this->_respond(false, $httpStatus, [
            'success' => false,
            'error'   => array_filter([
                'code'    => $code,
                'message' => $message,
                'details' => $details,
            ], fn($v) => $v !== null),
            'meta'    => $this->_meta(),
        ], $code);
    }

    /**
     * Para respostas que não são JSON (ex.: download de arquivo binário/octet-stream).
     * Erros até este ponto ainda passam por error_response() normalmente — só a
     * resposta de sucesso final é que sai do envelope JSON. Ainda loga a requisição,
     * igual a success_response()/error_response().
     */
    protected function stream_response(callable $emit, $httpStatus = 200) {
        if ($this->_responded) {
            return;
        }
        $this->_responded = true;
        $this->_log_request(true, $httpStatus, null);
        $emit();
        exit;
    }

    private function _meta() {
        return [
            'version'   => self::API_VERSION,
            'timestamp' => date('c'),
        ];
    }

    private function _respond($success, $httpStatus, $body, $errorCode = null) {
        if ($this->_responded) {
            return; // evita log/output duplicado se algum método chamar duas respostas por engano
        }
        $this->_responded = true;

        $this->_log_request($success, $httpStatus, $errorCode);

        $this->output
            ->set_status_header($httpStatus)
            ->set_content_type('application/json')
            ->set_output(json_encode($body, JSON_UNESCAPED_UNICODE));
        $this->output->_display();
        exit;
    }

    private function _log_request($success, $httpStatus, $errorCode) {
        try {
            $duration = (int) round((microtime(true) - $this->_start_time) * 1000);
            $this->db->insert('api_request_logs', [
                'user_id'     => $this->auth_user->sub ?? null,
                'role'        => $this->auth_user->role ?? null,
                'method'      => $this->input->method(true),
                'endpoint'    => $this->uri->uri_string(),
                'http_status' => $httpStatus,
                'success'     => $success ? 1 : 0,
                'error_code'  => $errorCode,
                'duration_ms' => $duration,
                'ip_address'  => $this->input->ip_address(),
                'client'      => substr((string) $this->input->get_request_header('X-Client-Type', true), 0, 30) ?: 'unknown',
            ]);
        } catch (\Throwable $e) {
            // Nunca deixa uma falha de log derrubar a resposta da API.
            log_message('error', 'Falha ao gravar api_request_logs: ' . $e->getMessage());
        }
    }
}
