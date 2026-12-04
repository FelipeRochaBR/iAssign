<?php
/**
 * Teste de concorrência: dispara dezenas de requisições simultâneas às APIs da Trilha e exige que NENHUMA dê erro 500.
 * (Reproduz o erro «Resposta inválida (HTTP 500)» causado por putenv()/getenv() em threads do Apache no Windows.)
 *   php tests/security/concurrency_test.php [--n=80]
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$n = 80; foreach ($argv as $a) if (strpos($a, '--n=') === 0) $n = (int) substr($a, 4);
$base = 'http://localhost/ifracoes_pr/app/index.php';
$root = dirname(__DIR__, 2); require_once $root . '/php/env_loader.php';
$db = new mysqli(ifr_env('DB_HOST', 'localhost'), ifr_env('DB_USER'), ifr_env('DB_PASS', ''), ifr_env('DB_NAME', 'db_ifraction'));
$id = 9050; $pw = 'Tmp#Segura2026x';
$db->query("DELETE FROM users WHERE id = $id"); $db->query("CREATE TEMPORARY TABLE t_u SELECT * FROM users WHERE id = 1");
$db->query("UPDATE t_u SET id = $id, username = 'tmp_c50', email = 'tmp_c50@example.com', password_hash = '" . $db->real_escape_string(password_hash($pw, PASSWORD_BCRYPT)) . "', role = 'student', mfa_enabled = 0, mfa_secret_enc = NULL, failed_login_attempts = 0, locked_until = NULL, is_active = 1");
$db->query("INSERT INTO users SELECT * FROM t_u"); $db->query("DROP TEMPORARY TABLE t_u"); $db->query("DELETE FROM security_rate_limits");
$ch = curl_init("$base/auth/login");
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_POSTFIELDS => http_build_query(['user_input' => 'tmp_c50', 'password' => $pw])]);
$raw = curl_exec($ch); $login = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
// o CI manda vários Set-Cookie (cria, apaga, recria o id da sessão): vale o ÚLTIMO, como num navegador
preg_match_all('/Set-Cookie: (ifracoes_ci_session=[^;]+)/i', (string) $raw, $mm); $cookie = $mm[1] ? end($mm[1]) : '';
$paths = ['api/graph_kt/trail', 'api/graph_kt/student', 'api/graph_kt/trail_stages', 'api/graph_kt/trail_overview', 'student/stats', 'api/tutor_ia/errors'];
$mh = curl_multi_init(); $hs = [];
for ($i = 0; $i < $n; $i++) {
    $c = curl_init("$base/" . $paths[$i % count($paths)]);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => $cookie, CURLOPT_TIMEOUT => 120]); curl_multi_add_handle($mh, $c); $hs[] = $c;
}
do { curl_multi_exec($mh, $run); curl_multi_select($mh, 1); } while ($run > 0);
$codes = []; foreach ($hs as $c) { $k = curl_getinfo($c, CURLINFO_HTTP_CODE); $codes[$k] = ($codes[$k] ?? 0) + 1; }
ksort($codes); echo "login=$login  respostas: " . json_encode($codes) . "\n";
$db->query("DELETE FROM user_sessions WHERE user_id = $id"); $db->query("DELETE FROM security_audit_log WHERE user_id = $id"); $db->query("DELETE FROM users WHERE id = $id"); $db->query("DELETE FROM security_rate_limits");
$bad = array_sum(array_filter($codes, function ($k) { return $k >= 500 || $k === 0; }, ARRAY_FILTER_USE_KEY));
echo $bad ? "✖ $bad requisição(ões) com erro de servidor\n" : "✔ nenhuma falha 500 em $n requisições simultâneas\n"; exit($bad ? 1 : 0);
