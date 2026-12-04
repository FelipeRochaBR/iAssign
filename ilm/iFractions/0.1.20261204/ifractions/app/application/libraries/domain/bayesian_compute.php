<?php
/**
 * Bayesian Network Computation
 * LInE - Free Education, Private Data
 *
 * Calcula P(aluno errar no conceito B | aluno errou no conceito A) para cada
 * par de conceitos ligados por uma aresta de pré-requisito em
 * knowledge_graph_edges (A = pré-requisito/dependency, B = concept), dentro
 * de uma turma específica, a partir do histórico real de error_patterns.
 */

function compute_bayesian_network_for_class(mysqli $conn, int $classId): array {
    $edges_result = $conn->query(
        "SELECT source_node_id AS dependency_concept_id, target_node_id AS concept_id
         FROM knowledge_graph_edges"
    );
    $edges = [];
    while ($row = $edges_result->fetch_assoc()) {
        $edges[] = $row;
    }

    if (empty($edges)) {
        return ['class_id' => $classId, 'pairs_computed' => 0, 'pairs_skipped' => 0];
    }

    // Alunos matriculados (ativos) nessa turma
    $students_stmt = $conn->prepare(
        "SELECT student_id FROM enrollments WHERE class_id = ? AND is_active = 1"
    );
    $students_stmt->bind_param('i', $classId);
    $students_stmt->execute();
    $studentIds = [];
    $res = $students_stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $studentIds[] = (int)$row['student_id'];
    }
    $students_stmt->close();

    if (empty($studentIds)) {
        return ['class_id' => $classId, 'pairs_computed' => 0, 'pairs_skipped' => count($edges)];
    }

    // Para cada conceito, quais alunos (dessa turma) têm ao menos um erro nele
    $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
    $types = str_repeat('i', count($studentIds));

    $concept_error_students = []; // concept_id => [student_id => true]
    $query = "SELECT DISTINCT ep.concept_id, gr.student_id
              FROM error_patterns ep
              JOIN game_results gr ON gr.id = ep.game_result_id
              WHERE gr.student_id IN ($placeholders) AND ep.concept_id IS NOT NULL";
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$studentIds);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $concept_error_students[(int)$row['concept_id']][(int)$row['student_id']] = true;
    }
    $stmt->close();

    $computed = 0;
    $skipped = 0;

    $upsert = $conn->prepare(
        "INSERT INTO bayesian_network (class_id, concept_id, dependency_concept_id, conditional_probability, sample_size)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE conditional_probability = VALUES(conditional_probability),
                                 sample_size = VALUES(sample_size), updated_at = NOW()"
    );

    foreach ($edges as $edge) {
        $depId = (int)$edge['dependency_concept_id'];
        $conceptId = (int)$edge['concept_id'];

        $studentsWithErrorInA = $concept_error_students[$depId] ?? [];
        $sampleSize = count($studentsWithErrorInA);

        if ($sampleSize === 0) {
            $skipped++;
            continue;
        }

        $studentsWithErrorInB = $concept_error_students[$conceptId] ?? [];
        $both = 0;
        foreach ($studentsWithErrorInA as $sid => $_ignored) {
            if (isset($studentsWithErrorInB[$sid])) {
                $both++;
            }
        }

        $probability = $both / $sampleSize;

        $upsert->bind_param('iiidi', $classId, $conceptId, $depId, $probability, $sampleSize);
        $upsert->execute();
        $computed++;
    }
    $upsert->close();

    return ['class_id' => $classId, 'pairs_computed' => $computed, 'pairs_skipped' => $skipped];
}
