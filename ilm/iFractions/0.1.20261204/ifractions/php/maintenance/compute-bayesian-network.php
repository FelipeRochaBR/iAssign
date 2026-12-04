<?php
/**
 * Compute Bayesian Network (todas as turmas)
 * LInE - Free Education, Private Data
 *
 * Recalcula bayesian_network para todas as turmas ativas, a partir do
 * histórico real de error_patterns. Idempotente (upsert por
 * class_id+concept_id+dependency_concept_id) — pode ser rodado quantas
 * vezes for preciso.
 *
 * Uso (CLI apenas): php php/maintenance/compute-bayesian-network.php
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../../app/application/libraries/domain/bayesian_compute.php';

$classes_result = $conn->query("SELECT id, name FROM classes WHERE is_active = 1");
$classes = [];
while ($row = $classes_result->fetch_assoc()) {
    $classes[] = $row;
}

$totalComputed = 0;
$totalSkipped = 0;

foreach ($classes as $class) {
    $result = compute_bayesian_network_for_class($conn, (int)$class['id']);
    $totalComputed += $result['pairs_computed'];
    $totalSkipped += $result['pairs_skipped'];
    echo "Turma '{$class['name']}' (id={$class['id']}): {$result['pairs_computed']} pares calculados, {$result['pairs_skipped']} pulados (sem dados suficientes)\n";
}

echo "\nConcluído. Total de turmas processadas: " . count($classes) . "\n";
echo "Total de pares calculados: {$totalComputed}\n";
echo "Total de pares pulados: {$totalSkipped}\n";

$conn->close();
