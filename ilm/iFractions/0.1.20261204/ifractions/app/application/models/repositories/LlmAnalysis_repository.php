<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * LlmAnalysis_repository — acesso a dados puro para diagnósticos e sugestões
 * de relação geradas por LLM (llm_diagnostics, llm_graph_suggestions), e a
 * proveniência de classificação de erro (error_patterns.classified_by).
 */
class LlmAnalysis_repository extends CI_Model {

    public function find_cached_diagnostic($scopeType, $scopeId, $kind, $maxAgeMinutes) {
        $this->db->where('scope_type', $scopeType)->where('kind', $kind)
            ->where('generated_at >=', date('Y-m-d H:i:s', time() - $maxAgeMinutes * 60));
        $scopeId === null ? $this->db->where('scope_id', null) : $this->db->where('scope_id', $scopeId);
        $row = $this->db->order_by('generated_at', 'DESC')->limit(1)->get('llm_diagnostics')->row_array();
        return $row ?: null;
    }

    public function save_diagnostic($scopeType, $scopeId, $kind, $diagnosis, $recommendations, $modelUsed, array $rawContext) {
        $this->db->insert('llm_diagnostics', [
            'scope_type'      => $scopeType,
            'scope_id'        => $scopeId,
            'kind'            => $kind,
            'diagnosis'       => $diagnosis,
            'recommendations' => $recommendations,
            'model_used'      => $modelUsed,
            'raw_context'     => json_encode($rawContext, JSON_UNESCAPED_UNICODE),
        ]);
        return $this->db->insert_id();
    }

    public function save_suggestions(array $suggestions) {
        $ids = [];
        foreach ($suggestions as $s) {
            $this->db->insert('llm_graph_suggestions', [
                'source_concept_id' => $s['source_concept_id'],
                'target_concept_id' => $s['target_concept_id'],
                'relationship_type' => $s['relationship_type'] ?? null,
                'rationale'         => $s['rationale'] ?? null,
                'confidence'        => $s['confidence'] ?? null,
            ]);
            $ids[] = $this->db->insert_id();
        }
        return $ids;
    }

    public function list_suggestions($status = 'pending') {
        $this->db->select('llm_graph_suggestions.*, src.label AS source_label, tgt.label AS target_label')
            ->from('llm_graph_suggestions')
            ->join('knowledge_graph_nodes src', 'src.id = llm_graph_suggestions.source_concept_id')
            ->join('knowledge_graph_nodes tgt', 'tgt.id = llm_graph_suggestions.target_concept_id')
            ->order_by('llm_graph_suggestions.suggested_at', 'DESC');
        if ($status !== null) {
            $this->db->where('llm_graph_suggestions.status', $status);
        }
        return $this->db->get()->result_array();
    }

    public function find_suggestion($id) {
        $row = $this->db->where('id', $id)->get('llm_graph_suggestions')->row_array();
        return $row ?: null;
    }

    public function mark_suggestion_reviewed($id, $status, $reviewerId) {
        $this->db->where('id', $id)->update('llm_graph_suggestions', [
            'status'      => $status,
            'reviewed_by' => $reviewerId,
            'reviewed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function create_edge($sourceId, $targetId, $relationshipType, $weight = 1.0) {
        $this->db->insert('knowledge_graph_edges', [
            'source_node_id'    => $sourceId,
            'target_node_id'    => $targetId,
            'relationship_type' => $relationshipType,
            'weight'            => $weight,
        ]);
        return $this->db->insert_id();
    }

    public function mark_error_pattern_llm_classified($gameResultId, $conceptId, $errorCategory, $confidence) {
        $this->db->where('game_result_id', $gameResultId)->update('error_patterns', [
            'concept_id'     => $conceptId,
            'error_category' => $errorCategory,
            'classified_by'  => 'llm',
            'llm_confidence' => $confidence,
        ]);
        return $this->db->affected_rows();
    }

    /** Classificação já existente (regra ou LLM) para o exercício, se houver — usada pelo chat do Tutor IA. */
    public function find_error_pattern_by_game_result($gameResultId) {
        $row = $this->db->where('game_result_id', $gameResultId)->get('error_patterns')->row_array();
        return $row ?: null;
    }
}
