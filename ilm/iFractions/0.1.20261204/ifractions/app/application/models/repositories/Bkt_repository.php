<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Bkt_repository — acesso a dados puro para o Bayesian Knowledge Tracing.
 * Sem matemática aqui (isso vive em Bkt_service) — só CRUD.
 */
class Bkt_repository extends CI_Model {

    public function get_params($conceptId) {
        $row = $this->db->where('concept_id', $conceptId)->get('bkt_skill_params')->row_array();
        return $row ?: null;
    }

    public function get_all_params() {
        return $this->db->select('bkt_skill_params.*, knowledge_graph_nodes.label, knowledge_graph_nodes.level')
            ->from('bkt_skill_params')
            ->join('knowledge_graph_nodes', 'knowledge_graph_nodes.id = bkt_skill_params.concept_id')
            ->where('knowledge_graph_nodes.is_active', 1)
            ->order_by('knowledge_graph_nodes.level, knowledge_graph_nodes.id')
            ->get()->result_array();
    }

    public function get_mastery($studentId, $conceptId) {
        $row = $this->db->where('student_id', $studentId)->where('concept_id', $conceptId)
            ->get('bkt_student_mastery')->row_array();
        return $row ?: null;
    }

    public function upsert_mastery($studentId, $conceptId, $pKnow, $opportunities) {
        $existing = $this->get_mastery($studentId, $conceptId);
        if ($existing) {
            $this->db->where('id', $existing['id'])->update('bkt_student_mastery', [
                'p_know'        => $pKnow,
                'opportunities' => $opportunities,
            ]);
        } else {
            $this->db->insert('bkt_student_mastery', [
                'student_id'    => $studentId,
                'concept_id'    => $conceptId,
                'p_know'        => $pKnow,
                'opportunities' => $opportunities,
            ]);
        }
    }

    public function append_history($studentId, $conceptId, $gameResultId, $pBefore, $pAfter, $result) {
        $this->db->insert('bkt_mastery_history', [
            'student_id'     => $studentId,
            'concept_id'     => $conceptId,
            'game_result_id' => $gameResultId,
            'p_know_before'  => $pBefore,
            'p_know_after'   => $pAfter,
            'result'         => $result,
        ]);
    }

    /**
     * Histórico completo de respostas (em ordem cronológica) de um ou vários
     * alunos — usado pelo Graph KT para recalcular as estimativas pelo grafo e
     * pela validação offline do modelo. $studentIds vazio = todos os alunos.
     */
    public function history_for_students(array $studentIds = []) {
        $sql = "SELECT h.student_id, h.concept_id, h.p_know_before, h.p_know_after, h.result, h.created_at, h.game_result_id
                  FROM bkt_mastery_history h";
        $bind = [];
        if ($studentIds) {
            $sql .= " WHERE h.student_id IN (" . implode(',', array_fill(0, count($studentIds), '?')) . ")";
            $bind = $studentIds;
        }
        return $this->db->query($sql . " ORDER BY h.student_id, h.created_at, h.id", $bind)->result_array();
    }

    /** Domínio BKT gravado (só respostas diretas) de vários alunos. */
    public function stored_mastery(array $studentIds) {
        if (empty($studentIds)) return [];
        $ph = implode(',', array_fill(0, count($studentIds), '?'));
        return $this->db->query(
            "SELECT student_id, concept_id, p_know, opportunities, updated_at
               FROM bkt_student_mastery WHERE student_id IN ($ph)",
            $studentIds
        )->result_array();
    }

    /**
     * Domínio de UM aluno em todos os conceitos (grafo individual). Conceitos
     * sem nenhuma tentativa ainda aparecem com p_know = p_l0 (o prior).
     */
    public function mastery_for_student($studentId) {
        $sql = "SELECT kgn.id AS concept_id, kgn.label, kgn.concept_type, kgn.level,
                       COALESCE(bsm.p_know, bsp.p_l0) AS p_know,
                       COALESCE(bsm.opportunities, 0) AS opportunities,
                       bsm.updated_at
                FROM knowledge_graph_nodes kgn
                JOIN bkt_skill_params bsp ON bsp.concept_id = kgn.id
                LEFT JOIN bkt_student_mastery bsm ON bsm.concept_id = kgn.id AND bsm.student_id = ?
                WHERE kgn.is_active = 1
                ORDER BY kgn.level, kgn.id";
        return $this->db->query($sql, [$studentId])->result_array();
    }

    /**
     * Domínio médio + distribuição por conceito, para um conjunto de alunos
     * (turma ou sistema inteiro). Alunos sem tentativa em um conceito contam
     * com p_know = p_l0 desse conceito (prior), igual ao nível individual.
     */
    public function mastery_for_students(array $studentIds) {
        if (empty($studentIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $sql = "SELECT kgn.id AS concept_id, kgn.label, kgn.concept_type, kgn.level,
                       u.id AS student_id,
                       COALESCE(bsm.p_know, bsp.p_l0) AS p_know
                FROM knowledge_graph_nodes kgn
                JOIN bkt_skill_params bsp ON bsp.concept_id = kgn.id
                JOIN users u ON u.id IN ($placeholders)
                LEFT JOIN bkt_student_mastery bsm ON bsm.concept_id = kgn.id AND bsm.student_id = u.id
                WHERE kgn.is_active = 1
                ORDER BY kgn.level, kgn.id";
        $rows = $this->db->query($sql, $studentIds)->result_array();

        $byConcept = [];
        foreach ($rows as $row) {
            $cid = $row['concept_id'];
            if (!isset($byConcept[$cid])) {
                $byConcept[$cid] = [
                    'concept_id'   => (int) $cid,
                    'label'        => $row['label'],
                    'concept_type' => $row['concept_type'],
                    'level'        => $row['level'],
                    'values'       => [],
                ];
            }
            $byConcept[$cid]['values'][] = (float) $row['p_know'];
        }

        $result = [];
        foreach ($byConcept as $c) {
            $values = $c['values'];
            $n = count($values);
            $result[] = [
                'concept_id'    => $c['concept_id'],
                'label'         => $c['label'],
                'concept_type'  => $c['concept_type'],
                'level'         => $c['level'],
                'avg_p_know'    => $n > 0 ? array_sum($values) / $n : null,
                'min_p_know'    => $n > 0 ? min($values) : null,
                'max_p_know'    => $n > 0 ? max($values) : null,
                'students_below_threshold' => count(array_filter($values, fn($v) => $v < 0.6)),
                'student_count' => $n,
            ];
        }
        return $result;
    }

    public function history_for_student($studentId, $conceptId = null, $limit = 100) {
        $this->db->where('student_id', $studentId)->order_by('created_at', 'ASC')->limit($limit);
        if ($conceptId) {
            $this->db->where('concept_id', $conceptId);
        }
        return $this->db->get('bkt_mastery_history')->result_array();
    }
}
