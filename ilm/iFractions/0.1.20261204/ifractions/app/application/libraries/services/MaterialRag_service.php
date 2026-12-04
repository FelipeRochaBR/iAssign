<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * MaterialRag_service — fachada da RECUPERAÇÃO do RAG sobre os excertos (ia_knowledge_chunks)
 * dos didactic_materials indexados.
 *
 * Toda a lógica (BM25 + vetorial por RRF, filtros por conceito/idioma/nível, reranking, MMR,
 * abstenção e rastreabilidade) vive em RagPipeline_service; esta classe mantém a API antiga
 * (`search`) para os chamadores existentes (FractionRag_service, KnowledgeRetriever_service, CLI).
 */
class MaterialRag_service {

    private $CI;
    private $pipeline;

    public function __construct() {
        $this->CI =& get_instance();
        $this->CI->load->library('services/RagPipeline_service', null, 'ragPipeline');
        $this->pipeline = $this->CI->ragPipeline;
    }

    /**
     * @param array $opts ver RagPipeline_service::search
     * @return array lista de excertos com metadados do material e 'score'
     */
    public function search(array $opts): array {
        return $this->pipeline->search($opts);
    }

    /** Diagnóstico da última busca (consulta reescrita, candidatos, abstenção, id do rastro). */
    public function last(): array {
        return $this->pipeline->last;
    }
}
