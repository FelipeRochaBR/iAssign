<?php
/**
 * Carregador de variáveis de ambiente (.env) — LInE - Free Education, Private Data
 *
 * Lê o arquivo .env da raiz do projeto (ou o caminho em IFR_ENV_FILE). As variáveis do ambiente REAL do servidor (Apache SetEnv,
 * PHP-FPM, Docker, systemd) têm prioridade sobre o arquivo. Em produção, mantenha o .env FORA da pasta pública
 * (IFR_ENV_FILE=/etc/ifracoes/.env). Nunca é versionado (.gitignore) e é bloqueado para acesso web (.htaccess).
 *
 * IMPORTANTE: não usa putenv(). No Apache para Windows (várias threads no mesmo processo) putenv()/getenv() não é seguro entre
 * requisições simultâneas e uma delas podia enxergar a senha do banco vazia (erro 500). Os valores ficam num array estático
 * do próprio PHP (por thread) e são lidos só com ifr_env().
 *
 * Funções: ifr_env_load(?string $file), ifr_env(string $name, $default = null), ifr_env_bool(...), ifr_env_list(...), ifr_env_required(...)
 */
if (!function_exists('ifr_env_load')) {
    /** @return array<string,string> variáveis do arquivo .env (carregadas uma vez por thread) */
    function ifr_env_vars(?string $file = null): array {
        static $vars = null;
        if ($vars !== null) return $vars;
        $vars = [];
        $real = getenv('IFR_ENV_FILE');
        $file = $file ?: (($real !== false && $real !== '') ? $real : dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');
        if (!is_file($file) || !is_readable($file)) return $vars;
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
            [$k, $v] = array_map('trim', explode('=', $line, 2));
            if (!preg_match('/^[A-Z][A-Z0-9_]*$/', $k)) continue;
            if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) $v = substr($v, 1, -1);
            $vars[$k] = $v;
        }
        return $vars;
    }

    function ifr_env_load(?string $file = null): bool { return (bool) ifr_env_vars($file) || is_file($file ?: dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env'); }

    function ifr_env(string $name, $default = null) {
        $real = getenv($name);                       // variável real do servidor (somente leitura: sem putenv, sem corrida)
        if ($real !== false && $real !== '') return $real;
        $vars = ifr_env_vars();
        return (isset($vars[$name]) && $vars[$name] !== '') ? $vars[$name] : $default;
    }

    function ifr_env_bool(string $name, bool $default = false): bool {
        $v = ifr_env($name);
        return $v === null ? $default : in_array(strtolower((string) $v), ['1', 'true', 'yes', 'on', 's', 'sim'], true);
    }

    /** @return string[] lista separada por vírgula, sem itens vazios */
    function ifr_env_list(string $name): array {
        $v = (string) ifr_env($name, '');
        return array_values(array_filter(array_map('trim', explode(',', $v)), 'strlen'));
    }

    /** Obrigatória: sem ela o sistema não deve subir com um valor padrão inseguro. */
    function ifr_env_required(string $name): string {
        $v = ifr_env($name);
        if ($v === null) {
            error_log("[ifracoes] variável de ambiente obrigatória ausente: $name");
            if (PHP_SAPI !== 'cli') { http_response_code(500); echo 'Configuração de segurança ausente. Contate o administrador.'; }
            exit(1);
        }
        return (string) $v;
    }
}
ifr_env_vars();