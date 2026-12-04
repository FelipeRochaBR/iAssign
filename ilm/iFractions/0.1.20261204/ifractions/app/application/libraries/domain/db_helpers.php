<?php
/**
 * DB Helpers
 * LInE - Free Education, Private Data
 */

/**
 * Prepara e executa uma query com parâmetros opcionais. Quando não há
 * parâmetros (types === ''), executa via $conn->query() diretamente, já que
 * mysqli_stmt::bind_param() rejeita uma string de tipos vazia (ValueError em
 * PHP 8.1+) — isso acontece sempre que todos os filtros opcionais estão
 * ausentes (ex.: visão global do admin sem nenhum filtro selecionado).
 */
function db_query(mysqli $conn, string $query, string $types, array $params) {
    if ($types === '') {
        return $conn->query($query);
    }
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    return $result;
}
