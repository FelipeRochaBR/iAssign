<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Mesma função sanitizeInput() de php/config.php, portada como helper do CI3.
 */
if (!function_exists('sanitize_input')) {
    function sanitize_input($input) {
        return htmlspecialchars(strip_tags(trim((string) $input)));
    }
}

/**
 * URL absoluta para os arquivos estáticos que continuam na raiz do projeto
 * (welcome.html, login.html, index.html, style/, js/, assets/) — usar sempre
 * absoluta nas views porque a profundidade da URL do CI3 varia por rota
 * (ex.: /professor/dashboard tem 2 segmentos, /professor/classes/list tem 3),
 * o que quebraria caminhos relativos como "../../style/...".
 */
if (!function_exists('static_url')) {
    function static_url($path = '') {
        return rtrim(config_item('static_root_url'), '/') . '/' . ltrim($path, '/');
    }
}

/**
 * URL absoluta para as rotas do próprio app CI3 (ex.: app_url('professor/classes/list')).
 */
if (!function_exists('app_url')) {
    function app_url($path = '') {
        return rtrim(config_item('base_url'), '/') . '/index.php/' . ltrim($path, '/');
    }
}

/**
 * Alinha o fuso da sessão MySQL ao do PHP (definido em index.php), uma vez por
 * conexão. Usa o deslocamento numérico (+HH:MM), que funciona mesmo sem as
 * tabelas de fusos horários carregadas no MySQL/MariaDB.
 */
if (!function_exists('ifr_sync_db_timezone')) {
    function ifr_sync_db_timezone($db) {
        static $done = false;
        if ($done || !$db || !method_exists($db, 'query')) return;
        $done = true;
        $db->query('SET time_zone = ' . $db->escape(date('P')));
    }
}
