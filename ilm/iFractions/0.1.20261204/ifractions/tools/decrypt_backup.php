<?php
/**
 * Decifra um backup .sql cifrado (AES-256-GCM) com a APP_ENCRYPTION_KEY do .env.
 *   php tools/decrypt_backup.php backups/ifracoes_backup_2026-11-21_10-00-00.sql [saida.sql]
 * Sem a chave correta (ou se o arquivo foi alterado) a decifragem falha: é isso que protege os dados de alunos em repouso.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('BASEPATH', __DIR__);
require_once dirname(__DIR__) . '/php/env_loader.php';
require_once dirname(__DIR__) . '/app/application/libraries/Ifr_crypto.php';
$in = $argv[1] ?? null; $out = $argv[2] ?? null;
if (!$in || !is_file($in)) { fwrite(STDERR, "uso: php tools/decrypt_backup.php <backup.sql> [saida.sql]\n"); exit(2); }
$raw = file_get_contents($in);
if (!Ifr_crypto::is_sealed($raw)) { fwrite(STDERR, "o arquivo não está cifrado (já é SQL puro).\n"); exit(3); }
$plain = Ifr_crypto::open($raw);
if ($plain === null) { fwrite(STDERR, "FALHA: arquivo adulterado ou chave diferente da usada para cifrar.\n"); exit(1); }
$out = $out ?: preg_replace('/\.sql$/', '', $in) . '.decifrado.sql';
file_put_contents($out, $plain); echo "ok: $out\n";
