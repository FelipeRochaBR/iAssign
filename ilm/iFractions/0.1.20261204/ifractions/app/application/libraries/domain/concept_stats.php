<?php
/**
 * Concept Stats Helper
 * LInE - Free Education, Private Data
 *
 * Calcula total de tentativas, acertos e erros por conceito, dentro de um
 * escopo filtrado (turma/aluno/jogo/operador). error_patterns.concept_id é
 * a fonte de erros (já classificados por game_result); como acertos nunca
 * são gravados em error_patterns, o total de tentativas (acertos+erros) é
 * calculado mapeando game_results.operator -> concept_id via
 * ec_map_concept_id(), para que a taxa de erro por conceito seja real
 * (erros / total), não erros / erros.
 */

require_once __DIR__ . '/ErrorClassifier.php';
require_once __DIR__ . '/db_helpers.php';

/**
 * @param bool $groupByDifficulty Quando true, agrupa também por gr.game_difficulty (para o
 *             Diagnóstico IA "por fase") — chave passa a ser "{concept_id}_{difficulty}" e
 *             cada linha ganha 'concept_id'/'game_difficulty' explícitos. Quando false
 *             (padrão), comportamento inalterado: chave é o concept_id puro.
 * @return array ['total'=>int,'hits'=>int,'errors'=>int,'students_affected'=>int,'error_rate'=>?float,...]
 */
function compute_concept_stats(mysqli $conn, string $scopeSql, string $scopeTypes, array $scopeParams,
                                string $gameSql, string $gameTypes, array $gameParams,
                                bool $groupByDifficulty = false): array {
    $difficultyCol = $groupByDifficulty ? ', gr.game_difficulty' : '';
    $totalsQuery = "SELECT gr.operator, gr.game_name{$difficultyCol},
                            SUM(CASE WHEN gr.result = 'hit' THEN 1 ELSE 0 END) AS hits,
                            COUNT(*) AS total
                     FROM game_results gr
                     INNER JOIN users u ON u.id = gr.student_id
                     INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1
                     INNER JOIN classes c ON c.id = en.class_id
                     WHERE $scopeSql AND $gameSql
                     GROUP BY gr.operator, gr.game_name{$difficultyCol}";
    $types = $scopeTypes . $gameTypes;
    $params = array_merge($scopeParams, $gameParams);
    $totalsRows = db_query($conn, $totalsQuery, $types, $params)->fetch_all(MYSQLI_ASSOC);

    $stats = [];
    foreach ($totalsRows as $row) {
        $conceptId = ec_map_concept_id($conn, $row['game_name'], $row['operator']);
        if ($conceptId === null) {
            continue;
        }
        $difficulty = $groupByDifficulty ? (int) $row['game_difficulty'] : null;
        $key = $groupByDifficulty ? $conceptId . '_' . $difficulty : $conceptId;
        if (!isset($stats[$key])) {
            $stats[$key] = ['concept_id' => $conceptId, 'game_difficulty' => $difficulty, 'total' => 0, 'hits' => 0, 'errors' => 0, 'students_affected' => 0];
        }
        $stats[$key]['total'] += (int)$row['total'];
        $stats[$key]['hits']  += (int)$row['hits'];
    }

    $errorsQuery = "SELECT ep.concept_id{$difficultyCol}, COUNT(DISTINCT ep.id) AS errors, COUNT(DISTINCT u.id) AS students_affected
                     FROM error_patterns ep
                     INNER JOIN game_results gr ON gr.id = ep.game_result_id
                     INNER JOIN users u ON u.id = gr.student_id
                     INNER JOIN enrollments en ON en.student_id = u.id AND en.is_active = 1
                     INNER JOIN classes c ON c.id = en.class_id
                     WHERE $scopeSql AND $gameSql AND ep.concept_id IS NOT NULL
                     GROUP BY ep.concept_id{$difficultyCol}";
    $errorRows = db_query($conn, $errorsQuery, $types, $params)->fetch_all(MYSQLI_ASSOC);

    foreach ($errorRows as $row) {
        $conceptId = (int)$row['concept_id'];
        $difficulty = $groupByDifficulty ? (int) $row['game_difficulty'] : null;
        $key = $groupByDifficulty ? $conceptId . '_' . $difficulty : $conceptId;
        if (!isset($stats[$key])) {
            $stats[$key] = ['concept_id' => $conceptId, 'game_difficulty' => $difficulty, 'total' => 0, 'hits' => 0, 'errors' => 0, 'students_affected' => 0];
        }
        $stats[$key]['errors'] = (int)$row['errors'];
        $stats[$key]['students_affected'] = (int)$row['students_affected'];
    }

    foreach ($stats as &$s) {
        $s['error_rate'] = $s['total'] > 0 ? round($s['errors'] / $s['total'] * 100, 1) : null;
    }
    unset($s);

    return $stats;
}
