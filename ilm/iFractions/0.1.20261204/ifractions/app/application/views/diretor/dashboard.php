<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Direção Pedagógica - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/diretor-dashboard.css?v=1'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/ifr-charts.css?v=1'); ?>">
</head>
<body class="dir-body">

    <nav class="navbar navbar-default">
        <div class="container">
            <div class="navbar-header">
                <a class="navbar-brand" href="<?php echo static_url('index.html'); ?>">iFrações · Direção Pedagógica</a>
            </div>
            <ul class="nav navbar-nav navbar-right">
                <li><a href="<?php echo static_url('grafo-conhecimento.html'); ?>"><span class="glyphicon glyphicon-map-marker"></span> Grafo de conhecimento</a></li>
                <li class="dropdown">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                        <span class="glyphicon glyphicon-user"></span> <?php echo htmlspecialchars($user['full_name']); ?>
                        <span class="caret"></span>
                    </a>
                    <ul class="dropdown-menu">
                        <li><a href="#" onclick="dirLogout(); return false;">Sair</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </nav>

    <div class="container dir-main">

        <!-- Cabeçalho + filtros -->
        <div class="dir-header">
            <div>
                <h1>Direção Pedagógica</h1>
                <p class="text-muted">Acompanhamento de professores e estudantes e gestão de turmas</p>
            </div>
            <form class="dir-filters" id="dir-filters" onsubmit="return false">
                <div class="form-group">
                    <label for="dir-period">Período</label>
                    <select id="dir-period" class="form-control input-sm">
                        <option value="7">Últimos 7 dias</option>
                        <option value="30" selected>Últimos 30 dias</option>
                        <option value="90">Últimos 90 dias</option>
                        <option value="365">Últimos 12 meses</option>
                        <option value="0">Desde o início</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="dir-class">Turma</label>
                    <select id="dir-class" class="form-control input-sm">
                        <option value="">Todas as turmas</option>
                    </select>
                </div>
                <button type="button" class="btn btn-default btn-sm" id="dir-refresh" title="Atualizar">
                    <span class="glyphicon glyphicon-refresh"></span>
                </button>
            </form>
        </div>

        <!-- Indicadores -->
        <div class="dir-kpis" id="dir-kpis">
            <div class="dir-kpi"><div class="dir-kpi-label">Alunos ativos no período</div>
                <div class="dir-kpi-value" id="k-ativos">—</div><div class="dir-kpi-sub" id="k-ativos-sub"></div></div>
            <div class="dir-kpi"><div class="dir-kpi-label">Exercícios realizados</div>
                <div class="dir-kpi-value" id="k-ex">—</div><div class="dir-kpi-sub" id="k-ex-sub"></div></div>
            <div class="dir-kpi"><div class="dir-kpi-label">Taxa de acerto</div>
                <div class="dir-kpi-value" id="k-rate">—</div><div class="dir-kpi-sub" id="k-rate-sub"></div></div>
            <div class="dir-kpi"><div class="dir-kpi-label">Turmas · Professores</div>
                <div class="dir-kpi-value" id="k-turmas">—</div><div class="dir-kpi-sub" id="k-turmas-sub"></div></div>
            <a class="dir-kpi dir-kpi-link" href="#tab-atencao" id="k-atencao-card">
                <div class="dir-kpi-label">Alunos que precisam de atenção</div>
                <div class="dir-kpi-value" id="k-atencao">—</div><div class="dir-kpi-sub">ver lista →</div></a>
        </div>

        <!-- Abas -->
        <ul class="nav nav-tabs" id="dir-tabs">
            <li class="active"><a data-toggle="tab" href="#tab-geral"><span class="glyphicon glyphicon-dashboard"></span> Visão geral</a></li>
            <li><a data-toggle="tab" href="#tab-atencao" id="dir-tab-atencao"><span class="glyphicon glyphicon-flag"></span> Alunos em atenção <span class="badge" id="atencao-badge"></span></a></li>
            <li><a data-toggle="tab" href="#tab-turmas"><span class="glyphicon glyphicon-education"></span> Turmas</a></li>
            <li><a data-toggle="tab" href="#tab-professores"><span class="glyphicon glyphicon-blackboard"></span> Professores</a></li>
            <li><a data-toggle="tab" href="#analytics-tab" id="analytics-tab-link"><span class="glyphicon glyphicon-stats"></span> Análise detalhada</a></li>
        </ul>

        <div class="tab-content dir-tab-content">

            <!-- Visão geral -->
            <div id="tab-geral" class="tab-pane fade in active">
                <div class="row">
                    <div class="col-md-8">
                        <div class="dir-card">
                            <div class="dir-card-head">
                                <h3>Evolução semanal</h3>
                                <div class="dir-legend">
                                    <span><i class="sw sw-bar"></i> Exercícios</span>
                                    <span><i class="sw sw-line"></i> Taxa de acerto</span>
                                </div>
                            </div>
                            <div id="chart-evolucao" class="dir-chart"></div>
                            <p class="dir-note">Últimas 12 semanas (o filtro de período não se aplica a este gráfico).</p>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="dir-card">
                            <div class="dir-card-head"><h3>Tipos de erro</h3></div>
                            <div id="chart-erros"></div>
                            <p class="dir-note">Conceitual = não compreendeu a ideia · Procedimental = errou o passo · Distração = descuido.</p>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="dir-card">
                            <div class="dir-card-head"><h3>Desempenho por atividade</h3></div>
                            <div id="tbl-jogos"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="dir-card">
                            <div class="dir-card-head"><h3>Domínio dos conceitos</h3></div>
                            <div id="tbl-conceitos"></div>
                            <p class="dir-note">Estado atual estimado pelo modelo BKT (não depende do período). Conceito dominado = probabilidade ≥ 95%.</p>
                        </div>
                    </div>
                </div>
                <!-- Último gráfico da página -->
                <div class="dir-card">
                    <div class="dir-card-head"><h3>Desempenho médio dos alunos por ano</h3></div>
                    <div id="chart-annual-performance" class="dir-chart" aria-live="polite"></div>
                    <p class="dir-note">Taxa de acerto agregada por ano-calendário de realização dos exercícios; respeita o filtro de turma e ignora o período selecionado.</p>
                </div>
            </div>

            <!-- Alunos em atenção -->
            <div id="tab-atencao" class="tab-pane fade">
                <div class="dir-card">
                    <div class="dir-card-head">
                        <h3>Alunos que precisam de atenção</h3>
                        <div class="btn-group btn-group-xs" id="atencao-filter">
                            <button type="button" class="btn btn-default active" data-motivo="">Todos</button>
                            <button type="button" class="btn btn-default" data-motivo="baixo_desempenho">Baixo desempenho</button>
                            <button type="button" class="btn btn-default" data-motivo="inativo">Sem atividade</button>
                            <button type="button" class="btn btn-default" data-motivo="nunca_praticou">Nunca praticou</button>
                        </div>
                    </div>
                    <p class="dir-note" id="atencao-criterios"></p>
                    <div id="tbl-atencao"></div>
                </div>
            </div>

            <!-- Turmas -->
            <div id="tab-turmas" class="tab-pane fade">
                <div class="dir-card">
                    <div class="dir-card-head">
                        <h3>Turmas</h3>
                        <div class="form-inline">
                            <input type="search" class="form-control input-sm dir-search" id="search-turmas" placeholder="Buscar turma ou professor…">
                            <button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#director-create-class-modal">
                                <span class="glyphicon glyphicon-plus"></span> Criar turma
                            </button>
                        </div>
                    </div>
                    <div id="tbl-turmas"></div>
                </div>
            </div>

            <!-- Professores -->
            <div id="tab-professores" class="tab-pane fade">
                <div class="dir-card" id="card-independentes"></div>
                <div class="dir-card">
                    <div class="dir-card-head"><h3>Professores</h3>
                        <input type="search" class="form-control input-sm dir-search" id="search-professores" placeholder="Buscar professor…"></div>
                    <div id="tbl-professores"></div>
                </div>
            </div>

            <div class="modal fade" id="director-create-class-modal" tabindex="-1" role="dialog" aria-labelledby="director-create-class-title">
                <div class="modal-dialog" role="document">
                    <div class="modal-content">
                        <form id="director-create-class-form">
                            <div class="modal-header">
                                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
                                <h4 class="modal-title" id="director-create-class-title">Criar turma</h4>
                            </div>
                            <div class="modal-body">
                                <p class="text-muted">A turma será atribuída ao professor selecionado, que poderá matricular os alunos.</p>
                                <div class="form-group">
                                    <label for="director-class-name">Nome da turma</label>
                                    <input type="text" class="form-control" id="director-class-name" name="class_name" maxlength="150" required>
                                </div>
                                <div class="form-group">
                                    <label for="director-class-professor">Professor responsável</label>
                                    <select class="form-control" id="director-class-professor" name="professor_id" required>
                                        <option value="">Selecione um professor...</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="director-class-description">Descrição</label>
                                    <textarea class="form-control" id="director-class-description" name="description" rows="2"></textarea>
                                </div>
                                <div class="row">
                                    <div class="col-sm-6 form-group">
                                        <label for="director-class-grade">Série/Ano escolar</label>
                                        <input type="text" class="form-control" id="director-class-grade" name="grade_level" maxlength="20">
                                    </div>
                                    <div class="col-sm-3 form-group">
                                        <label for="director-class-year">Ano letivo</label>
                                        <input type="number" class="form-control" id="director-class-year" name="school_year" min="2000" max="2100" value="<?php echo date('Y'); ?>" required>
                                    </div>
                                    <div class="col-sm-3 form-group">
                                        <label for="director-class-semester">Semestre</label>
                                        <select class="form-control" id="director-class-semester" name="semester" required>
                                            <option value="1">1º</option>
                                            <option value="2">2º</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="alert alert-danger" id="director-class-error" style="display:none;" role="alert"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-primary" id="director-class-submit">Criar turma</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Análise detalhada (mesmo partial do painel do administrador) -->
            <?php $this->load->view('admin/_analytics_tab', ['isDiretor' => true]); ?>

        </div>
    </div>

    <script>
        window.IFR_API = {
            admin:   '<?php echo app_url("admin/"); ?>',
            diretor: '<?php echo app_url("diretor/"); ?>',
            auth:    '<?php echo app_url("auth/"); ?>',
            api:     '<?php echo app_url("api/"); ?>'
        };
        window.IFR_MODE = 'diretor';
        window.IFR_LOGIN_URL = '<?php echo static_url("login.html"); ?>';
    </script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>
    <script src="<?php echo static_url('js/i18n/translations.js?v=27'); ?>"></script>
    <script src="<?php echo static_url('js/i18n/i18n.js?v=2'); ?>"></script>
    <script src="https://d3js.org/d3.v7.min.js"></script>
    <script src="<?php echo static_url('js/grafos/knowledge-graph-d3.js?v=6'); ?>"></script>
    <script src="<?php echo static_url('js/charts/ifr-charts.js?v=3'); ?>"></script>
    <script src="<?php echo static_url('js/admin-analytics.js?v=3'); ?>"></script>
    <script src="<?php echo static_url('js/diretor-dashboard.js?v=3'); ?>"></script>
</body>
</html>
