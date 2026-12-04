<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

/**
 * Backup_service — regras de negócio de backup/restore do banco (admin).
 * Fonte única usada pelo painel (controllers/admin/Backup.php) e pela API
 * REST (controllers/api/v1/Backup.php).
 *
 * Regras:
 *  - Antes de qualquer restauração é gravado automaticamente um backup de
 *    segurança (…_pre-restore.sql) do estado atual.
 *  - A restauração para no primeiro erro e, nesse caso, o banco é devolvido
 *    ao estado anterior a partir do backup de segurança.
 *  - Só uma restauração/backup por vez (trava de arquivo).
 *  - Mantém só os últimos MAX_SAFETY_BACKUPS backups de segurança automáticos;
 *    os backups manuais nunca são apagados automaticamente.
 */
class Backup_service {

    const MAX_UPLOAD_BYTES   = 50 * 1024 * 1024;
    const MAX_SAFETY_BACKUPS = 10;
    const STALE_AFTER_DAYS   = 7;
    const SAFETY_SUFFIX      = '_pre-restore';

    private $CI;
    private $repo;
    private $lock = null;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->model('repositories/Backup_repository', 'backups');
        $this->repo = $this->CI->backups;
    }

    /** Resumo para o painel: banco atual, backups existentes e alerta de backup antigo. */
    public function status(): array {
        $db    = $this->repo->database_stats();
        $files = $this->repo->list_files();
        $manual = array_values(array_filter($files, function ($f) { return !$this->_is_safety($f['filename']); }));

        $last = $manual[0] ?? null;
        $ageDays = $last ? (int) floor((time() - $last['mtime']) / 86400) : null;

        return [
            'database'        => $db['database'],
            'db_tables'       => $db['tables'],
            'db_size_human'   => $this->_format_bytes($db['bytes']),
            'db_approx_rows'  => $db['approx_rows'],
            'backups_count'   => count($files),
            'manual_count'    => count($manual),
            'safety_count'    => count($files) - count($manual),
            'backups_size_human' => $this->_format_bytes(array_sum(array_column($files, 'size'))),
            'last_backup'     => $last ? [
                'filename'   => $last['filename'],
                'created_at' => date('Y-m-d H:i:s', $last['mtime']),
                'age_days'   => $ageDays,
            ] : null,
            'is_stale'        => $last === null || $ageDays >= self::STALE_AFTER_DAYS,
            'stale_after_days'=> self::STALE_AFTER_DAYS,
            'max_upload_human'=> $this->_format_bytes(self::MAX_UPLOAD_BYTES),
        ];
    }

    public function export(): array {
        $this->_prepare_long_task();
        require_once APPPATH . 'libraries/Ifr_crypto.php';
        $dump = $this->repo->generate_dump();
        // o arquivo baixado também sai cifrado: use tools/decrypt_backup.php (com a APP_ENCRYPTION_KEY) para abri-lo
        return ['content' => Ifr_crypto::backups_encrypted() ? Ifr_crypto::seal($dump) : $dump, 'filename' => $this->_new_filename()];
    }

    public function list_backups(): array {
        return array_map(function ($f) {
            return [
                'filename'   => $f['filename'],
                'size'       => $f['size'],
                'size_human' => $this->_format_bytes($f['size']),
                'created_at' => date('Y-m-d H:i:s', $f['mtime']),
                'type'       => $this->_is_safety($f['filename']) ? 'safety' : 'manual',
            ];
        }, $this->repo->list_files());
    }

    public function get_download_path($filename): array {
        $filename = $this->_validate_filename($filename);
        $path = $this->repo->resolve_path($filename);
        if (!$path) {
            throw new Api_exception('NOT_FOUND', 'Arquivo não encontrado', 404);
        }
        return ['path' => $path, 'filename' => $filename];
    }

    public function save(): array {
        $this->_prepare_long_task();
        $this->_acquire_lock();
        try {
            $sql = $this->repo->generate_dump();
            $filename = $this->_new_filename();
            if (!$this->repo->write_file($filename, $sql)) {
                throw new Api_exception('INTERNAL_ERROR', 'Erro ao gravar backup no servidor (verifique a permissão da pasta backups/)', 500);
            }
            $this->_log("backup salvo: {$filename}");
            return ['filename' => $filename, 'size_human' => $this->_format_bytes(strlen($sql))];
        } finally {
            $this->_release_lock();
        }
    }

    /** @return array{safety_backup:string, statements:int} */
    public function restore_from_file($filename): array {
        $filename = $this->_validate_filename($filename);
        $sql = $this->repo->read_file($filename);
        if ($sql === null) {
            throw new Api_exception('NOT_FOUND', 'Arquivo não encontrado', 404);
        }
        return $this->_restore($sql, $filename);
    }

    /** @return array{safety_backup:string, statements:int} */
    public function restore_from_upload(array $file): array {
        if (empty($file)) {
            throw new Api_exception('FILE_MISSING', 'Nenhum arquivo enviado', 400);
        }
        $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new Api_exception('FILE_TOO_LARGE', 'Arquivo maior que o permitido pelo PHP (upload_max_filesize / post_max_size no php.ini)', 400);
        }
        if ($err !== UPLOAD_ERR_OK) {
            throw new Api_exception('UPLOAD_ERROR', 'Erro no upload (código ' . $err . ')', 400);
        }
        if (($file['size'] ?? 0) > self::MAX_UPLOAD_BYTES) {
            throw new Api_exception('FILE_TOO_LARGE', 'Arquivo muito grande (máx ' . $this->_format_bytes(self::MAX_UPLOAD_BYTES) . ')', 400);
        }
        if (strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION)) !== 'sql') {
            throw new Api_exception('INVALID_FILE_TYPE', 'Apenas arquivos .sql são aceitos', 400);
        }
        $sql = file_get_contents($file['tmp_name']);
        if ($sql === false) {
            throw new Api_exception('UPLOAD_ERROR', 'Não foi possível ler o arquivo enviado', 400);
        }
        require_once APPPATH . 'libraries/Ifr_crypto.php';
        if (Ifr_crypto::is_sealed($sql)) { // backup cifrado enviado de volta: decifra (falha se foi adulterado ou a chave é outra)
            $sql = Ifr_crypto::open($sql);
            if ($sql === null) throw new Api_exception('INVALID_FILE', 'Backup cifrado inválido, adulterado ou de outra chave', 400);
        }
        return $this->_restore($sql, 'upload: ' . basename($file['name']));
    }

    public function delete($filename): void {
        $filename = $this->_validate_filename($filename);
        if (!$this->repo->file_exists($filename)) {
            throw new Api_exception('NOT_FOUND', 'Arquivo não encontrado', 404);
        }
        if (!$this->repo->delete_file($filename)) {
            throw new Api_exception('INTERNAL_ERROR', 'Erro ao excluir arquivo', 500);
        }
        $this->_log("backup excluído: {$filename}");
    }

    // ─── Restauração ─────────────────────────────────────────────────────────

    private function _restore(string $sql, string $source): array {
        if (strpos($sql, '-- iFrações Backup') !== 0 && strpos(ltrim($sql, "\xEF\xBB\xBF"), '-- iFrações Backup') !== 0) {
            throw new Api_exception('INVALID_BACKUP_FILE', 'O arquivo não é um backup gerado pelo iFrações', 400);
        }
        if (!$this->repo->validate_dump_statements($sql)) {
            throw new Api_exception('INVALID_BACKUP_FILE', 'O arquivo contém instruções SQL não permitidas num backup do iFrações (foi alterado manualmente?)', 400);
        }

        $this->_prepare_long_task();
        $this->_acquire_lock();
        try {
            // 1) Backup de segurança do estado atual
            $safetySql  = $this->repo->generate_dump();
            $safetyName = $this->_new_filename(self::SAFETY_SUFFIX);
            if (!$this->repo->write_file($safetyName, $safetySql)) {
                throw new Api_exception('INTERNAL_ERROR', 'Restauração cancelada: não foi possível gravar o backup de segurança do estado atual', 500);
            }

            // 2) Restaura; 3) em caso de erro, volta ao estado anterior
            $result = $this->repo->execute_restore($sql);
            if (!$result['success']) {
                $rollback = $this->repo->execute_restore($safetySql);
                $this->_log("restauração FALHOU ({$source}): {$result['error']} — rollback " . ($rollback['success'] ? 'ok' : 'FALHOU'), 'error');
                if ($rollback['success']) {
                    throw new Api_exception('RESTORE_ERROR',
                        "A restauração falhou e o banco foi devolvido ao estado anterior. Detalhe: {$result['error']}", 500);
                }
                throw new Api_exception('RESTORE_ERROR',
                    "A restauração falhou e o rollback automático também falhou. Restaure manualmente o backup de segurança {$safetyName}. Detalhe: {$result['error']}", 500);
            }

            $this->_prune_safety_backups();
            $this->_log("banco restaurado ({$source}); backup de segurança: {$safetyName}");
            return ['safety_backup' => $safetyName, 'statements' => $result['executed']];
        } finally {
            $this->_release_lock();
        }
    }

    private function _prune_safety_backups(): void {
        $safety = array_values(array_filter($this->repo->list_files(), function ($f) {
            return $this->_is_safety($f['filename']);
        }));
        foreach (array_slice($safety, self::MAX_SAFETY_BACKUPS) as $old) {
            $this->repo->delete_file($old['filename']);
        }
    }

    // ─── Utilitários ─────────────────────────────────────────────────────────

    private function _acquire_lock(): void {
        $this->lock = fopen($this->repo->backup_dir() . '.backup.lock', 'c');
        if (!$this->lock || !flock($this->lock, LOCK_EX | LOCK_NB)) {
            $this->lock = null;
            throw new Api_exception('CONFLICT', 'Já existe um backup ou restauração em andamento. Aguarde e tente de novo.', 409);
        }
    }

    private function _release_lock(): void {
        if ($this->lock) {
            flock($this->lock, LOCK_UN);
            fclose($this->lock);
            $this->lock = null;
        }
    }

    private function _prepare_long_task(): void {
        @set_time_limit(0);
        ignore_user_abort(true); // fechar a aba no meio não pode interromper uma restauração
    }

    private function _log(string $msg, string $level = 'info'): void {
        $who = $this->CI->session->userdata('username') ?: '?';
        log_message($level, "[backup] {$msg} (por {$who})");
    }

    private function _is_safety(string $filename): bool {
        return strpos($filename, self::SAFETY_SUFFIX . '.sql') !== false;
    }

    private function _new_filename(string $suffix = ''): string {
        return 'ifracoes_backup_' . date('Y-m-d_H-i-s') . $suffix . '.sql';
    }

    private function _validate_filename($filename): string {
        $filename = (string) $filename;
        if (!preg_match('/^ifracoes_backup_[\d_-]+(' . preg_quote(self::SAFETY_SUFFIX, '/') . ')?\.sql$/', $filename)) {
            throw new Api_exception('VALIDATION_ERROR', 'Nome de arquivo inválido', 400);
        }
        return $filename;
    }

    private function _format_bytes($bytes): string {
        if ($bytes < 1024)    return "$bytes B";
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        return round($bytes / 1048576, 1) . ' MB';
    }
}
