<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * professor/Materiais — cadastro de materiais didáticos (tabela `didactic_materials`).
 *
 *   GET  professor/materiais              página do formulário
 *   GET  professor/materiais/list         lista de materiais + temas existentes
 *   POST professor/materiais/save         multipart (id opcional = edição; ficheiro PDF)
 *   POST professor/materiais/delete       {id}
 *   POST professor/materiais/reindex      {id}  — reextrai o texto do PDF para o RAG
 *
 * Ao gravar um PDF novo, o material é indexado na hora (MaterialIndexer_service):
 * o texto vira excertos em ia_knowledge_chunks, consultados pelo Tutor IA.
 */
class Materiais extends Auth_Controller {

    const UPLOAD_DIR = 'uploads/materiais_didaticos/'; // pasta física mantida (os PDFs já enviados continuam lá)
    const MAX_UPLOAD_BYTES = 50 * 1024 * 1024;

    private $repo;

    public function __construct() {
        parent::__construct();
        $this->load->model('repositories/DidacticMaterial_repository', 'didacticMaterialRepo');
        $this->repo = $this->didacticMaterialRepo;
    }

    public function index() {
        $professor = $this->require_authentication('professor');
        $this->load->view('professor/materiais', [
            'professor'    => $professor,
            'languages'    => DidacticMaterial_repository::LANGUAGES,
            'types'        => DidacticMaterial_repository::TYPES,
            'difficulties' => DidacticMaterial_repository::DIFFICULTIES,
            'max_upload'   => self::max_upload_bytes(),
        ]);
    }

    /**
     * Limite REAL de upload: o menor entre o da aplicação (50 MB) e os do PHP
     * (upload_max_filesize e post_max_size, com folga para os campos do formulário).
     * No XAMPP padrão o PHP corta em 40 MB.
     */
    public static function max_upload_bytes(): int {
        $toBytes = function ($v) {
            $v = trim((string) $v);
            if ($v === '' || $v === '-1' || $v === '0') return PHP_INT_MAX;
            $n = (float) $v;
            switch (strtolower(substr($v, -1))) {
                case 'g': $n *= 1024;
                case 'm': $n *= 1024;
                case 'k': $n *= 1024;
            }
            return (int) $n;
        };
        return (int) min(self::MAX_UPLOAD_BYTES, $toBytes(ini_get('upload_max_filesize')), $toBytes(ini_get('post_max_size')) - 64 * 1024);
    }

    public function list() {
        $this->require_authentication_api('professor');
        $filtros = [
            'language'        => (string) $this->input->get('language'),
            'topic'           => (string) $this->input->get('topic'),
            'indexing_status' => (string) $this->input->get('indexing_status'),
        ];
        $materiais = array_map(function ($m) {
            $m['id'] = (int) $m['id'];
            $m['chunk_count'] = (int) ($m['chunk_count'] ?? 0);
            $m['file_url'] = static_url($m['file_path']);
            return $m;
        }, $this->repo->list_all($filtros));

        $this->send_json(true, 'Materiais carregados', [
            'materiais' => $materiais,
            'topics'    => $this->repo->distinct_topics(),
        ]);
    }

    public function save() {
        $this->require_authentication_api('professor');
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        // Envio maior que post_max_size: o PHP descarta tudo ($_POST e $_FILES vazios).
        $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if (empty($_POST) && empty($_FILES) && $len > 0) {
            $this->send_json(false, sprintf('O ficheiro é grande demais para o servidor: o envio tem %.1f MB e o limite é %.0f MB. Reduza ou divida o PDF.',
                $len / 1048576, self::max_upload_bytes() / 1048576), null, 413);
        }
        @set_time_limit(0); // extração de texto / OCR de PDFs grandes pode passar dos 120 s do php.ini
        $this->release_session_lock();

        $id = (int) $this->input->post('id');
        $existing = null;
        if ($id) {
            $existing = $this->repo->find($id);
            if (!$existing) {
                $this->send_json(false, 'Material não encontrado', null, 404);
            }
        }

        $opt = function (string $key) {
            $v = trim((string) $this->input->post($key));
            return $v === '' ? null : $v;
        };

        $data = [
            'title'                 => trim((string) $this->input->post('title')),
            'author'                => $opt('author'),
            'language'              => (string) $this->input->post('language'),
            'material_type'         => (string) $this->input->post('material_type'),
            'topic'                 => $opt('topic'),
            'subtopic'              => $opt('subtopic'),
            'school_level'          => $opt('school_level'),
            'difficulty_level'      => $opt('difficulty_level'),
            'learning_objective'    => $opt('learning_objective'),
            'keywords'              => $opt('keywords'),
        ];

        $errors = [];
        if ($data['title'] === '' || mb_strlen($data['title']) > 200) $errors[] = 'Título é obrigatório (máx. 200 caracteres)';
        if ($data['author'] !== null && mb_strlen($data['author']) > 150)  $errors[] = 'Autor: máx. 150 caracteres';
        if (!in_array($data['language'], DidacticMaterial_repository::LANGUAGES, true))       $errors[] = 'Língua inválida';
        if (!in_array($data['material_type'], DidacticMaterial_repository::TYPES, true)) $errors[] = 'Tipo de material inválido';
        if ($data['topic'] !== null && mb_strlen($data['topic']) > 100)       $errors[] = 'Tema: máx. 100 caracteres';
        if ($data['subtopic'] !== null && mb_strlen($data['subtopic']) > 100) $errors[] = 'Subtema: máx. 100 caracteres';
        if ($data['school_level'] !== null && mb_strlen($data['school_level']) > 50) $errors[] = 'Nível escolar: máx. 50 caracteres';
        if ($data['difficulty_level'] !== null
            && !in_array($data['difficulty_level'], DidacticMaterial_repository::DIFFICULTIES, true)) {
            $errors[] = 'Nível de dificuldade inválido';
        }
        $temFicheiro = !empty($_FILES['file']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE;
        if (!$existing && !$temFicheiro) $errors[] = 'O ficheiro PDF é obrigatório';
        if ($errors) {
            $this->send_json(false, implode('. ', $errors), ['errors' => $errors], 422);
        }

        if ($temFicheiro) {
            $data['file_path'] = $this->_handle_upload();
            // Novo ficheiro → precisa de ser (re)indexado
            $data['indexing_status'] = 'pending';
        } elseif ($existing && $existing['material_type'] !== $data['material_type']) {
            // Mudou PDF ↔ PDF_IMAGEM: a extração de texto (OCR ou não) muda
            $data['indexing_status'] = 'pending';
        }

        try {
            if ($existing) {
                $this->repo->update($id, $data);
                if (isset($data['file_path'])) {
                    $this->_delete_file($existing['file_path']);
                }
                $materialId = $id;
            } else {
                $materialId = $this->repo->create($data);
            }
        } catch (Throwable $e) {
            if (isset($data['file_path'])) $this->_delete_file($data['file_path']);
            log_message('error', 'didactic_materials save: ' . $e->getMessage());
            $this->send_json(false, 'Não foi possível gravar o material', null, 500);
        }

        // Novo PDF (ou mudança PDF ↔ PDF_IMAGEM): indexa já para o Tutor IA.
        // Mudanças só de metadados (tema, palavras-chave…) não precisam: a busca
        // lê os metadados do material em tempo real.
        $indexacao = null;
        if (!$existing || ($data['indexing_status'] ?? null) === 'pending') {
            $indexacao = $this->_indexer()->index_material($materialId);
        }
        $this->send_json(true, $this->_save_message((bool) $existing, $indexacao), [
            'id' => $materialId, 'indexacao' => $indexacao,
        ]);
    }

    /** POST {id} — (re)indexa o PDF de um material para o RAG do Tutor IA. */
    public function reindex() {
        $this->require_authentication_api('professor');
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $material = $this->repo->find((int) ($body['id'] ?? 0));
        if (!$material) {
            $this->send_json(false, 'Material não encontrado', null, 404);
        }
        @set_time_limit(0); // OCR de PDF digitalizado pode demorar
        $this->release_session_lock();
        $r = $this->_indexer()->index_material((int) $material['id']);
        $ok = $r['status'] === 'indexed';
        $this->send_json($ok, $ok
            ? "Material indexado: {$r['chunk_count']} excerto(s) de {$r['pages']} página(s)."
            : 'Falha na indexação: ' . $r['error'], $r, $ok ? 200 : 422);
    }

    private function _indexer() {
        $this->load->library('services/MaterialIndexer_service', null, 'materialIndexer');
        return $this->materialIndexer;
    }

    private function _save_message(bool $isUpdate, ?array $idx): string {
        $base = $isUpdate ? 'Material atualizado' : 'Material cadastrado';
        if ($idx === null) return $base . '.';
        if ($idx['status'] === 'indexed') {
            return "{$base} e indexado para o Tutor IA ({$idx['chunk_count']} excerto(s) de {$idx['pages']} página(s)).";
        }
        return "{$base}, mas a indexação falhou: {$idx['error']}";
    }

    public function delete() {
        $this->require_authentication_api('professor');
        if ($this->input->method(true) !== 'POST') {
            $this->send_json(false, 'Método não permitido', null, 405);
        }
        $body = json_decode($this->input->raw_input_stream, true) ?? [];
        $material = $this->repo->find((int) ($body['id'] ?? 0));
        if (!$material) {
            $this->send_json(false, 'Material não encontrado', null, 404);
        }
        // ia_knowledge_chunks tem ON DELETE CASCADE
        $this->repo->delete((int) $material['id']);
        $this->_delete_file($material['file_path']);
        $this->send_json(true, 'Material removido');
    }

    // ── Internos ─────────────────────────────────────────────────────────────

    /** Aceita só PDF (extensão + MIME real) e grava com nome aleatório. */
    private function _handle_upload(): string {
        $f = $_FILES['file'];
        $maxMb = round(self::max_upload_bytes() / 1048576);
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
            $this->send_json(false, "Ficheiro maior que o limite do servidor ({$maxMb} MB)", null, 413);
        }
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $this->send_json(false, 'Falha no envio do ficheiro (código ' . (int) $f['error'] . ')', null, 422);
        }
        if ($f['size'] > self::max_upload_bytes()) {
            $this->send_json(false, "Ficheiro maior que {$maxMb} MB", null, 413);
        }
        $ext  = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if ($ext !== 'pdf' || $mime !== 'application/pdf') {
            $this->send_json(false, 'Apenas ficheiros PDF são permitidos', null, 422);
        }

        $dir = FCPATH . '../' . self::UPLOAD_DIR;
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            $this->send_json(false, 'Não foi possível criar a pasta de uploads', null, 500);
        }
        $name = bin2hex(random_bytes(16)) . '.pdf';
        if (!move_uploaded_file($f['tmp_name'], $dir . $name)) {
            $this->send_json(false, 'Não foi possível gravar o ficheiro', null, 500);
        }
        return self::UPLOAD_DIR . $name;
    }

    private function _delete_file(?string $relativePath): void {
        if (!$relativePath || strpos($relativePath, self::UPLOAD_DIR) !== 0) return;
        $real = realpath(FCPATH . '../' . $relativePath);
        $base = realpath(FCPATH . '../' . self::UPLOAD_DIR);
        if ($real && $base && strpos($real, $base) === 0 && is_file($real)) {
            @unlink($real);
        }
    }
}
