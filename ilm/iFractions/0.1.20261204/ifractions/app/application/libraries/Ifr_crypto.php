<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Ifr_crypto — criptografia de dados sensíveis em repouso (AES-256-GCM, autenticada).
 *
 * A chave vem de APP_ENCRYPTION_KEY (variável de ambiente; nunca do código). Usada para: segredos de MFA (TOTP) e backups.
 * Formato: "IFRENC1" + IV(12) + TAG(16) + texto cifrado. Qualquer alteração do conteúdo faz a abertura falhar (integridade).
 *
 *   Ifr_crypto::seal($texto)  → binário cifrado          Ifr_crypto::open($binário) → texto (ou null se adulterado/chave errada)
 *   Ifr_crypto::is_sealed($x) → começa com o cabeçalho?  Ifr_crypto::seal_b64 / open_b64 → versão em texto (para colunas do banco)
 */
class Ifr_crypto {

    const MAGIC = 'IFRENC1';

    private static function key(): string {
        $raw = function_exists('ifr_env') ? (string) ifr_env('APP_ENCRYPTION_KEY', '') : '';
        if ($raw === '') throw new RuntimeException('APP_ENCRYPTION_KEY ausente: não é possível cifrar/decifrar.');
        return hash('sha256', $raw, true);     // 32 bytes
    }

    public static function is_sealed(string $data): bool { return strncmp($data, self::MAGIC, strlen(self::MAGIC)) === 0; }

    public static function seal(string $plain): string {
        $iv = random_bytes(12); $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC, 16);
        if ($ct === false) throw new RuntimeException('falha ao cifrar');
        return self::MAGIC . $iv . $tag . $ct;
    }

    public static function open(string $sealed): ?string {
        if (!self::is_sealed($sealed) || strlen($sealed) < strlen(self::MAGIC) + 28) return null;
        $o = strlen(self::MAGIC);
        $iv = substr($sealed, $o, 12); $tag = substr($sealed, $o + 12, 16); $ct = substr($sealed, $o + 28);
        $plain = openssl_decrypt($ct, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);
        return $plain === false ? null : $plain;
    }

    public static function seal_b64(string $plain): string { return base64_encode(self::seal($plain)); }

    public static function open_b64(string $b64): ?string { $raw = base64_decode($b64, true); return $raw === false ? null : self::open($raw); }

    /** Backups cifrados? (BACKUP_ENCRYPT=0 desliga; o padrão é ligado). */
    public static function backups_encrypted(): bool { return !function_exists('ifr_env_bool') || ifr_env_bool('BACKUP_ENCRYPT', true); }
}
