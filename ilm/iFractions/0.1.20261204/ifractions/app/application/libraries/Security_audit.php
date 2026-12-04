<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Security_audit — trilha de auditoria e alertas de segurança (OWASP A09, LGPD art. 37/46).
 *
 *   $this->load->library('security_audit');
 *   $this->security_audit->log('login_falhou', 'warning', ['usuario' => $u], $userId, $role);
 *
 * Grava em security_audit_log (nunca grava senhas, tokens nem o texto de conversas), com o IP e a rota. Eventos de
 * severidade high/critical também vão para o log de erros do servidor e, se SECURITY_ALERT_EMAIL estiver definido,
 * geram um e-mail de alerta (no máximo 1 por evento a cada 10 minutos). Falhar ao auditar NUNCA derruba a requisição.
 */
class Security_audit {

    const SENSITIVE_KEYS = '/pass|senha|token|secret|authorization|cookie|api[_-]?key|code|otp/i';

    private $CI;

    public function __construct() { $this->CI =& get_instance(); }

    public static function client_ip(): string {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        // só confia em X-Forwarded-For quando o proxy é conhecido (TRUSTED_PROXIES no .env)
        $trusted = function_exists('ifr_env_list') ? ifr_env_list('TRUSTED_PROXIES') : [];
        if ($trusted && in_array($ip, $trusted, true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        }
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    /** Remove valores sensíveis e limita o tamanho antes de gravar. */
    public static function scrub($detail): string {
        if (is_array($detail)) {
            foreach ($detail as $k => $v) {
                if (preg_match(self::SENSITIVE_KEYS, (string) $k)) $detail[$k] = '[oculto]';
                elseif (is_array($v)) $detail[$k] = json_decode(self::scrub($v), true);
                elseif (is_string($v) && mb_strlen($v) > 200) $detail[$k] = mb_substr($v, 0, 200) . '…';
            }
            $detail = json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }
        return mb_substr((string) $detail, 0, 2000);
    }

    public function log(string $event, string $severity = 'info', $detail = null, ?int $userId = null, ?string $role = null): void {
        try {
            if ($userId === null && isset($this->CI->session)) { $uid = $this->CI->session->userdata('user_id'); $userId = $uid ? (int) $uid : null; }
            if ($role === null && isset($this->CI->session)) { $role = $this->CI->session->userdata('role') ?: null; }
            $row = [
                'user_id' => $userId, 'role' => $role ? substr($role, 0, 30) : null, 'ip' => self::client_ip(), 'event' => substr($event, 0, 60),
                'severity' => in_array($severity, ['info', 'warning', 'high', 'critical'], true) ? $severity : 'info',
                'route' => substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 160), 'detail' => self::scrub($detail),
                'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200),
            ];
            $this->CI->db->insert('security_audit_log', $row);
            if (in_array($row['severity'], ['high', 'critical'], true)) $this->alert($row);
        } catch (\Throwable $e) { log_message('error', 'audit: ' . $e->getMessage()); }
    }

    private function alert(array $row): void {
        log_message('error', sprintf('[SEGURANÇA %s] %s ip=%s user=%s %s', strtoupper($row['severity']), $row['event'], $row['ip'], $row['user_id'] ?? '-', $row['detail']));
        $to = function_exists('ifr_env') ? ifr_env('SECURITY_ALERT_EMAIL') : null;
        if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) return;
        $flag = sys_get_temp_dir() . '/ifr_alert_' . md5($row['event'] . $row['ip']) . '.flag';
        if (is_file($flag) && time() - filemtime($flag) < 600) return;   // no máximo 1 e-mail por evento/IP a cada 10 min
        @touch($flag);
        @mail($to, '[iFrações] Alerta de segurança: ' . $row['event'], "Gravidade: {$row['severity']}\nEvento: {$row['event']}\nIP: {$row['ip']}\nUsuário: " . ($row['user_id'] ?? '-') . "\nRota: {$row['route']}\nDetalhe: {$row['detail']}\nQuando: " . date('c'));
    }

    /** Quantos eventos de um tipo ocorreram para um IP/usuário na janela (detecção de atividade suspeita). */
    public function count_recent(string $event, int $minutes, ?string $ip = null, ?int $userId = null): int {
        try {
            $this->CI->db->where('event', $event)->where('created_at >=', date('Y-m-d H:i:s', time() - $minutes * 60));
            if ($ip) $this->CI->db->where('ip', $ip);
            if ($userId) $this->CI->db->where('user_id', $userId);
            return (int) $this->CI->db->count_all_results('security_audit_log');
        } catch (\Throwable $e) { return 0; }
    }
}
