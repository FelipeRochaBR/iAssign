<?php
/**
 * IfrTutor_Totp — senha de uso único baseada em tempo (RFC 6238) para o MFA de administradores, direção e professores.
 * Compatível com Google Authenticator, Microsoft Authenticator, Authy e 1Password (SHA-1, 6 dígitos, 30 s).
 * Classe PURA (sem CodeIgniter), testada com os vetores oficiais da RFC em tests/security/run.php.
 */
class IfrTutor_Totp {

    const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generate_secret(int $bytes = 20): string { return self::base32_encode(random_bytes($bytes)); }

    public static function base32_encode(string $bin): string {
        $bits = ''; foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        $out = ''; foreach (str_split($bits, 5) as $chunk) $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        return $out;
    }

    public static function base32_decode(string $b32): string {
        $b32 = strtoupper(preg_replace('/[^A-Z2-7]/', '', $b32));
        $bits = ''; foreach (str_split($b32) as $c) $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        $out = ''; foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
        return $out;
    }

    public static function code(string $secretB32, int $timeStep, int $digits = 6): string {
        $key = self::base32_decode($secretB32);
        $hash = hash_hmac('sha1', pack('N*', 0) . pack('N*', $timeStep), $key, true);
        $o = ord($hash[19]) & 0x0f;
        $bin = ((ord($hash[$o]) & 0x7f) << 24) | ((ord($hash[$o + 1]) & 0xff) << 16) | ((ord($hash[$o + 2]) & 0xff) << 8) | (ord($hash[$o + 3]) & 0xff);
        return str_pad((string) ($bin % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function step(?int $now = null, int $period = 30): int { return intdiv($now ?? time(), $period); }

    /**
     * Confere o código (janela ±$window passos = tolera relógio levemente fora) e protege contra REUSO do mesmo código.
     * @param int $lastUsedStep último passo já aceito para este usuário (0 = nenhum)
     * @return int|null passo aceito (para gravar como último usado) ou null se inválido/reutilizado
     */
    public static function verify(string $secretB32, string $code, int $lastUsedStep = 0, ?int $now = null, int $window = 1): ?int {
        $code = preg_replace('/\s+/', '', $code);
        if (!preg_match('/^\d{6}$/', $code)) return null;
        $cur = self::step($now);
        for ($i = -$window; $i <= $window; $i++) {
            $s = $cur + $i;
            if ($s <= $lastUsedStep) continue;                         // código já usado (ou antigo demais)
            if (hash_equals(self::code($secretB32, $s), $code)) return $s;
        }
        return null;
    }

    public static function uri(string $secretB32, string $account, string $issuer = 'iFracoes'): string {
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $account) . '?secret=' . $secretB32 . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
    }

    /** Códigos de recuperação de uso único (mostrados UMA vez; só o hash fica salvo). @return string[] */
    public static function recovery_codes(int $n = 8): array {
        $out = []; for ($i = 0; $i < $n; $i++) $out[] = strtolower(bin2hex(random_bytes(2)) . '-' . bin2hex(random_bytes(2)) . '-' . bin2hex(random_bytes(2)));
        return $out;
    }

    public static function hash_recovery(string $code): string { return hash('sha256', strtolower(trim($code))); }
}
