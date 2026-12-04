<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'libraries/Api_exception.php';

/**
 * admin/Backup — backup e restauração do banco pelo painel do administrador
 * (sessão-cookie). Toda a regra fica em libraries/services/Backup_service.php,
 * compartilhada com a API REST (api/v1/Backup).
 *
 *   GET    status                 resumo (banco, backups, alerta de backup antigo)
 *   GET    list                   backups salvos no servidor
 *   GET    export                 baixa um dump novo (.sql)
 *   GET    download?file=…        baixa um backup salvo
 *   POST   save                   grava um dump novo no servidor
 *   POST   restore_file {filename}restaura um backup salvo
 *   POST   restore_upload (multipart backup_file) restaura de um arquivo enviado
 *   DELETE delete?file=…          exclui um backup salvo
 */
class Backup extends Auth_Controller {

    private $service;

    public function __construct() {
        parent::__construct();
        $this->require_authentication_api(IFR_ADMIN_ROLES);
        $this->load->library('services/Backup_service', null, 'backup_service');
        $this->service = $this->backup_service;
    }

    public function status() {
        $this->_run(function () {
            $this->send_json(true, 'Status do backup', $this->service->status());
        });
    }

    public function list() {
        $this->_run(function () {
            $backups = $this->service->list_backups();
            $this->send_json(true, count($backups) . ' backup(s) encontrado(s)', $backups);
        });
    }

    public function export() {
        $this->_run(function () {
            $r = $this->service->export();
            $this->_send_file_headers($r['filename'], strlen($r['content']));
            echo $r['content'];
            exit;
        });
    }

    public function download() {
        $this->_run(function () {
            $r = $this->service->get_download_path($this->input->get('file') ?? '');
            $this->_send_file_headers($r['filename'], filesize($r['path']));
            readfile($r['path']);
            exit;
        });
    }

    public function save() {
        $this->_require_method('POST');
        $this->_run(function () {
            $this->send_json(true, 'Backup salvo no servidor', $this->service->save());
        });
    }

    public function restore_file() {
        $this->_require_method('POST');
        $this->_run(function () {
            $data = json_decode($this->input->raw_input_stream, true) ?? [];
            $filename = (string) ($data['filename'] ?? '');
            $r = $this->service->restore_from_file($filename);
            $this->send_json(true, "Banco restaurado a partir de {$filename}", $r);
        });
    }

    public function restore_upload() {
        $this->_require_method('POST');
        $this->_run(function () {
            $r = $this->service->restore_from_upload($_FILES['backup_file'] ?? []);
            $this->send_json(true, 'Banco restaurado com sucesso a partir do arquivo enviado', $r);
        });
    }

    public function delete() {
        $this->_require_method('DELETE');
        $this->_run(function () {
            $this->service->delete($this->input->get('file') ?? '');
            $this->send_json(true, 'Backup excluído com sucesso');
        });
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function _run(callable $fn) {
        try {
            $fn();
        } catch (Api_exception $e) {
            $this->send_json(false, $e->getMessage(), null, $e->httpStatus ?: 400);
        } catch (\Throwable $e) {
            log_message('error', '[backup] ' . $e->getMessage());
            $this->send_json(false, 'Erro interno no backup: ' . $e->getMessage(), null, 500);
        }
    }

    private function _require_method($method) {
        if ($this->input->method(true) !== $method) {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
    }

    private function _send_file_headers($filename, $length) {
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . $length);
        header('Cache-Control: no-cache, no-store');
        header('X-Content-Type-Options: nosniff');
    }
}
