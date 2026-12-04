<?php
/** Roda todas as suítes de teste: php tests/run_all.php [--http]   (--http inclui as de integração, que precisam do servidor local ligado) */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$suites = ['tests/tutor/run.php', 'tests/rag/run.php', 'tests/security/run.php'];
if (in_array('--http', $argv, true)) { $suites[] = 'tests/tutor/http_test.php'; $suites[] = 'tests/security/http_test.php'; $suites[] = 'tests/security/concurrency_test.php'; }
$bad = 0;
foreach ($suites as $s) {
    echo "\n=== $s ===\n"; passthru('"' . PHP_BINARY . '" "' . dirname(__DIR__) . '/' . $s . '"', $code);
    if ($code !== 0) $bad++;
}
echo "\n" . ($bad ? "✖ $bad suíte(s) com falha" : '✔ todas as suítes passaram') . "\n"; exit($bad ? 1 : 0);