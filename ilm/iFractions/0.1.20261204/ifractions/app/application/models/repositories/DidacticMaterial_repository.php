<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * DidacticMaterial_repository — acesso a dados de `didactic_materials`
 * (PDFs cadastrados pelo professor e posteriormente indexados em
 * `ia_knowledge_chunks` para o RAG do Tutor IA).
 */
class DidacticMaterial_repository extends CI_Model {

    const TABLE = 'didactic_materials';

    // Espelham as CHECK constraints da tabela
    const LANGUAGES    = ['pt', 'en', 'fr', 'it', 'es'];
    const TYPES        = ['PDF', 'PDF_IMAGE'];
    const DIFFICULTIES = ['basic', 'intermediate', 'advanced'];
    const STATUSES     = ['pending', 'indexed', 'error'];

    const FIELDS = ['title', 'author', 'language', 'file_path', 'material_type', 'topic', 'subtopic',
                    'school_level', 'difficulty_level', 'learning_objective', 'keywords',
                    'indexing_status'];

    public function list_all(array $filters = []): array {
        if (!empty($filters['language']))        $this->db->where('language', $filters['language']);
        if (!empty($filters['topic']))           $this->db->where('topic', $filters['topic']);
        if (!empty($filters['indexing_status'])) $this->db->where('indexing_status', $filters['indexing_status']);
        return $this->db->order_by('imported_at', 'DESC')->get(self::TABLE)->result_array();
    }

    public function find(int $id): ?array {
        $row = $this->db->where('id', $id)->get(self::TABLE)->row_array();
        return $row ?: null;
    }

    /** Lista de temas já usados (para sugestões no formulário). */
    public function distinct_topics(): array {
        $rows = $this->db->distinct()->select('topic')->where('topic IS NOT NULL', null, false)
            ->order_by('topic')->get(self::TABLE)->result_array();
        return array_column($rows, 'topic');
    }

    public function create(array $data): int {
        $this->db->insert(self::TABLE, $this->_only_fields($data));
        return (int) $this->db->insert_id();
    }

    public function update(int $id, array $data): void {
        $row = $this->_only_fields($data);
        if ($row) {
            $this->db->where('id', $id)->update(self::TABLE, $row);
        }
    }

    public function delete(int $id): void {
        $this->db->where('id', $id)->delete(self::TABLE);
    }

    private function _only_fields(array $data): array {
        return array_intersect_key($data, array_flip(self::FIELDS));
    }
}
