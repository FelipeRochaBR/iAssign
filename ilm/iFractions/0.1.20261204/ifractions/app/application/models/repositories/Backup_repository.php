<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Backup_repository — acesso a dados/E-S de arquivo puro para backup/restore
 * do banco. Sem regra de negócio (validação de nome, tamanho, backup de
 * segurança, rollback etc. ficam no Backup_service). Usado tanto pelo painel
 * (admin/Backup) quanto pela API REST (api/v1/Backup).
 */
class Backup_repository extends CI_Model {

    private $conn;
    private $backup_dir;

    public function __construct() {
        parent::__construct();
        $this->conn = $this->db->conn_id;
        $this->backup_dir = FCPATH . '../backups/';
        $this->ensure_dir();
    }

    public function ensure_dir() {
        if (!is_dir($this->backup_dir)) {
            mkdir($this->backup_dir, 0750, true);
        }
        if (!file_exists($this->backup_dir . '.htaccess')) {
            file_put_contents($this->backup_dir . '.htaccess', "Require all denied\nDeny from all\nOptions -Indexes\n");
        }
    }

    public function backup_dir(): string {
        return $this->backup_dir;
    }

    /**
     * Dump SQL completo. Tabelas primeiro e VIEWs no fim (uma view só pode ser
     * criada depois das tabelas que consulta). A cláusula DEFINER das views é
     * removida para o backup poder ser restaurado noutro servidor/usuário MySQL.
     */
    public function generate_dump(): string {
        $conn = $this->conn;
        $sql  = "-- iFrações Backup\n";
        $sql .= "-- Gerado em: " . date('Y-m-d H:i:s') . "\n";
        $sql .= "-- Banco: " . $this->db->database . "\n";
        $sql .= "-- Versão: 2.0\n\n";
        $sql .= "SET FOREIGN_KEY_CHECKS=0;\n";
        $sql .= "SET NAMES utf8mb4;\n\n";

        $tables = [];
        $views  = [];
        $res = $conn->query("SHOW FULL TABLES");
        while ($row = $res->fetch_array()) {
            if (strtoupper($row[1]) === 'VIEW') {
                $views[] = $row[0];
            } else {
                $tables[] = $row[0];
            }
        }

        foreach ($tables as $table) {
            $create = $conn->query("SHOW CREATE TABLE `{$table}`")->fetch_assoc();
            $sql .= "-- --------------------------------------------------------\n";
            $sql .= "-- Tabela: `{$table}`\n";
            $sql .= "-- --------------------------------------------------------\n\n";
            $sql .= "DROP TABLE IF EXISTS `{$table}`;\n";
            $sql .= $create['Create Table'] . ";\n\n";

            // MYSQLI_USE_RESULT: lê linha a linha, sem carregar a tabela inteira na memória.
            $data = $conn->query("SELECT * FROM `{$table}`", MYSQLI_USE_RESULT);
            if ($data) {
                $count = 0;
                while ($r = $data->fetch_row()) {
                    $vals = array_map(function ($v) use ($conn) {
                        return $v === null ? 'NULL' : "'" . $conn->real_escape_string($v) . "'";
                    }, $r);
                    $sql .= "INSERT INTO `{$table}` VALUES (" . implode(', ', $vals) . ");\n";
                    $count++;
                }
                $data->free();
                if ($count) $sql .= "\n";
            }
        }

        foreach ($views as $view) {
            $create = $conn->query("SHOW CREATE VIEW `{$view}`")->fetch_assoc();
            $ddl = preg_replace('/\s+DEFINER\s*=\s*`[^`]*`@`[^`]*`/i', '', $create['Create View']);
            $sql .= "-- --------------------------------------------------------\n";
            $sql .= "-- View: `{$view}`\n";
            $sql .= "-- --------------------------------------------------------\n\n";
            $sql .= "DROP VIEW IF EXISTS `{$view}`;\n";
            $sql .= $ddl . ";\n\n";
        }

        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
        return $sql;
    }

    /**
     * Validação estrutural rígida do dump antes de executar. Só aceita
     * exatamente o formato que generate_dump() produz:
     *   SET FOREIGN_KEY_CHECKS=0|1 · SET NAMES x
     *   DROP TABLE|VIEW IF EXISTS `t`
     *   CREATE TABLE `t` (...)          (sem SELECT / DATA|INDEX DIRECTORY)
     *   CREATE ... VIEW `v` AS SELECT … (sem funções de arquivo)
     *   INSERT INTO `t` VALUES ('…', NULL, …)   (só literais, nada de expressões)
     * A análise é feita com os literais de texto removidos, então nada escondido
     * dentro dos dados conta — e nada fora deles escapa (GRANT, LOAD_FILE,
     * INTO OUTFILE, INSERT … SELECT, subconsultas etc. são recusados).
     */
    public function validate_dump_statements(string $sql): bool {
        $statements = $this->_split_sql($this->_strip_comments($sql));
        if (!$statements) return false;

        $forbidden = '/\b(LOAD_FILE|OUTFILE|DUMPFILE|LOAD\s+DATA|SLEEP|BENCHMARK|GRANT|REVOKE|USER|PROCEDURE|FUNCTION|TRIGGER|EVENT|PREPARE|EXECUTE)\b/i';

        foreach ($statements as $stmt) {
            $s = trim(preg_replace('/\s+/', ' ', $this->_mask_literals($stmt)));
            if ($s === '') continue;

            if (preg_match('/^SET FOREIGN_KEY_CHECKS ?= ?[01]$/i', $s)) continue;
            if (preg_match('/^SET NAMES \w+( COLLATE \w+)?$/i', $s)) continue;
            if (preg_match('/^DROP (TABLE|VIEW) IF EXISTS `x`$/i', $s)) continue;

            if (preg_match('/^INSERT INTO `x` VALUES ?\( ?(\'\'|NULL)( ?, ?(\'\'|NULL))* ?\)$/i', $s)) continue;

            if (preg_match('/^CREATE TABLE `x` ?\(/i', $s)) {
                if (preg_match('/\b(SELECT|DATA DIRECTORY|INDEX DIRECTORY)\b/i', $s) || preg_match($forbidden, $s)) return false;
                continue;
            }

            if (preg_match('/^CREATE (OR REPLACE )?(ALGORITHM ?= ?\w+ )?(DEFINER ?= ?\S+ )?(SQL SECURITY \w+ )?VIEW `x`( ?\([^)]*\))? AS SELECT\b/i', $s)) {
                if (preg_match($forbidden, $s) || preg_match('/\bINTO\b/i', $s)) return false;
                continue;
            }

            return false; // qualquer outro tipo de instrução
        }
        return true;
    }

    /**
     * Executa o dump. Para no PRIMEIRO erro (continuar deixaria o banco num
     * estado misto, meio antigo, meio novo) — o service decide o rollback.
     *
     * @return array{success:bool, error:?string, executed:int}
     */
    public function execute_restore(string $sql): array {
        $conn = $this->conn;
        $statements = $this->_split_sql($this->_strip_comments($sql));
        $executed = 0;

        foreach ($statements as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') continue;
            if (!$conn->query($stmt)) {
                $error = $conn->error . ' | ' . mb_substr($stmt, 0, 160);
                $conn->query('SET FOREIGN_KEY_CHECKS=1');
                return ['success' => false, 'error' => $error, 'executed' => $executed];
            }
            $executed++;
        }
        $conn->query('SET FOREIGN_KEY_CHECKS=1');
        return ['success' => true, 'error' => null, 'executed' => $executed];
    }

    /** Tamanho e nº de tabelas/registros do banco atual (para o painel). */
    public function database_stats(): array {
        $row = $this->db->query(
            "SELECT COUNT(*) AS tables,
                    COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) AS bytes,
                    COALESCE(SUM(TABLE_ROWS), 0) AS approx_rows
               FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
        )->row_array();
        return [
            'database'    => $this->db->database,
            'tables'      => (int) $row['tables'],
            'bytes'       => (int) $row['bytes'],
            'approx_rows' => (int) $row['approx_rows'],
        ];
    }

    public function list_files(): array {
        $files = glob($this->backup_dir . 'ifracoes_backup_*.sql') ?: [];
        $list = array_map(function ($f) {
            return [
                'filename' => basename($f),
                'size'     => filesize($f),
                'mtime'    => filemtime($f),
            ];
        }, $files);
        usort($list, function ($a, $b) { return $b['mtime'] <=> $a['mtime']; });
        return $list;
    }

    public function resolve_path(string $filename): ?string {
        $path = $this->backup_dir . basename($filename);
        return file_exists($path) ? $path : null;
    }

    public function file_exists(string $filename): bool {
        return file_exists($this->backup_dir . basename($filename));
    }

    public function read_file(string $filename): ?string {
        $path = $this->backup_dir . basename($filename);
        if (!file_exists($path)) {
            return null;
        }
        $contents = file_get_contents($path);
        if ($contents === false) return null;
        // backups cifrados (AES-256-GCM): decifra para restaurar; adulterado ou chave errada → null
        if (class_exists('Ifr_crypto') || @require_once APPPATH . 'libraries/Ifr_crypto.php') {
            if (Ifr_crypto::is_sealed($contents)) return Ifr_crypto::open($contents);
        }
        return $contents;
    }

    public function write_file(string $filename, string $contents): bool {
        // backup cifrado em repouso (BACKUP_ENCRYPT=0 desliga): o arquivo no disco não revela nenhum dado de aluno
        require_once APPPATH . 'libraries/Ifr_crypto.php';
        if (Ifr_crypto::backups_encrypted() && !Ifr_crypto::is_sealed($contents)) $contents = Ifr_crypto::seal($contents);
        return file_put_contents($this->backup_dir . basename($filename), $contents, LOCK_EX) !== false;
    }

    public function delete_file(string $filename): bool {
        $path = $this->backup_dir . basename($filename);
        if (!file_exists($path)) {
            return false;
        }
        return unlink($path);
    }

    /** Remove linhas de comentário "-- …" (os dados nunca têm quebra de linha real: real_escape_string gera \n). */
    private function _strip_comments(string $sql): string {
        return preg_replace('/^--[^\n]*\n?/m', '', $sql);
    }

    /** Troca literais de texto por '' e identificadores por `x`, para validar só a estrutura. */
    private function _mask_literals(string $stmt): string {
        // Scanner manual (não regex): campos de texto grandes estourariam o pcre.backtrack_limit.
        $out = '';
        $len = strlen($stmt);
        for ($i = 0; $i < $len; $i++) {
            $c = $stmt[$i];
            if ($c !== "'" && $c !== '"' && $c !== '`') {
                $out .= $c;
                continue;
            }
            $q = $c;
            for ($i++; $i < $len; $i++) {
                if ($stmt[$i] === '\\' && $q !== '`') { $i++; continue; }
                if ($stmt[$i] === $q) {
                    if ($i + 1 < $len && $stmt[$i + 1] === $q) { $i++; continue; } // '' ou `` escapado
                    break;
                }
            }
            $out .= $q === '`' ? '`x`' : "''";
        }
        return $out;
    }

    private function _split_sql($sql) {
        $stmts   = [];
        $current = '';
        $inStr   = false;
        $strChar = '';
        $len     = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];

            if ($inStr && $c === '\\' && $strChar !== '`' && $i + 1 < $len) {
                $current .= $c . $sql[++$i];
                continue;
            }
            if (!$inStr && ($c === "'" || $c === '"' || $c === '`')) {
                $inStr = true; $strChar = $c; $current .= $c;
                continue;
            }
            if ($inStr && $c === $strChar) {
                $inStr = false; $current .= $c;
                continue;
            }
            if (!$inStr && $c === ';') {
                if (($t = trim($current)) !== '') $stmts[] = $t;
                $current = '';
                continue;
            }
            $current .= $c;
        }

        if (($t = trim($current)) !== '') $stmts[] = $t;
        return $stmts;
    }
}
