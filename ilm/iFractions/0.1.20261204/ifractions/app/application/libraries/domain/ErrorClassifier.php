<?php
/**
 * Error Classifier
 * LInE - Free Education, Private Data
 *
 * Popula `error_patterns` a partir de linhas de `game_results` com erro/timeout,
 * para todos os jogos ativos.
 */

require_once __DIR__ . '/ExerciseReconstructor.php';

const EC_SUPPORTED_GAMES = [
    'circleOne', 'squareOne', 'squareTwo',
    'squareThree', 'squareFour', 'planeOne', 'mixedOne',
];

const EC_GAME_CONCEPT_LABELS = [
    'circleOne' => [
        'plus' => ['Adição de Frações', 'Frações Próprias'],
        'minus' => ['Subtração de Frações', 'Frações Próprias'],
        'mixed' => ['Adição de Frações', 'Subtração de Frações'],
    ],
    'squareOne' => [
        'plus' => ['Adição de Frações', 'Frações Próprias'],
        'minus' => ['Subtração de Frações', 'Frações Próprias'],
    ],
    'squareTwo' => [
        'equal' => ['Equivalência de Frações', 'Comparação de Frações'],
        'minus' => ['Equivalência de Frações', 'Comparação de Frações'],
    ],
    'squareThree' => [
        'times' => ['Multiplicação de Frações'],
    ],
    'squareFour' => [
        'divide' => ['Divisão de Frações'],
        'div' => ['Divisão de Frações'],
    ],
    'planeOne' => [
        'first' => ['Frações no Plano'],
        'full' => ['Frações no Plano'],
        'plane' => ['Frações no Plano'],
    ],
    'mixedOne' => [
        'mixed' => ['Frações Mistas'],
    ],
];

const EC_LEGACY_OPERATOR_CONCEPT_LABELS = [
    'plus' => ['Adição de Frações', 'Frações Próprias'],
    'minus' => ['Subtração de Frações', 'Frações Próprias'],
    'equal' => ['Equivalência de Frações', 'Comparação de Frações'],
    'mixed' => ['Adição de Frações', 'Subtração de Frações'],
    'times' => ['Multiplicação de Frações'],
    'divide' => ['Divisão de Frações'],
    'div' => ['Divisão de Frações'],
    'first' => ['Frações no Plano'],
    'full' => ['Frações no Plano'],
    'plane' => ['Frações no Plano'],
];

/** Labels do conceito correto para o jogo, sem confundir os dois significados de "mixed". */
function ec_concept_labels_for_game(string $gameName, string $operator): array {
    if (isset(EC_GAME_CONCEPT_LABELS[$gameName])) {
        return EC_GAME_CONCEPT_LABELS[$gameName][$operator] ?? [];
    }
    return EC_LEGACY_OPERATOR_CONCEPT_LABELS[$operator] ?? [];
}

/**
 * Mesmo mapeamento operador → conceito usado em php/api/knowledge-graph.php
 * ($op_concept_map), aqui resolvido para um único concept_id primário (o
 * primeiro label da lista) via lookup em knowledge_graph_nodes.
 */
function ec_map_concept_id(mysqli $conn, string $gameName, string $operator): ?int {
    $labels = ec_concept_labels_for_game($gameName, $operator);
    if (empty($labels)) {
        return null;
    }
    $primaryLabel = $labels[0];

    $stmt = $conn->prepare("SELECT id FROM knowledge_graph_nodes WHERE label = ? LIMIT 1");
    $stmt->bind_param('s', $primaryLabel);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    return $row ? (int)$row['id'] : null;
}

/**
 * timeout -> careless (não tentou responder = distração/pressa)
 * >=3 erros já registrados no mesmo conceito para o aluno -> conceptual (dificuldade recorrente)
 * caso contrário -> procedural (padrão, bate com o DEFAULT da coluna)
 */
function ec_classify_category(mysqli $conn, int $studentId, ?int $conceptId, string $result): string {
    if ($result === 'timeout') {
        return 'careless';
    }

    if ($conceptId !== null) {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS cnt FROM error_patterns ep
             JOIN game_results gr ON gr.id = ep.game_result_id
             WHERE gr.student_id = ? AND ep.concept_id = ?"
        );
        $stmt->bind_param('ii', $studentId, $conceptId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ((int)($row['cnt'] ?? 0) >= 2) {
            return 'conceptual';
        }
    }

    return 'procedural';
}

/**
 * Classifica e grava error_patterns para um game_result_id, se ainda não classificado.
 * Idempotente: não faz nada se já existe linha em error_patterns, se o resultado foi
 * 'hit', ou se o jogo não é um dos 3 suportados.
 */
function ec_classify_and_store(mysqli $conn, int $gameResultId): bool {
    $check = $conn->prepare("SELECT id FROM error_patterns WHERE game_result_id = ? LIMIT 1");
    $check->bind_param('i', $gameResultId);
    $check->execute();
    $already = $check->get_result()->fetch_assoc();
    $check->close();
    if ($already) {
        return false;
    }

    $stmt = $conn->prepare(
        "SELECT id, student_id, class_id, game_name, game_mode, operator, game_difficulty, result, details
         FROM game_results WHERE id = ? LIMIT 1"
    );
    $stmt->bind_param('i', $gameResultId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return false;
    }
    if ($row['result'] === 'hit') {
        return false;
    }
    if (!in_array($row['game_name'], EC_SUPPORTED_GAMES, true)) {
        return false;
    }

    $conceptId = ec_map_concept_id($conn, $row['game_name'], $row['operator']);
    $category  = ec_classify_category($conn, (int)$row['student_id'], $conceptId, $row['result']);
    $description = er_describe($row);
    $errorType = $row['operator'] . '_' . $row['result'];

    // student_id/class_id e o estado de aprendizagem (status = 'pendente' por padrão) alimentam o
    // tutor socrático: a lista de erros do aluno vem daqui.
    $studentId = (int) $row['student_id'];
    $classId   = $row['class_id'] !== null ? (int) $row['class_id'] : null;
    $insert = $conn->prepare(
        "INSERT INTO error_patterns (game_result_id, student_id, class_id, concept_id, error_type, error_category, description)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $insert->bind_param('iiiisss', $gameResultId, $studentId, $classId, $conceptId, $errorType, $category, $description);
    $ok = $insert->execute();
    $insert->close();

    return $ok;
}
