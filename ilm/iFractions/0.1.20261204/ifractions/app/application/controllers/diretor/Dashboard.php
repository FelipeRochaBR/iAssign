<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * diretor/Dashboard — painel do Diretor Pedagógico, com gestão de turmas.
 *
 * Visão de supervisão: indicadores do período com tendência, evolução semanal,
 * desempenho por conteúdo, alunos que precisam de atenção, turmas, professores
 * e a Análise Global (partial compartilhado com o painel do administrador).
 * Dados: diretor/Supervisao/* e admin/Analytics/* (ambos liberados para
 * IFR_SUPERVISOR_ROLES). Gestão de usuários, sistema e backups não aparecem
 * aqui e os respetivos endpoints continuam restritos a admin/super_admin.
 */
class Dashboard extends Auth_Controller {
    public function index() {
        $user = $this->require_authentication(['diretor_pedagogico']);
        $this->load->view('diretor/dashboard', ['user' => $user]);
    }
}
