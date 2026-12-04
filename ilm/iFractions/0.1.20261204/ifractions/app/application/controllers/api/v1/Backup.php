<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/API_Controller.php';

/**
 * api/v1/Backup — backup e restauração do banco (admin only).
 * Porta app/application/controllers/admin/Backup.php para a API REST v1.
 */
class Backup extends API_Controller {

    public function __construct() {
        parent::__construct();
        $this->load->library('services/Backup_service', null, 'service');
    }

    public function export() {
        $this->run_safely(function () {
            $this->authenticate(['admin', 'super_admin']);
            $result = $this->service->export();
            $this->stream_response(function () use ($result) {
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="' . $result['filename'] . '"');
                header('Content-Length: ' . strlen($result['content']));
                header('Cache-Control: no-cache, no-store');
                echo $result['content'];
            });
        });
    }

    public function status() {
        $this->run_safely(function () {
            $this->authenticate(['admin', 'super_admin']);
            $this->success_response($this->service->status(), 200, 'Status do backup');
        });
    }

    public function list() {
        $this->run_safely(function () {
            $this->authenticate(['admin', 'super_admin']);
            $backups = $this->service->list_backups();
            $this->success_response($backups, 200, count($backups) . ' backup(s) encontrado(s)');
        });
    }

    public function download() {
        $this->run_safely(function () {
            $this->authenticate(['admin', 'super_admin']);
            $filename = $this->input->get('file') ?? '';
            $result = $this->service->get_download_path($filename);
            $this->stream_response(function () use ($result) {
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="' . $result['filename'] . '"');
                header('Content-Length: ' . filesize($result['path']));
                header('Cache-Control: no-cache, no-store');
                readfile($result['path']);
            });
        });
    }

    public function save() {
        $this->run_safely(function () {
            $this->authenticate(['admin', 'super_admin']);
            if ($this->input->method(true) !== 'POST') {
                $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
            }
            $result = $this->service->save();
            $this->success_response($result, 200, 'Backup salvo no servidor');
        });
    }

    public function restore_file() {
        $this->run_safely(function () {
            $this->authenticate(['admin', 'super_admin']);
            if ($this->input->method(true) !== 'POST') {
                $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
            }
            $data = json_decode($this->input->raw_input_stream, true) ?? [];
            $filename = $data['filename'] ?? '';
            $result = $this->service->restore_from_file($filename);
            $this->success_response($result, 200, "Banco restaurado a partir de {$filename}");
        });
    }

    public function restore_upload() {
        $this->run_safely(function () {
            $this->authenticate(['admin', 'super_admin']);
            if ($this->input->method(true) !== 'POST') {
                $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
            }
            $result = $this->service->restore_from_upload($_FILES['backup_file'] ?? []);
            $this->success_response($result, 200, 'Banco restaurado com sucesso a partir do upload');
        });
    }

    public function delete() {
        $this->run_safely(function () {
            $this->authenticate(['admin', 'super_admin']);
            if ($this->input->method(true) !== 'DELETE') {
                $this->fail('METHOD_NOT_ALLOWED', 'Método não permitido', 405);
            }
            $filename = $this->input->get('file') ?? '';
            $this->service->delete($filename);
            $this->success_response(null, 200, 'Backup excluído com sucesso');
        });
    }
}
