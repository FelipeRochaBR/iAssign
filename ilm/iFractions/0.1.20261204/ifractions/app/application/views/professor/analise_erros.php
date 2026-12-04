<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Análise de Erros - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-nav.css?v=5'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/graph-kt.css?v=6'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/ifr-charts.css?v=1'); ?>">
    <style>
        body { background: #f5f7fa; }
        .analysis-main { margin-top: 28px; margin-bottom: 48px; }
        .analysis-header { margin: 0 0 20px; padding-bottom: 14px; border-bottom: 1px solid #e3e8ef; }
        .analysis-header h1 { margin: 0; color: #1b2437; font-size: 26px; font-weight: 700; }
        .analysis-header p { margin: 6px 0 0; color: #6b778c; }
        .filter-panel, .analysis-content { border: 1px solid #e3e8ef; border-radius: 12px; box-shadow: 0 2px 8px rgba(16,24,40,.05); }
        .filter-panel .panel-body { padding-bottom: 12px; }
        .filter-panel label { font-size: 11px; text-transform: uppercase; letter-spacing: .03em; color: #607d8b; margin-bottom: 4px; }
        .filter-actions { display: flex; align-items: flex-end; }
        .filter-actions .btn { width: 100%; }
        .analysis-tabs { overflow-x: auto; white-space: nowrap; }
        .analysis-tabs > li { float: none; display: inline-block; }
        .analysis-content { margin-top: 15px; padding: 16px; background: #fff; }
        .individual-performance-hint { margin: 0 0 12px; color: #6b778c; font-size: 13px; }
        .individual-performance-table { margin-bottom: 0; }
        .individual-performance-table th { color: #607d8b; font-size: 12px; }
        .individual-performance-table .student-map-link { font-weight: 600; }
        @media (max-width: 767px) {
            .analysis-main { margin-top: 18px; }
            .analysis-content { padding: 10px; }
        }
    </style>
</head>
<body>
    <?php $this->load->view('professor/_nav', ['professor' => $professor, 'activeMenu' => 'analytics']); ?>

    <main class="container analysis-main">
        <header class="analysis-header">
            <h1 data-i18n="prof.analytics_title">Análise de Erros</h1>
            <p data-i18n="prof.analytics_subtitle">Dificuldades da turma e dos alunos</p>
        </header>

        <section class="panel panel-default filter-panel" aria-label="Filtros da análise">
            <div class="panel-body">
                <div class="row">
                    <div class="col-md-2 col-sm-4">
                        <label for="af-class" data-i18n="prof.filter_class">Turma</label>
                        <select id="af-class" class="form-control"><option value="" data-i18n="common.loading">Carregando...</option></select>
                    </div>
                    <div class="col-md-1 col-sm-4">
                        <label for="af-year" data-i18n="prof.filter_year">Ano</label>
                        <select id="af-year" class="form-control"><option value="" data-i18n="common.all">Todos</option></select>
                    </div>
                    <div class="col-md-1 col-sm-4">
                        <label for="af-semester" data-i18n="prof.filter_semester">Semestre</label>
                        <select id="af-semester" class="form-control">
                            <option value="" data-i18n="common.all">Todos</option>
                            <option value="1">1º</option>
                            <option value="2">2º</option>
                        </select>
                    </div>
                    <div class="col-md-2 col-sm-4">
                        <label for="af-student" data-i18n="prof.filter_student">Aluno</label>
                        <select id="af-student" class="form-control"><option value="" data-i18n="common.all">Todos</option></select>
                    </div>
                    <div class="col-md-2 col-sm-4">
                        <label for="af-game" data-i18n="prof.filter_game">Jogo</label>
                        <select id="af-game" class="form-control"><option value="" data-i18n="common.all">Todos</option></select>
                    </div>
                    <div class="col-md-2 col-sm-4">
                        <label for="af-operator" data-i18n="prof.filter_operator">Operador</label>
                        <select id="af-operator" class="form-control"><option value="" data-i18n="common.all">Todos</option></select>
                    </div>
                    <div class="col-md-2 col-sm-4 filter-actions">
                        <button id="af-apply" class="btn btn-primary btn-block">
                            <span class="glyphicon glyphicon-filter"></span> <span data-i18n="prof.filter_btn">Filtrar</span>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <ul class="nav nav-tabs analysis-tabs" id="analytics-tabs">
            <li class="active"><a href="#at-class-errors" data-toggle="tab" data-atab="class-errors" data-i18n="prof.tab_class_errors">Erros da Turma</a></li>
            <li><a href="#at-student-analysis" data-toggle="tab" data-atab="student-analysis">Análise do aluno</a></li>
            <li><a href="#at-student-compare" data-toggle="tab" data-atab="student-compare" data-i18n="prof.tab_student_compare">Comparar Alunos</a></li>
            <li><a href="#at-individual-performance" data-toggle="tab" data-atab="individual-performance">Desempenho individual</a></li>
            <li><a href="#at-repeated-errors" data-toggle="tab" data-atab="repeated-errors" data-i18n="prof.tab_repeated_errors">Erros Repetidos</a></li>
            <li><a href="#at-perf-evolution" data-toggle="tab" data-atab="performance-evolution" data-i18n="prof.tab_performance_evolution">Evolução do Desempenho</a></li>
            <li><a href="#at-diag" data-toggle="tab" data-atab="diagnostic" data-i18n="prof.tab_diagnostic">Diagnóstico IA</a></li>
        </ul>
        <div class="tab-content analysis-content">
            <div class="tab-pane active" id="at-class-errors">
                <div id="class-errors-container" style="width:100%;height:500px;background:#fff;border-radius:6px"></div>
            </div>
            <div class="tab-pane" id="at-student-analysis">
                <div id="student-analysis-empty" class="alert alert-info" style="margin:0">
                    Selecione um aluno no filtro acima e clique em "Filtrar" para ver as taxas de erro e de acerto por conceito,
                    os erros recorrentes, os tipos de dificuldade, a relação com os pré-requisitos e as recomendações.
                </div>
                <div class="gkt" id="student-analysis-wrap" style="display:none"><div id="ea-root"></div></div>
            </div>
            <div class="tab-pane" id="at-student-compare">
                <div id="student-compare-container" style="width:100%;background:#fff;border-radius:6px"></div>
            </div>
            <div class="tab-pane" id="at-individual-performance">
                <p class="individual-performance-hint">Clique no nome do aluno para abrir o mapa individual de aprendizagem.</p>
                <div id="individual-performance-container"></div>
            </div>
            <div class="tab-pane" id="at-repeated-errors">
                <div id="repeated-errors-container" style="width:100%;background:#fff;border-radius:6px"></div>
            </div>
            <div class="tab-pane" id="at-perf-evolution">
                <div id="errors-evolution-container" style="width:100%;height:320px;background:#fff;border-radius:6px"></div>
                <div id="hits-evolution-container" style="width:100%;height:320px;background:#fff;border-radius:6px;margin-top:16px"></div>
            </div>
            <div class="tab-pane" id="at-diag">
                <div style="width:100%;background:#fff;border-radius:6px;padding:16px">
                    <div id="diag-controls" style="margin-bottom:14px"></div>
                    <div id="diag-content">
                        <div class="alert alert-info">Carregando diagnóstico...</div>
                    </div>
                </div>
                <div class="alert alert-info" style="margin-top:12px; font-size:12px">
                    Diagnóstico gerado sob demanda por IA a partir dos números reais do BKT e dos erros
                    registrados — a IA nunca calcula estatística, só interpreta o que já foi calculado.
                </div>
            </div>
        </div>
    </main>

    <script>
        window.IFR_API = {
            professor: '<?php echo app_url("professor/"); ?>',
            shared: '<?php echo app_url(""); ?>',
            auth: '<?php echo app_url("auth/"); ?>'
        };
        window.IFR_LOGIN_URL = '<?php echo static_url("login.html"); ?>';
        window.IFR_GRAPH_KT_API = '<?php echo app_url("api/graph_kt/"); ?>'; // Análise do aluno (js/grafos/error-analysis.js)
        function logout() {
            fetch(window.IFR_API.auth + 'logout', { method: 'POST', credentials: 'include' })
                .finally(function() { window.location.href = window.IFR_LOGIN_URL; });
        }
    </script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>
    <script src="<?php echo static_url('js/i18n/translations.js?v=32'); ?>"></script>
    <script src="<?php echo static_url('js/i18n/i18n.js?v=2'); ?>"></script>
    <script src="https://d3js.org/d3.v7.min.js"></script>
    <script src="<?php echo static_url('js/grafos/knowledge-graph-d3.js?v=6'); ?>"></script>
    <script src="<?php echo static_url('js/charts/ifr-charts.js?v=2'); ?>"></script>
    <script src="<?php echo static_url('js/grafos/error-analysis.js?v=3'); ?>"></script>
    <script src="<?php echo static_url('js/professor-analytics.js?v=9'); ?>"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            initProfessorAnalytics();
        });
    </script>
</body>
</html>
