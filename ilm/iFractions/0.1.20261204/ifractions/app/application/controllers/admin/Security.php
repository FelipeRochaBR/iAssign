<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * admin/Security — monitoramento e alertas de atividades suspeitas (somente administrador/direção).
 *
 *   GET admin/security/summary             contagem por gravidade e por evento (24 h / 7 dias), IPs mais ativos, bloqueios, MFA
 *   GET admin/security/events?severity=&event=&ip=&user_id=&limit=&offset=     trilha de auditoria paginada
 *   GET admin/security/alerts              eventos high/critical das últimas 24 h (para um painel ou um robô de monitoramento)
 *   POST admin/security/purge              remove registros de auditoria mais antigos que AUDIT_RETENTION_DAYS (minimização de dados, LGPD)
 */
class Security extends Auth_Controller {

    public function __construct() {
        parent::__construct();
        $this->require_authentication_api(['admin', 'super_admin', 'diretor_pedagogico']);
    }

    private function _audit_access(string $what): void {
        $this->security_audit->log('auditoria_consultada', 'info', ['o_que' => $what]);
    }

    public function summary() {
        $this->_audit_access('summary');
        $sev = $this->db->query("SELECT severity, COUNT(*) n FROM security_audit_log WHERE created_at >= NOW() - INTERVAL 24 HOUR GROUP BY severity")->result_array();
        $ev24 = $this->db->query("SELECT event, COUNT(*) n FROM security_audit_log WHERE created_at >= NOW() - INTERVAL 24 HOUR GROUP BY event ORDER BY n DESC LIMIT 20")->result_array();
        $ev7 = $this->db->query("SELECT event, COUNT(*) n FROM security_audit_log WHERE created_at >= NOW() - INTERVAL 7 DAY GROUP BY event ORDER BY n DESC LIMIT 20")->result_array();
        $ips = $this->db->query("SELECT ip, COUNT(*) n, SUM(severity IN ('high','critical')) graves FROM security_audit_log
                                  WHERE created_at >= NOW() - INTERVAL 24 HOUR AND event IN ('login_falhou','login_bloqueado','rate_limit','csrf_origem_invalida','forca_bruta_suspeita','prompt_injection')
                                  GROUP BY ip ORDER BY n DESC LIMIT 10")->result_array();
        $mfa = $this->db->query("SELECT role, COUNT(*) total, SUM(mfa_enabled) com_mfa FROM users WHERE role IN ('admin','super_admin','diretor_pedagogico','professor') GROUP BY role")->result_array();
        $this->send_json(true, 'Resumo de segurança', [
            'ultimas_24h_por_gravidade' => array_column($sev, 'n', 'severity'), 'eventos_24h' => $ev24, 'eventos_7d' => $ev7, 'ips_suspeitos_24h' => $ips,
            'mfa_nos_perfis_privilegiados' => $mfa, 'mfa_obrigatorio' => ifr_env_list('MFA_REQUIRED_ROLES'), 'mfa_imposto' => ifr_env_bool('MFA_ENFORCE', false),
            'https_obrigatorio' => ifr_env_bool('FORCE_HTTPS', false), 'ambiente' => ENVIRONMENT,
        ]);
    }

    public function events() {
        $this->_audit_access('events');
        $limit = max(1, min(200, (int) ($this->input->get('limit') ?: 50))); $offset = max(0, (int) $this->input->get('offset'));
        $this->db->from('security_audit_log');
        foreach (['severity', 'event', 'ip'] as $f) { $v = $this->input->get($f); if (is_string($v) && $v !== '') $this->db->where($f, $v); }
        if ($uid = (int) $this->input->get('user_id')) $this->db->where('user_id', $uid);
        $total = $this->db->count_all_results('', false);
        $rows = $this->db->order_by('id', 'DESC')->limit($limit, $offset)->get()->result_array();
        $this->send_json(true, 'Trilha de auditoria', ['total' => $total, 'eventos' => $rows]);
    }

    public function alerts() {
        $this->_audit_access('alerts');
        $rows = $this->db->query("SELECT id, created_at, event, severity, ip, user_id, role, route, detail FROM security_audit_log
                                   WHERE severity IN ('high','critical') AND created_at >= NOW() - INTERVAL 24 HOUR ORDER BY id DESC LIMIT 200")->result_array();
        $this->send_json(true, 'Alertas das últimas 24 horas', ['total' => count($rows), 'alertas' => $rows]);
    }

    public function purge() {
        if ($this->input->method(true) !== 'POST') $this->send_json(false, 'Método não permitido', null, 405);
        $user = $this->check_authentication(['admin', 'super_admin']);
        if (!$user) $this->send_json(false, 'Acesso negado', null, 403);
        $days = max(30, (int) ifr_env('AUDIT_RETENTION_DAYS', 365));
        $this->db->query('DELETE FROM security_audit_log WHERE created_at < NOW() - INTERVAL ? DAY', [$days]);
        $n = (int) $this->db->affected_rows();
        $this->db->query("DELETE FROM tutor_events WHERE created_at < NOW() - INTERVAL ? DAY", [$days]);
        $this->ifr_guard->purge();
        $this->security_audit->log('auditoria_expurgada', 'warning', ['removidos' => $n, 'retencao_dias' => $days], (int) $user['user_id'], $user['role']);
        $this->send_json(true, 'Registros antigos removidos', ['removidos' => $n, 'retencao_dias' => $days]);
    }
}
