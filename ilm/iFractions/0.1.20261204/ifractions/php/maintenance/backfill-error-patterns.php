<?php
/**
 * Backfill: error_patterns
 * LInE - Free Education, Private Data
 *
 * Classifica retroativamente linhas de game_results (erro/timeout) que ainda
 * não têm uma linha correspondente em error_patterns. Idempotente — pode ser
 * rodado quantas vezes for preciso.
 *
 * Uso (CLI apenas): php php/maintenance/backfill-error-patterns.php
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../app/application/libraries/domain/ErrorClassifier.php';

$query = "SELECT gr.id FROM game_results gr
          LEFT JOIN error_patterns ep ON ep.game_result_id = gr.id
          WHERE gr.result IN ('error', 'timeout') AND ep.id IS NULL
          ORDER BY gr.id";
$result = $conn->query($query);

$total = 0;
$classified = 0;
$skipped = 0;
$categoryCounts = ['conceptual' => 0, 'procedural' => 0, 'careless' => 0];

while ($row = $result->fetch_assoc()) {
    $total++;
    $gameResultId = (int)$row['id'];
    if (ec_classify_and_store($conn, $gameResultId)) {
        $classified++;
        $catRow = $conn->query("SELECT error_category FROM error_patterns WHERE game_result_id = {$gameResultId}")->fetch_assoc();
        if ($catRow && isset($categoryCounts[$catRow['error_category']])) {
            $categoryCounts[$catRow['error_category']]++;
        }
    } else {
        $skipped++;
    }
}

echo "Backfill de error_patterns concluído.\n";
echo "Total de linhas candidatas: {$total}\n";
echo "Classificadas: {$classified}\n";
echo "Puladas (jogo não suportado / já classificado): {$skipped}\n";
echo "Por categoria: conceptual={$categoryCounts['conceptual']}, procedural={$categoryCounts['procedural']}, careless={$categoryCounts['careless']}\n";

$timeStats = $conn->query(
    "SELECT MIN(time_spent) AS min_t, AVG(time_spent) AS avg_t, MAX(time_spent) AS max_t
     FROM game_results WHERE result IN ('error', 'timeout')"
)->fetch_assoc();
echo sprintf(
    "Distribuição de time_spent (segundos) em erros/timeouts: min=%s, avg=%.1f, max=%s\n",
    $timeStats['min_t'] ?? 'n/a',
    (float)($timeStats['avg_t'] ?? 0),
    $timeStats['max_t'] ?? 'n/a'
);

$conn->close();
