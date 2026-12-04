<?php
/**
 * Testes de segurança (unitários, sem servidor) — php tests/security/run.php
 * TOTP (vetores oficiais da RFC 6238), criptografia AES-256-GCM, CORS/CSRF (origem), limitador, mascaramento de logs, política de senha
 * e arquivos/cabeçalhos expostos (análise estática do repositório).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASEPATH', __DIR__);                // as bibliotecas do CI exigem a constante
$root = dirname(__DIR__, 2);
require_once $root . '/php/env_loader.php';
foreach (['tutor/Totp', 'Ifr_crypto', 'Ifr_guard', 'Security_audit'] as $c) require_once $root . '/app/application/libraries/' . $c . '.php';

$pass = 0; $fail = 0;
function ok($c, $n) { global $pass, $fail; if ($c) $pass++; else { $fail++; echo "  FALHOU: $n\n"; } }
function suite($n, $fn) { echo "• $n\n"; $fn(); }

suite('MFA: TOTP (vetores da RFC 6238, SHA-1)', function () {
    $secret = IfrTutor_Totp::base32_encode('12345678901234567890');
    foreach ([59 => '94287082', 1111111109 => '07081804', 1111111111 => '14050471', 1234567890 => '89005924', 2000000000 => '69279037'] as $t => $expect8) {
        ok(IfrTutor_Totp::code($secret, IfrTutor_Totp::step($t), 8) === $expect8, "código de 8 dígitos em t=$t");
        ok(IfrTutor_Totp::code($secret, IfrTutor_Totp::step($t), 6) === substr($expect8, -6), "código de 6 dígitos em t=$t");
    }
    ok(IfrTutor_Totp::base32_decode(IfrTutor_Totp::base32_encode("segredo\x00\xff")) === "segredo\x00\xff", 'base32 ida e volta');
    $now = 1700000000; $code = IfrTutor_Totp::code($secret, IfrTutor_Totp::step($now));
    $s = IfrTutor_Totp::verify($secret, $code, 0, $now); ok($s === IfrTutor_Totp::step($now), 'aceita o código atual');
    ok(IfrTutor_Totp::verify($secret, $code, $s, $now) === null, 'REUSO do mesmo código é recusado');
    ok(IfrTutor_Totp::verify($secret, IfrTutor_Totp::code($secret, IfrTutor_Totp::step($now) - 1), 0, $now) !== null, 'tolera 1 passo de atraso do relógio');
    ok(IfrTutor_Totp::verify($secret, IfrTutor_Totp::code($secret, IfrTutor_Totp::step($now) - 5), 0, $now) === null, 'recusa código velho (5 passos)');
    ok(IfrTutor_Totp::verify($secret, '12345', 0, $now) === null && IfrTutor_Totp::verify($secret, 'abcdef', 0, $now) === null, 'recusa formato inválido');
    ok(IfrTutor_Totp::verify($secret, '000000', 0, $now) === null || IfrTutor_Totp::code($secret, IfrTutor_Totp::step($now)) === '000000', 'recusa código errado');
    $rc = IfrTutor_Totp::recovery_codes(8); ok(count(array_unique($rc)) === 8 && preg_match('/^[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}$/', $rc[0]) === 1, 'códigos de recuperação únicos');
    ok(IfrTutor_Totp::hash_recovery(' ' . strtoupper($rc[0]) . ' ') === IfrTutor_Totp::hash_recovery($rc[0]), 'hash do código de recuperação ignora caixa/espaços');
    ok(strpos(IfrTutor_Totp::uri('ABC', 'a@b.c'), 'otpauth://totp/iFracoes%3Aa%40b.c?secret=ABC') === 0, 'URI otpauth');
});

suite('criptografia: AES-256-GCM', function () {
    $msg = 'dados sensíveis: ' . str_repeat('ç', 1000);
    $s = Ifr_crypto::seal($msg); ok(Ifr_crypto::is_sealed($s) && strpos($s, 'sensíveis') === false, 'cifra e não deixa texto legível');
    ok(Ifr_crypto::open($s) === $msg, 'decifra igual');
    ok(Ifr_crypto::seal($msg) !== $s, 'IV aleatório (duas cifras diferentes)');
    $bad = $s; $bad[strlen($bad) - 3] = chr(ord($bad[strlen($bad) - 3]) ^ 1); ok(Ifr_crypto::open($bad) === null, 'adulteração é detectada (integridade)');
    ok(Ifr_crypto::open('texto qualquer') === null, 'texto não cifrado → null');
    ok(Ifr_crypto::open_b64(Ifr_crypto::seal_b64('olá')) === 'olá', 'versão base64 (colunas do banco)');
});

suite('CSRF/CORS: origem permitida', function () {
    $G = 'Ifr_guard';
    ok($G::origin_allowed(null, 'localhost') === true, 'sem Origin (cliente não-navegador) passa; a sessão continua exigida');
    ok($G::origin_allowed('http://localhost', 'localhost') === true, 'mesma origem');
    ok($G::origin_allowed('http://localhost:8080', 'localhost:8080') === true, 'mesma origem com porta');
    ok($G::origin_allowed('http://evil.example', 'localhost') === false, 'origem alheia recusada');
    ok($G::origin_allowed('http://localhost.evil.example', 'localhost') === false, 'subdomínio malicioso recusado');
    ok($G::origin_allowed('null', 'localhost') === false, 'Origin "null" (iframe/arquivo local) recusada');
    ok($G::origin_allowed('https://escola.example', 'localhost', ['https://escola.example']) === true, 'origem na lista CORS');
    ok($G::origin_allowed('https://outra.example', 'localhost', ['https://escola.example']) === false, 'origem fora da lista CORS');
    ok($G::is_unsafe_method('POST') && $G::is_unsafe_method('delete') && !$G::is_unsafe_method('GET'), 'métodos que alteram dados');
});

suite('rate limiting: classificação das rotas', function () {
    $G = 'Ifr_guard';
    ok($G::bucket_for('auth/login') === 'login' && $G::bucket_for('api/v1/auth/login') === 'login', 'login');
    ok($G::bucket_for('auth/register') === 'register', 'cadastro'); ok($G::bucket_for('auth/change_password') === 'password', 'troca de senha');
    ok($G::bucket_for('auth/mfa_enable') === 'mfa', 'mfa'); ok($G::bucket_for('api/tutor_ia/chat') === 'llm', 'tutor/LLM');
    ok($G::bucket_for('api/import_csv/upload') === 'upload', 'upload'); ok($G::bucket_for('admin/backup/download') === 'export', 'backup');
    ok($G::bucket_for('api/graph_kt/student') === 'api', 'demais rotas');
    foreach ($G::LIMITS as $b => [$l, $w]) ok($l > 0 && $w > 0, "limite do bucket $b válido");
    ok($G::LIMITS['login'][0] <= 10 && $G::LIMITS['llm'][0] <= 30, 'login e LLM têm limites baixos');
});

suite('auditoria: mascaramento de dados sensíveis', function () {
    $d = json_decode(Security_audit::scrub(['usuario' => 'ana', 'password' => 'segredo', 'token' => 'abc', 'otp_code' => '123456', 'api_key' => 'k', 'texto' => str_repeat('x', 500)]), true);
    ok($d['password'] === '[oculto]' && $d['token'] === '[oculto]' && $d['otp_code'] === '[oculto]' && $d['api_key'] === '[oculto]', 'senha, token, código e chave ocultos');
    ok($d['usuario'] === 'ana', 'campos comuns preservados'); ok(mb_strlen($d['texto']) <= 201, 'textos longos são cortados');
    ok(mb_strlen(Security_audit::scrub(str_repeat('a', 5000))) <= 2000, 'limite de tamanho do registro');
});

suite('repositório: nada sensível exposto ou embutido no código', function () use ($root) {
    $src = ''; foreach (['app/application/config/config.php', 'app/application/config/database.php', 'app/application/config/jwt.php', 'app/application/config/neo4j.php', 'app/application/config/llphant_secrets.php', 'php/config.php'] as $f) $src .= file_get_contents("$root/$f");
    ok(!preg_match('/sk-ant-[A-Za-z0-9_\-]{20,}/', $src), 'nenhuma chave de API da Anthropic no código');
    ok(strpos($src, 'iFr4c0es_LInE') === false, 'nenhum segredo de assinatura/criptografia no código');
    ok(strpos($src, 'IfrIA_Neo4j') === false, 'nenhuma senha do Neo4j no código');
    ok(!preg_match("/'password'\s*=>\s*'[^']+'/", file_get_contents("$root/app/application/config/database.php")), 'senha do banco fora do código');
    ok(strpos(file_get_contents("$root/app/application/config/database.php"), "'root'") === false, 'o app não usa o usuário root do MySQL');
    $gi = @file_get_contents("$root/.gitignore"); ok($gi !== false && strpos($gi, '.env') !== false, '.env no .gitignore');
    ok(is_file("$root/.env") && strlen((string) ifr_env('JWT_SECRET', '')) >= 32 && strlen((string) ifr_env('APP_ENCRYPTION_KEY', '')) >= 32, 'JWT_SECRET forte no .env');
    foreach (['php', 'vendor', 'uploads', 'app/system'] as $d) ok(is_file("$root/$d/.htaccess"), "$d/.htaccess presente");
    $ht = file_get_contents("$root/.htaccess");
    foreach (['Content-Security-Policy', 'frame-ancestors', 'X-Content-Type-Options', 'Strict-Transport-Security', 'Permissions-Policy', 'Referrer-Policy', 'connect-src'] as $h) ok(strpos($ht, $h) !== false, "cabeçalho $h configurado");
    ok(strpos($ht, "object-src 'none'") !== false && strpos($ht, "frame-ancestors 'none'") !== false, 'CSP: sem plugins e sem enquadramento');
    $cfg = file_get_contents("$root/app/application/config/config.php");
    ok(preg_match("/cookie_httponly'\]\s*=\s*TRUE/i", $cfg) === 1, 'cookie de sessão HttpOnly'); ok(preg_match("/sess_regenerate_destroy'\]\s*=\s*TRUE/i", $cfg) === 1, 'regeneração de sessão destrói a antiga');
    ok(preg_match("/cookie_samesite'\]\s*=\s*'(Lax|Strict)'/", $cfg) === 1, 'cookie SameSite');
});

suite('código: consultas parametrizadas (análise estática)', function () use ($root) {
    $bad = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app/application', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (substr($f, -4) !== '.php' || strpos($f, 'third_party') !== false || strpos($f, DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR) !== false) continue;
        foreach (file($f) as $n => $line) {
            // consulta montada com variável de ENTRADA do usuário dentro da string SQL
            if (preg_match('/->query\(\s*"[^"]*\$_(GET|POST|REQUEST|COOKIE)\b/', $line) || preg_match('/->query\(\s*\'[^\']*\'\s*\.\s*\$_(GET|POST|REQUEST|COOKIE)\b/', $line)
                || preg_match('/(MATCH|CREATE|MERGE)\s*\([^)]*\{[^}]*\.\s*\$(?:_GET|_POST|body|input)/i', $line)) $bad[] = str_replace($root, '', $f) . ':' . ($n + 1);
        }
    }
    ok(!$bad, 'nenhuma consulta SQL/Cypher montada com entrada do usuário' . ($bad ? ' → ' . implode(', ', $bad) : ''));
});

suite('backups cifrados (ciclo completo com a ferramenta de linha de comando)', function () use ($root) {
    $sql = "-- backup de teste\nINSERT INTO alunos VALUES ('Maria da Silva', 'maria@escola.example');\n";
    $enc = "$root/backups/_teste_cifrado.sql"; $dec = "$root/backups/_teste_cifrado.decifrado.sql";
    file_put_contents($enc, Ifr_crypto::seal($sql));
    ok(strpos(file_get_contents($enc), 'Maria da Silva') === false && strpos(file_get_contents($enc), 'maria@escola') === false, 'o arquivo no disco não mostra nomes nem e-mails');
    $out = shell_exec('"' . PHP_BINARY . '" "' . $root . '/tools/decrypt_backup.php" "' . $enc . '" "' . $dec . '" 2>&1');
    ok(strpos((string) $out, 'ok:') === 0 && is_file($dec) && file_get_contents($dec) === $sql, 'a ferramenta decifra para o SQL original');
    $raw = file_get_contents($enc); $raw[strlen($raw) - 5] = chr(ord($raw[strlen($raw) - 5]) ^ 1); file_put_contents($enc, $raw); @unlink($dec);
    shell_exec('"' . PHP_BINARY . '" "' . $root . '/tools/decrypt_backup.php" "' . $enc . '" "' . $dec . '" 2>&1');
    ok(!is_file($dec), 'backup adulterado NÃO é decifrado'); @unlink($enc); @unlink($dec);
});
echo "\n" . ($fail ? "✖ $fail falha(s)" : '✔ tudo passou') . " — $pass verificações ok\n";
exit($fail ? 1 : 0);
