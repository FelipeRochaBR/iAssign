<?php
/**
 * Testes de segurança de integração (contra o servidor local) — php tests/security/http_test.php
 * Arquivos expostos, cabeçalhos, CSRF/CORS, força bruta e bloqueio, MFA (ativar, exigir, replay, recuperação), sessão (fixação, cookies),
 * controle de acesso (RBAC/IDOR), política de senha, injeção (SQL/XSS), rate limiting do LLM e trilha de auditoria.
 * Cria usuários temporários (ids 9020–9023) e limpa tudo no fim.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$site = 'http://localhost/ifracoes_pr'; $base = $site . '/app/index.php';
$root = dirname(__DIR__, 2);
require_once $root . '/php/env_loader.php';
require_once $root . '/app/application/libraries/tutor/Totp.php';
$db = new mysqli(ifr_env('DB_HOST', 'localhost'), ifr_env('DB_USER'), ifr_env('DB_PASS', ''), ifr_env('DB_NAME', 'db_ifraction')); $db->set_charset('utf8mb4');
$pass = 0; $fail = 0;
function ok($c, $n) { global $pass, $fail; if ($c) $pass++; else { $fail++; echo "  FALHOU: $n\n"; } }

function http(string $method, string $url, ?array $form = null, string $jar = '', array $headers = [], ?array $json = null, bool $withHeaders = false): array {
    $ch = curl_init($url);
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HEADER => $withHeaders, CURLOPT_HTTPHEADER => $headers];
    if ($jar) { $opt[CURLOPT_COOKIEJAR] = $jar; $opt[CURLOPT_COOKIEFILE] = $jar; }
    if ($form !== null) $opt[CURLOPT_POSTFIELDS] = http_build_query($form);
    if ($json !== null) { $opt[CURLOPT_POSTFIELDS] = json_encode($json); $opt[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json'; }
    curl_setopt_array($ch, $opt);
    $raw = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE); curl_close($ch);
    $head = $withHeaders ? substr($raw, 0, $hs) : ''; $body = $withHeaders ? substr($raw, $hs) : (string) $raw;
    return [$code, json_decode($body, true), $body, $head];
}
function reset_limits() { global $db; $db->query("DELETE FROM security_rate_limits"); $db->query("DELETE FROM security_audit_log WHERE event IN ('login_falhou','login_bloqueado','rate_limit','forca_bruta_suspeita')"); }
function jar() { return tempnam(sys_get_temp_dir(), 'sj'); }

// ── usuários de teste ──
$hash = password_hash('Tmp#Segura2026x', PASSWORD_BCRYPT);
$users = [['tmp_s1', 9020, 'student'], ['tmp_s2', 9021, 'student'], ['tmp_p1', 9022, 'professor']];
foreach ($users as [$u, $id, $role]) {
    $db->query("DELETE FROM users WHERE id = $id"); $db->query("CREATE TEMPORARY TABLE t_u SELECT * FROM users WHERE id = 1");
    $db->query("UPDATE t_u SET id = $id, username = '$u', email = '$u@example.com', password_hash = '" . $db->real_escape_string($hash) . "', full_name = 'Teste $u', role = '$role', mfa_enabled = 0, mfa_secret_enc = NULL, failed_login_attempts = 0, locked_until = NULL, is_active = 1");
    $db->query("INSERT INTO users SELECT * FROM t_u"); $db->query("DROP TEMPORARY TABLE t_u");
}
$db->query("DELETE FROM game_results WHERE id = 990020"); $db->query("INSERT INTO game_results(id, student_id, game_name, game_mode, game_difficulty, operator, result, time_spent, details, language) VALUES (990020, 9020, 'squareOne', 'a', 1, 'plus', 'error', 8, 'frac:1/4+2/4', 'pt')");
$db->query("INSERT INTO error_patterns(game_result_id, student_id, concept_id, error_type, error_category, description, status) VALUES (990020, 9020, 6, 'x', 'conceptual', 'somou os denominadores', 'pendente')");
reset_limits();
$PW = 'Tmp#Segura2026x';

echo "• arquivos e diretórios que não podem ser servidos\n";
@file_put_contents($root . '/uploads/_probe.php', '<?php echo "executou";');
foreach (['php/setup.php', 'php/config.php', 'php/env_loader.php', '.env', '.gitignore.env', 'composer.json', 'composer.lock', 'README.md', 'Menissa.md', 'Tutor.md', 'app/application/config/config.php', 'app/application/config/neo4j.php',
          'app/system/core/CodeIgniter.php', 'vendor/autoload.php', 'uploads/_probe.php', 'tools/', 'backups/db_ifraction.sql', 'app/api-docs/'] as $p) {
    [$c, , $b] = http('GET', "$site/$p"); ok($c === 403 || $c === 404, "bloqueado: $p (HTTP $c)"); ok(strpos($b, 'executou') === false && strpos($b, 'sk-ant') === false && strpos($b, 'JWT_SECRET') === false, "sem vazamento em $p");
}
@unlink($root . '/uploads/_probe.php');

echo "• cabeçalhos de segurança\n";
[, , , $h] = http('GET', "$site/login.html", null, '', [], null, true);
foreach (['Content-Security-Policy', 'X-Frame-Options: DENY', 'X-Content-Type-Options: nosniff', 'Referrer-Policy', 'Permissions-Policy', 'Cross-Origin-Opener-Policy'] as $x) ok(stripos($h, $x) !== false, "cabeçalho $x");
ok(stripos($h, "frame-ancestors 'none'") !== false && stripos($h, "object-src 'none'") !== false && stripos($h, 'connect-src') !== false, 'CSP sem plugins/enquadramento e com connect-src');
ok(stripos($h, 'X-Powered-By') === false, 'sem X-Powered-By');
[, , , $h2] = http('POST', "$base/auth/login", ['user_input' => 'x', 'password' => 'y'], '', [], null, true);
ok(stripos($h2, 'no-store') !== false, 'respostas da API sem cache (no-store)');

echo "• CSRF e CORS\n";
[$c] = http('POST', "$base/auth/login", ['user_input' => 'x', 'password' => 'y'], '', ['Origin: http://evil.example']); ok($c === 403, 'POST de origem alheia → 403 (CSRF)');
[$c] = http('POST', "$base/auth/login", ['user_input' => 'x', 'password' => 'y'], '', ['Origin: http://localhost']); ok($c === 401, 'POST da mesma origem segue');
[$c] = http('POST', "$base/auth/login", ['user_input' => 'x', 'password' => 'y'], '', ['Sec-Fetch-Site: cross-site']); ok($c === 403, 'Sec-Fetch-Site cross-site → 403');
[$c, , , $h3] = http('OPTIONS', "$base/api/graph_kt/trail", null, '', ['Origin: http://evil.example', 'Access-Control-Request-Method: GET'], null, true); ok($c === 403 && stripos($h3, 'Access-Control-Allow-Origin') === false, 'CORS: pré-voo de origem alheia recusado');
[, , , $h4] = http('GET', "$base/api/graph_kt/trail", null, '', ['Origin: http://evil.example'], null, true); ok(stripos($h4, 'Access-Control-Allow-Origin') === false, 'CORS: nunca devolve Allow-Origin para origem alheia');
reset_limits();

echo "• força bruta, bloqueio e enumeração de usuários\n";
$t0 = microtime(true); [$c1, $r1] = http('POST', "$base/auth/login", ['user_input' => 'tmp_s1', 'password' => 'errada-errada']); $tReal = microtime(true) - $t0;
$t0 = microtime(true); [$c2, $r2] = http('POST', "$base/auth/login", ['user_input' => 'nao_existe_zz', 'password' => 'errada-errada']); $tFake = microtime(true) - $t0;
ok($c1 === 401 && $c2 === 401 && $r1['message'] === $r2['message'], 'mesma resposta para usuário existente e inexistente');
ok($tFake > $tReal * 0.35, sprintf('tempo parecido (existente %.0f ms, inexistente %.0f ms)', $tReal * 1000, $tFake * 1000));
for ($i = 0; $i < 6; $i++) [$c] = http('POST', "$base/auth/login", ['user_input' => 'ghost_user_x', 'password' => 'x' . $i . 'aaaaaaaaaaa']);
ok($c === 429, 'usuário inexistente também é bloqueado após as falhas (HTTP ' . $c . ')');
[$c, $r] = http('POST', "$base/auth/login", ['user_input' => 'tmp_s2', 'password' => $PW]); ok($c === 200 || $c === 429, 'login de outra conta segue (ou limitado por IP)');
$q = $db->query("SELECT COUNT(*) n FROM security_audit_log WHERE event = 'login_falhou'")->fetch_assoc(); ok((int) $q['n'] >= 5, 'falhas de login auditadas');
$q = $db->query("SELECT COUNT(*) n FROM security_audit_log WHERE event = 'login_bloqueado'")->fetch_assoc(); ok((int) $q['n'] >= 1, 'bloqueio auditado');
$q = $db->query("SELECT COUNT(*) n FROM security_audit_log WHERE detail LIKE '%segura%' OR detail LIKE '%errada%'")->fetch_assoc(); ok((int) $q['n'] === 0, 'a senha digitada nunca vai para o log');
reset_limits(); $db->query("UPDATE users SET failed_login_attempts = 0, locked_until = NULL WHERE id IN (9020, 9021, 9022)");

echo "• injeção (SQL/NoSQL/XSS) e política de senha\n";
[$c, $r] = http('POST', "$base/auth/login", ['user_input' => "' OR '1'='1' -- ", 'password' => "' OR '1'='1"]); ok($c === 401, 'SQL injection no login → 401');
[$c, $r] = http('POST', "$base/auth/login", ['user_input' => 'admin"; DROP TABLE users; --', 'password' => 'x']); ok($c === 401, 'DROP TABLE no login → 401');
$q = $db->query("SELECT COUNT(*) n FROM users")->fetch_assoc(); ok((int) $q['n'] > 3, 'a tabela users continua íntegra');
reset_limits();
$jS = jar(); [$c] = http('POST', "$base/auth/login", ['user_input' => 'tmp_s1', 'password' => $PW], $jS); ok($c === 200, 'login do aluno de teste');
foreach (["1 OR 1=1", "1; SELECT SLEEP(5)", "1' UNION SELECT password_hash FROM users-- "] as $inj) {
    $t0 = microtime(true); [$c, $r, $b] = http('GET', "$base/api/graph_kt/trail?student_id=" . rawurlencode($inj), null, $jS);
    ok($c < 500 && stripos($b, 'sql') === false && stripos($b, 'mysqli') === false && (microtime(true) - $t0) < 4, "student_id malicioso tratado sem erro de banco: " . substr($inj, 0, 20));
}
$weak = ['123456', 'senha12345', 'abcdefghij', 'tmpuser12345x'];
foreach ($weak as $w) { [$c, $r] = http('POST', "$base/auth/register", ['full_name' => 'Fulano', 'email' => 'fulano_zz@example.com', 'username' => 'tmpuser12345x', 'password' => $w, 'confirm_password' => $w]); ok($c === 400, "senha fraca recusada: $w"); }
[$c, $r] = http('POST', "$base/auth/register", ['full_name' => '<script>alert(1)</script>Zé', 'email' => 'tmpxss_zz@example.com', 'username' => 'tmpxss_zz', 'password' => 'Forte#Senha2026', 'confirm_password' => 'Forte#Senha2026']);
$row = $db->query("SELECT full_name FROM users WHERE username = 'tmpxss_zz'")->fetch_assoc();
ok($c === 200 && $row && stripos($row['full_name'], '<script') === false, 'XSS no cadastro é neutralizado antes de gravar');
$db->query("DELETE FROM users WHERE username IN ('tmpxss_zz')"); reset_limits();

echo "• sessão e cookies\n";
$jF = jar(); file_put_contents($jF, "# Netscape HTTP Cookie File\n#HttpOnly_localhost\tFALSE\t/\tFALSE\t0\tifracoes_ci_session\tfixadaporumatacante0000000000000000000\n");
[$c, , , $hl] = http('POST', "$base/auth/login", ['user_input' => 'tmp_s2', 'password' => $PW], $jF, [], null, true);
preg_match_all('/Set-Cookie: ifracoes_ci_session=([^;]+);([^\r\n]*)/i', $hl, $m);
ok($c === 200 && !empty($m[1]) && $m[1][0] !== 'fixadaporumatacante0000000000000000000', 'id de sessão novo depois do login (anti fixação)');
ok(!empty($m[2]) && stripos($m[2][0], 'HttpOnly') !== false, 'cookie de sessão HttpOnly'); ok(!empty($m[2]) && stripos($m[2][0], 'SameSite=Lax') !== false, 'cookie de sessão SameSite=Lax');
[$c] = http('POST', "$base/auth/logout", null, $jF); [$c2] = http('GET', "$base/api/graph_kt/trail", null, $jF); ok($c2 === 401 || $c2 === 403, 'depois do logout a sessão não vale mais');

echo "• controle de acesso (RBAC e isolamento entre alunos)\n";
$j0 = jar();
foreach (['api/graph_kt/trail', 'api/graph_kt/student', 'api/tutor_ia/errors', 'api/tutor_ia/my_data', 'api/graph_kt/turma', 'admin/users/list', 'professor/classes/list', 'api/neo4j_tutor/graph', 'api/knowledge_graph/graph', 'student/stats'] as $e) {
    [$c] = http('GET', "$base/$e", null, $j0); ok(in_array($c, [401, 403], true), "sem login → recusado: $e (HTTP $c)");
}
reset_limits();
foreach (['api/graph_kt/turma', 'api/graph_kt/dashboard', 'admin/users/list', 'admin/backup/list', 'admin/analytics/overview', 'api/tutor_ia/metrics', 'professor/students/list', 'diretor/dashboard', 'api/knowledge_graph/error_graph?class_id=1', 'api/knowledge_graph/bayesian?class_id=1', 'api/knowledge_graph/bayesian', 'api/knowledge_graph/bkt_class?class_id=1'] as $e) {
    [$c] = http('GET', "$base/$e", null, $jS); ok(in_array($c, [401, 403, 302, 404], true), "aluno não acessa: $e (HTTP $c)");
}
[$c, $r] = http('GET', "$base/api/graph_kt/student?student_id=9021", null, $jS); ok($c === 200 && (int) ($r['data']['student_id'] ?? 0) === 9020, 'aluno pedindo student_id de outro recebe os PRÓPRIOS dados (IDOR neutralizado)');
[$c, $r] = http('GET', "$base/api/neo4j_tutor/graph?student_id=9021", null, $jS); ok($c === 403 || $c === 503 || $c === 422, 'grafo de outro aluno é recusado (HTTP ' . $c . ')');
[$c, $r] = http('POST', "$base/api/graph_kt/exercise_request", null, $jS, [], ['tipo' => 'mais', 'student_id' => 9021]);
$q = $db->query("SELECT COUNT(*) n FROM adaptive_exercise_requests WHERE student_id = 9021")->fetch_assoc(); ok((int) $q['n'] === 0, 'ação em nome de outro aluno ignorada');
$q = $db->query("SELECT COUNT(*) n FROM security_audit_log WHERE event IN ('csrf_origem_invalida')")->fetch_assoc(); ok((int) $q['n'] >= 1, 'tentativas de CSRF auditadas');

echo "• MFA (professor)\n";
$jP = jar(); [$c, $r] = http('POST', "$base/auth/login", ['user_input' => 'tmp_p1', 'password' => $PW], $jP); ok($c === 200 && !empty($r['data']['mfa_recommended']), 'professor sem MFA: login com aviso de configuração obrigatória');
[$c, $r] = http('POST', "$base/auth/mfa_setup", [], $jP); ok($c === 200 && !empty($r['data']['secret']) && strpos($r['data']['otpauth_uri'] ?? '', 'otpauth://') === 0, 'gera segredo e URI');
$secret = $r['data']['secret'] ?? '';
$enc = $db->query("SELECT mfa_secret_enc FROM users WHERE id = 9022")->fetch_assoc()['mfa_secret_enc'] ?? ''; ok($enc !== '' && strpos($enc, $secret) === false, 'o segredo do MFA é guardado CIFRADO');
[$c] = http('POST', "$base/auth/mfa_enable", ['code' => '000000'], $jP); ok($c === 401, 'código errado não ativa');
$s0 = IfrTutor_Totp::step(); [$c, $r] = http('POST', "$base/auth/mfa_enable", ['code' => IfrTutor_Totp::code($secret, $s0)], $jP);
ok($c === 200 && count($r['data']['recovery_codes'] ?? []) === 8, 'ativa com o código certo e mostra 8 códigos de recuperação'); $rec = $r['data']['recovery_codes'] ?? [];
$hashes = $db->query("SELECT mfa_recovery_hash FROM users WHERE id = 9022")->fetch_assoc()['mfa_recovery_hash'] ?? ''; ok($hashes !== '' && strpos($hashes, $rec[0] ?? 'zzz') === false, 'códigos de recuperação guardados só como hash');
http('POST', "$base/auth/logout", null, $jP); reset_limits();
$jP2 = jar(); [$c, $r] = http('POST', "$base/auth/login", ['user_input' => 'tmp_p1', 'password' => $PW], $jP2); ok($c === 401 && !empty($r['data']['mfa_required']), 'com MFA ativo o login exige o código');
[$c] = http('GET', "$base/api/tutor_ia/metrics", null, $jP2); ok($c === 401 || $c === 403, 'sem o segundo fator não há sessão');
[$c, $r] = http('POST', "$base/auth/login", ['user_input' => 'tmp_p1', 'password' => $PW, 'otp' => '123456'], $jP2); ok($c === 401, 'código MFA errado → 401');
[$c, $r] = http('POST', "$base/auth/login", ['user_input' => 'tmp_p1', 'password' => 'senha-errada', 'otp' => IfrTutor_Totp::code($secret, IfrTutor_Totp::step() + 1)], $jP2); ok($c === 401, 'senha errada com código certo → 401');
$next = IfrTutor_Totp::code($secret, IfrTutor_Totp::step() + 1);
[$c, $r] = http('POST', "$base/auth/login", ['user_input' => 'tmp_p1', 'password' => $PW, 'otp' => $next], $jP2); ok($c === 200, 'login com senha + código certos');
http('POST', "$base/auth/logout", null, $jP2);
$jP3 = jar(); [$c] = http('POST', "$base/auth/login", ['user_input' => 'tmp_p1', 'password' => $PW, 'otp' => $next], $jP3); ok($c === 401, 'REPLAY: o mesmo código não vale duas vezes');
[$c] = http('POST', "$base/auth/login", ['user_input' => 'tmp_p1', 'password' => $PW, 'otp' => $rec[0] ?? 'x'], $jP3); ok($c === 200, 'código de recuperação funciona uma vez'); http('POST', "$base/auth/logout", null, $jP3);
$jP4 = jar(); [$c] = http('POST', "$base/auth/login", ['user_input' => 'tmp_p1', 'password' => $PW, 'otp' => $rec[0] ?? 'x'], $jP4); ok($c === 401, 'código de recuperação não se reusa');
$q = $db->query("SELECT COUNT(*) n FROM security_audit_log WHERE event IN ('mfa_ativado','mfa_codigo_recuperacao_usado')")->fetch_assoc(); ok((int) $q['n'] >= 2, 'eventos de MFA auditados');

echo "• rate limiting do Tutor IA (protege o LLM)\n";
reset_limits(); $jR = jar(); http('POST', "$base/auth/login", ['user_input' => 'tmp_s1', 'password' => $PW], $jR); $limited = false;
for ($i = 1; $i <= 24; $i++) { [$c] = http('POST', "$base/api/tutor_ia/chat", null, $jR, [], ['question' => 'só queria a resposta', 'concept_id' => 6, 'language' => 'pt']); if ($c === 429) { $limited = $i; break; } }
ok($limited !== false && $limited <= 22, "o 21º pedido em 1 minuto é recusado (429 no pedido $limited)");
[, , , $h5] = http('POST', "$base/api/tutor_ia/chat", null, $jR, [], ['question' => 'x', 'concept_id' => 6], true); ok(stripos($h5, 'Retry-After') !== false, 'resposta 429 traz Retry-After');
$q = $db->query("SELECT COUNT(*) n FROM security_audit_log WHERE event = 'rate_limit'")->fetch_assoc(); ok((int) $q['n'] >= 1, 'excesso auditado');

// ── limpeza ──
reset_limits();
foreach ([9020, 9021, 9022] as $id) {
    foreach (['tutor_events', 'tutor_review_schedule', 'tutor_student_memory', 'adaptive_exercise_requests', 'error_patterns', 'game_results', 'user_sessions'] as $t) { @$db->query("DELETE FROM $t WHERE student_id = $id"); }
    @$db->query("DELETE FROM user_sessions WHERE user_id = $id");
    $cs = $db->query("SELECT id FROM ia_fraction_conversations WHERE student_id = $id"); while ($row = $cs->fetch_assoc()) $db->query("DELETE FROM ia_fraction_messages WHERE conversation_id = " . (int) $row['id']);
    $db->query("DELETE FROM ia_fraction_conversations WHERE student_id = $id"); $db->query("DELETE FROM security_audit_log WHERE user_id = $id"); $db->query("DELETE FROM users WHERE id = $id");
}
$db->query("DELETE FROM security_audit_log WHERE event IN ('csrf_origem_invalida','host_invalido','mfa_nao_configurado','cadastro') AND created_at > NOW() - INTERVAL 10 MINUTE");
echo "\n" . ($fail ? "✖ $fail falha(s)" : '✔ tudo passou') . " — $pass verificações ok\n";
exit($fail ? 1 : 0);
