<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Ifr_guard — porteiro de cada requisição (defesa em profundidade, OWASP A01/A05/A07):
 *   • HTTPS obrigatório (FORCE_HTTPS=1) + HSTS
 *   • cabeçalhos de segurança nas respostas dinâmicas (no-store, nosniff, …)
 *   • CORS RESTRITO: só as origens de CORS_ALLOWED_ORIGINS; pré-voo (OPTIONS) tratado aqui
 *   • proteção CSRF: pedido que altera dados (POST/PUT/PATCH/DELETE) vindo de outra origem é recusado (Origin/Referer/Sec-Fetch-Site),
 *     somando-se ao cookie SameSite=Lax e à autenticação por sessão
 *   • host permitido (ALLOWED_HOSTS) contra cabeçalho Host forjado
 *   • RATE LIMITING por IP/usuário e por tipo de rota (login, cadastro, tutor/LLM, upload, API em geral), com Retry-After e auditoria
 *   • limite de tamanho do corpo
 *
 * Uso (feito por Auth_Controller e API_Controller):  $this->load->library('ifr_guard'); $this->ifr_guard->run();
 */
class Ifr_guard {

    /** bucket => [limite, janela em segundos]. O bucket é escolhido pela rota (ver bucket_for). */
    const LIMITS = [
        'login'    => [10, 60],        // tentativas de login por IP
        'register' => [5, 600],        // cadastros por IP
        'password' => [5, 600],        // troca de senha por IP
        'mfa'      => [10, 300],       // códigos MFA por IP
        'llm'      => [20, 60],        // mensagens ao Tutor IA / Llama por usuário
        'upload'   => [10, 600],       // envio de arquivos (CSV/PDF)
        'export'   => [10, 600],       // exportações e backups
        'api'      => [300, 60],       // demais chamadas por IP
    ];
    const MAX_BODY_BYTES = 12582912;   // 12 MB (PDF de material); acima disso → 413

    private $CI;

    public function __construct() { $this->CI =& get_instance(); }

    // ── classificação ────────────────────────────────────────────────────────

    public static function bucket_for(string $uri): string {
        $u = strtolower(trim($uri, '/'));
        if (preg_match('#^auth/(login|do_login)#', $u) || preg_match('#^api/v1/auth/login#', $u)) return 'login';
        if (strpos($u, 'auth/register') === 0 || strpos($u, 'api/v1/auth/register') === 0) return 'register';
        if (strpos($u, 'auth/change_password') === 0) return 'password';
        if (preg_match('#^auth/mfa#', $u)) return 'mfa';
        if (preg_match('#^api/tutor_ia/chat|^api/neo4j_tutor/chat|^api/graph_kt/(explain_error|exercise|feedback)|llm#', $u)) return 'llm';
        if (preg_match('#import|upload|materiais|materials#', $u)) return 'upload';
        if (preg_match('#backup|export#', $u)) return 'export';
        return 'api';
    }

    public static function is_unsafe_method(string $m): bool { return in_array(strtoupper($m), ['POST', 'PUT', 'PATCH', 'DELETE'], true); }

    /** Origem permitida? (mesma origem do site, hosts permitidos ou CORS_ALLOWED_ORIGINS) */
    public static function origin_allowed(?string $origin, string $requestHost, array $allowedOrigins = [], array $allowedHosts = []): bool {
        if ($origin === null || $origin === '' || $origin === 'null') return $origin === null || $origin === '';
        $p = parse_url($origin);
        if (!$p || empty($p['host'])) return false;
        $host = strtolower($p['host']) . (isset($p['port']) ? ':' . $p['port'] : '');
        $hostOnly = strtolower($p['host']);
        if (strcasecmp($host, $requestHost) === 0 || strcasecmp($hostOnly, preg_replace('/:\d+$/', '', $requestHost)) === 0) return true;
        if (in_array($hostOnly, array_map('strtolower', $allowedHosts), true)) return true;
        return in_array(rtrim(strtolower($origin), '/'), array_map(function ($o) { return rtrim(strtolower($o), '/'); }, $allowedOrigins), true);
    }

    public static function is_https(): bool {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443)
            || (in_array($_SERVER['REMOTE_ADDR'] ?? '', function_exists('ifr_env_list') ? ifr_env_list('TRUSTED_PROXIES') : [], true) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    // ── execução ─────────────────────────────────────────────────────────────

    /** Roda todas as verificações. Responde e encerra (exit) quando algo é recusado. */
    public function run(?string $bucket = null): void {
        if (PHP_SAPI === 'cli') return;
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $this->CI->uri->uri_string();
        $this->load_audit();

        if (function_exists('ifr_env_bool') && ifr_env_bool('FORCE_HTTPS', false) && !self::is_https()) {
            header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 308); exit;
        }
        $this->headers();

        // host permitido
        $hosts = function_exists('ifr_env_list') ? ifr_env_list('ALLOWED_HOSTS') : [];
        $reqHost = strtolower($_SERVER['HTTP_HOST'] ?? '');
        if ($hosts && !in_array(preg_replace('/:\d+$/', '', $reqHost), array_map('strtolower', $hosts), true)) {
            $this->CI->security_audit->log('host_invalido', 'warning', ['host' => substr($reqHost, 0, 80)]);
            $this->deny(400, 'Host inválido');
        }

        // CORS restrito + pré-voo
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $allowedOrigins = function_exists('ifr_env_list') ? ifr_env_list('CORS_ALLOWED_ORIGINS') : [];
        $sameSite = self::origin_allowed($origin, $reqHost, [], $hosts);
        $cors = $origin !== null && !$sameSite && self::origin_allowed($origin, '', $allowedOrigins, []);
        if ($cors) {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Access-Control-Allow-Credentials: true');
            header('Vary: Origin');
        }
        if ($method === 'OPTIONS') {
            if ($cors) {
                header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
                header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Client-Type');
                header('Access-Control-Max-Age: 600');
                http_response_code(204); exit;
            }
            $this->deny(403, 'CORS: origem não permitida');
        }

        // CSRF: alteração de dados só de origem confiável
        if (self::is_unsafe_method($method)) {
            $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
            $ref = $_SERVER['HTTP_REFERER'] ?? null; $refOrigin = $ref ? (parse_url($ref, PHP_URL_SCHEME) . '://' . parse_url($ref, PHP_URL_HOST) . (parse_url($ref, PHP_URL_PORT) ? ':' . parse_url($ref, PHP_URL_PORT) : '')) : null;
            $from = $origin ?? $refOrigin;
            $bad = ($site === 'cross-site' && !$cors) || ($from !== null && !self::origin_allowed($from, $reqHost, $allowedOrigins, $hosts));
            if ($bad) {
                $this->CI->security_audit->log('csrf_origem_invalida', 'high', ['origem' => substr((string) $from, 0, 120), 'site' => $site]);
                $this->deny(403, 'Origem não permitida');
            }
            $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($len > self::MAX_BODY_BYTES) { $this->deny(413, 'Corpo da requisição grande demais'); }
        }

        $this->rate_limit($bucket ?: self::bucket_for($uri));
    }

    private function load_audit(): void { if (!isset($this->CI->security_audit)) $this->CI->load->library('security_audit'); }

    private function headers(): void {
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Cache-Control: no-store, max-age=0');
        header('Cross-Origin-Resource-Policy: same-origin');
        header_remove('X-Powered-By');
        if (self::is_https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    private function deny(int $code, string $msg): void {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $msg]);
        exit;
    }

    // ── rate limiting (janela fixa em MySQL; funciona com vários processos PHP) ─

    /** @return array{0:bool,1:int,2:int} [permitido, contagem, segundos até liberar] */
    public function hit(string $key, int $limit, int $window): array {
        $now = time(); $win = intdiv($now, $window);
        $this->CI->db->query(
            'INSERT INTO security_rate_limits (rkey, win, hits) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE hits = IF(win = VALUES(win), hits + 1, 1), win = VALUES(win)',
            [substr($key, 0, 120), $win]
        );
        $row = $this->CI->db->query('SELECT hits FROM security_rate_limits WHERE rkey = ?', [substr($key, 0, 120)])->row_array();
        $hits = (int) ($row['hits'] ?? 1);
        return [$hits <= $limit, $hits, ($win + 1) * $window - $now];
    }

    public function rate_limit(string $bucket): void {
        [$limit, $window] = self::LIMITS[$bucket] ?? self::LIMITS['api'];
        $uid = isset($this->CI->session) ? $this->CI->session->userdata('user_id') : null;
        $ip = Security_audit::client_ip();
        // quem está autenticado é limitado por usuário (não por IP compartilhado de escola); anônimo, por IP
        $key = $bucket . ':' . ($uid && in_array($bucket, ['llm', 'upload', 'export', 'api'], true) ? 'u' . $uid : 'ip' . $ip);
        if ($uid && $bucket === 'api') $limit *= 2;
        try {
            [$ok, $hits, $retry] = $this->hit($key, $limit, $window);
        } catch (\Throwable $e) { log_message('error', 'rate limit: ' . $e->getMessage()); return; } // falha do limitador não derruba o site
        if ($ok) return;
        if ($hits === $limit + 1) { // loga só o primeiro excesso da janela (evita inundar o log durante um ataque)
            $this->CI->security_audit->log('rate_limit', $bucket === 'login' ? 'high' : 'warning', ['bucket' => $bucket, 'limite' => $limit, 'janela_s' => $window]);
        }
        header('Retry-After: ' . max(1, $retry));
        $this->deny(429, 'Muitas requisições. Tente novamente em ' . max(1, $retry) . ' segundos.');
    }

    /** Limpa janelas antigas (chamada ocasional). */
    public function purge(): void { $this->CI->db->query('DELETE FROM security_rate_limits WHERE win < ?', [intdiv(time(), 60) - 1440]); }
}
