<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php /* Barra de filtros dos alunos das turmas do professor — mesmo formato da Análise de Erros.
        Usada em Trilha Adaptativa e Histórico de Aprendizagem (js/professor-student-filter.js). */ ?>
<section class="panel panel-default filter-panel" aria-label="Filtros de alunos">
    <div class="panel-body">
        <div class="row">
            <div class="col-md-3 col-sm-6">
                <label for="sf-class" data-i18n="prof.filter_class">Turma</label>
                <select id="sf-class" class="form-control"><option value="" data-i18n="common.loading">Carregando...</option></select>
            </div>
            <div class="col-md-2 col-sm-3 col-xs-6">
                <label for="sf-year" data-i18n="prof.filter_year">Ano</label>
                <select id="sf-year" class="form-control"><option value="" data-i18n="common.all">Todos</option></select>
            </div>
            <div class="col-md-2 col-sm-3 col-xs-6">
                <label for="sf-semester" data-i18n="prof.filter_semester">Semestre</label>
                <select id="sf-semester" class="form-control">
                    <option value="" data-i18n="common.all">Todos</option>
                    <option value="1">1º</option>
                    <option value="2">2º</option>
                </select>
            </div>
            <div class="col-md-3 col-sm-6">
                <label for="sf-student" data-i18n="prof.filter_student">Aluno</label>
                <select id="sf-student" class="form-control"><option value="">Selecione um aluno</option></select>
            </div>
            <div class="col-md-2 col-sm-6 filter-actions">
                <button type="button" id="sf-apply" class="btn btn-primary btn-block">
                    <span class="glyphicon glyphicon-filter"></span> <span data-i18n="prof.filter_btn">Filtrar</span>
                </button>
            </div>
        </div>
        <p class="sf-summary" id="sf-summary" aria-live="polite"></p>
    </div>
</section>
