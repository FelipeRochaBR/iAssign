<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Configuração de conexão com o Neo4j — camada pedagógica adicional (grafo de
 * conhecimento + BKT espelhado + Tutor Socrático via LLPhant), em paralelo ao
 * MySQL (knowledge_graph_nodes/edges, bkt_*) e ao Tutor IA em Python, que
 * continuam intocados. Ver Neo4jClient.php e Neo4jKnowledgeGraph_service.php.
 */
$config['neo4j_uri']      = ifr_env('NEO4J_URI') ?: 'bolt://127.0.0.1:7687';
// API HTTP usada pelo Neo4jClient (cURL, compatível com o PHP 8.0 do XAMPP).
// Vazio = deriva do host de neo4j_uri na porta 7474.
$config['neo4j_http_url'] = ifr_env('NEO4J_HTTP_URL') ?: 'http://127.0.0.1:7474';
$config['neo4j_user']     = ifr_env('NEO4J_USER') ?: 'neo4j';
$config['neo4j_password'] = ifr_env_required('NEO4J_PASSWORD');
$config['neo4j_database'] = ifr_env('NEO4J_DATABASE') ?: 'neo4j';
