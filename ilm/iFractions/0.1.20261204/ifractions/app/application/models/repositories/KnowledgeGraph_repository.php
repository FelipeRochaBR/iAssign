<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * KnowledgeGraph_repository — acesso a dados puro sobre o grafo de
 * conhecimento e a rede bayesiana.
 */
class KnowledgeGraph_repository extends CI_Model {

    public function nodes() {
        return $this->db->select('id, label, description, concept_type, level')
            ->where('is_active', 1)->order_by('level, id')
            ->get('knowledge_graph_nodes')->result_array();
    }

    public function edges() {
        return $this->db->select('source_node_id AS source, target_node_id AS target, relationship_type, weight')
            ->get('knowledge_graph_edges')->result_array();
    }

    public function bayesian_network($classId = 0) {
        $conn = $this->db->conn_id;
        $where = $classId > 0 ? 'WHERE bn.class_id = ?' : '';
        $query = "SELECT bn.concept_id, bn.dependency_concept_id,
                         kgn.label AS concept_label, kgn2.label AS dependency_label,
                         bn.conditional_probability, bn.sample_size
                  FROM bayesian_network bn
                  JOIN knowledge_graph_nodes kgn ON bn.concept_id = kgn.id
                  LEFT JOIN knowledge_graph_nodes kgn2 ON bn.dependency_concept_id = kgn2.id
                  $where
                  ORDER BY bn.conditional_probability DESC";
        if ($classId > 0) {
            $stmt = $conn->prepare($query);
            $stmt->bind_param('i', $classId);
            $stmt->execute();
            return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        }
        return $conn->query($query)->fetch_all(MYSQLI_ASSOC);
    }
}
