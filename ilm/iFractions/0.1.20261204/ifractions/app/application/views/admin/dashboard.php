<?php
// Mesma view para o Administrador e o Diretor Pedagógico (diretor/Dashboard → modo 'diretor').
$modo = $modo ?? 'admin';
$isDiretor = $modo === 'diretor';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $isDiretor ? 'Direção Pedagógica' : 'Dashboard Admin'; ?> - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <style>
        .kpi-box { padding: 20px; text-align: center; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .kpi-number { font-size: 32px; font-weight: bold; color: #1565c0; }
        .kpi-label { color: #666; font-size: 14px; margin-top: 5px; }
        .user-table { margin-top: 20px; }
        .backup-stat { background:#fff; border:1px solid #dde3ea; border-radius:8px; padding:12px 14px; margin-bottom:10px; min-height:92px; }
        .backup-stat-label { color:#78909c; font-size:12px; text-transform:uppercase; letter-spacing:.03em; }
        .backup-stat-value { font-size:22px; font-weight:bold; color:#1565c0; margin-top:4px; word-break:break-word; }
        .backup-stat-sub { color:#90a4ae; font-size:12px; }
        .backup-stat.stale .backup-stat-value { color:#e65100; }
        .spinning { display:inline-block; animation: bkspin 1s linear infinite; }
        @keyframes bkspin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
    </style>
</head>
<body>

    <!-- Navigation -->
    <nav class="navbar navbar-default">
        <div class="container">
            <div class="navbar-header">
                <?php if ($isDiretor): ?>
                <a class="navbar-brand" href="<?php echo static_url('index.html'); ?>">iFrações - Direção Pedagógica</a>
                <?php else: ?>
                <a class="navbar-brand" href="<?php echo static_url('index.html'); ?>" data-i18n="admin.brand">iFrações - Administração</a>
                <?php endif; ?>
            </div>
            <ul class="nav navbar-nav navbar-right">
                <li><a href="#" onclick="refreshData()"><span class="glyphicon glyphicon-refresh"></span> <span data-i18n="admin.refresh">Atualizar</span></a></li>
                <li class="dropdown">
                    <a href="#" class="dropdown-toggle" data-toggle="dropdown">
                        <span class="glyphicon glyphicon-user"></span> <?php echo htmlspecialchars($admin['full_name']); ?>
                        <span class="caret"></span>
                    </a>
                    <ul class="dropdown-menu">
                        <li><a href="#" onclick="logout()" data-i18n="admin.logout">Sair</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </nav>

    <div class="container" style="margin-top: 30px; margin-bottom: 50px;">

        <!-- Header -->
        <div class="page-header">
            <?php if ($isDiretor): ?>
            <h1>Direção Pedagógica <small>Acompanhamento e supervisão de turmas, estudantes e professores</small></h1>
            <?php else: ?>
            <h1><span data-i18n="admin.title">Painel Administrativo</span> <small data-i18n="admin.subtitle">Gerenciar sistema e usuários</small></h1>
            <?php endif; ?>
        </div>

        <!-- KPI Cards -->
        <div class="row" style="margin-bottom: 30px;">
            <div class="col-md-3">
                <div class="kpi-box" style="background: linear-gradient(135deg, #1a237e 0%, #1565c0 100%); color:white;">
                    <div class="kpi-number" id="total-users" style="color:white;">0</div>
                    <div class="kpi-label" data-i18n="admin.total_users">Usuários Totais</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="kpi-box" style="background: linear-gradient(135deg, #28a745 0%, #1e7e34 100%); color:white;">
                    <div class="kpi-number" id="total-professors" style="color:white;">0</div>
                    <div class="kpi-label" data-i18n="admin.professors">Professores</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="kpi-box" style="background: linear-gradient(135deg, #17a2b8 0%, #0c5460 100%); color:white;">
                    <div class="kpi-number" id="total-students" style="color:white;">0</div>
                    <div class="kpi-label" data-i18n="admin.students">Alunos</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="kpi-box" style="background: linear-gradient(135deg, #ffc107 0%, #e0a800 100%); color:white;">
                    <div class="kpi-number" id="total-classes" style="color:white;">0</div>
                    <div class="kpi-label" data-i18n="admin.total_classes">Turmas</div>
                </div>
            </div>
        </div>

        <!-- Tabs -->
        <ul class="nav nav-tabs" style="margin-bottom: 20px;">
            <?php if (!$isDiretor): ?>
            <li class="active"><a data-toggle="tab" href="#users-tab" data-i18n="admin.users">Usuários</a></li>
            <?php endif; ?>
            <li class="<?php echo $isDiretor ? 'active' : ''; ?>"><a data-toggle="tab" href="#classes-tab" id="classes-tab-link">
                <span class="glyphicon glyphicon-education"></span> Professores e Turmas
            </a></li>
            <li><a data-toggle="tab" href="#analytics-tab" id="analytics-tab-link">
                <span class="glyphicon glyphicon-stats"></span> <span data-i18n="admin.tab_analytics">Análise Global</span>
            </a></li>
            <?php if (!$isDiretor): ?>
            <li><a data-toggle="tab" href="#system-tab" data-i18n="admin.tab_system">Sistema</a></li>
            <li><a data-toggle="tab" href="#backup-tab" id="backup-tab-link">
                <span class="glyphicon glyphicon-cloud-download"></span> <span data-i18n="admin.tab_backup">Backup</span>
            </a></li>
            <?php endif; ?>
        </ul>

        <!-- Tab Content -->
        <div class="tab-content">

            <!-- Users Tab -->
            <div id="users-tab" class="tab-pane fade<?php echo $isDiretor ? '' : ' in active'; ?>">
                <div style="margin-bottom: 15px;">
                    <button class="btn btn-primary" onclick="showCreateUserModal()">
                        <span class="glyphicon glyphicon-plus"></span> <span data-i18n="admin.add_user">Novo Usuário</span>
                    </button>
                </div>
                <div id="users-list" class="user-table">
                    <p class="text-muted" data-i18n="common.loading">Carregando...</p>
                </div>
            </div>

            <!-- Classes Tab -->
            <div id="classes-tab" class="tab-pane fade<?php echo $isDiretor ? ' in active' : ''; ?>">
                <div id="classes-list">
                    <p class="text-muted" data-i18n="common.loading">Carregando...</p>
                </div>
            </div>

            <!-- Análise Global Tab -->
            <?php $this->load->view('admin/_analytics_tab', ['isDiretor' => $isDiretor]); ?>

            <!-- System Tab -->
            <div id="system-tab" class="tab-pane fade">
                <div class="panel panel-default">
                    <div class="panel-heading">
                        <h3 class="panel-title" data-i18n="admin.system_info_title">Informações do Sistema</h3>
                    </div>
                    <div class="panel-body" id="system-info">
                        <p class="text-muted" data-i18n="common.loading">Carregando...</p>
                    </div>
                </div>
            </div>

            <!-- Backup Tab -->
            <div id="backup-tab" class="tab-pane fade">

                <!-- Status do backup -->
                <div id="backup-stale-alert" class="alert alert-warning" style="display:none">
                    <span class="glyphicon glyphicon-time"></span> <span id="backup-stale-text"></span>
                </div>
                <div class="row backup-status-row" style="margin-bottom: 20px;">
                    <div class="col-sm-3 col-xs-6">
                        <div class="backup-stat"><div class="backup-stat-label">Último backup</div>
                            <div class="backup-stat-value" id="bs-last">—</div><div class="backup-stat-sub" id="bs-last-sub"></div></div>
                    </div>
                    <div class="col-sm-3 col-xs-6">
                        <div class="backup-stat"><div class="backup-stat-label">Backups no servidor</div>
                            <div class="backup-stat-value" id="bs-count">—</div><div class="backup-stat-sub" id="bs-count-sub"></div></div>
                    </div>
                    <div class="col-sm-3 col-xs-6">
                        <div class="backup-stat"><div class="backup-stat-label">Tamanho do banco</div>
                            <div class="backup-stat-value" id="bs-dbsize">—</div><div class="backup-stat-sub" id="bs-dbsize-sub"></div></div>
                    </div>
                    <div class="col-sm-3 col-xs-6">
                        <div class="backup-stat"><div class="backup-stat-label">Espaço dos backups</div>
                            <div class="backup-stat-value" id="bs-space">—</div><div class="backup-stat-sub">pasta <code>backups/</code></div></div>
                    </div>
                </div>

                <div class="row" style="margin-bottom: 20px;">

                    <!-- Exportar -->
                    <div class="col-md-6">
                        <div class="panel panel-success">
                            <div class="panel-heading">
                                <h3 class="panel-title">
                                    <span class="glyphicon glyphicon-cloud-download"></span> <span data-i18n="admin.export_backup_title">Exportar Backup</span>
                                </h3>
                            </div>
                            <div class="panel-body">
                                <p class="text-muted" data-i18n="admin.export_backup_desc">Gera um dump SQL completo de todas as tabelas e dados.</p>
                                <button class="btn btn-success btn-block" onclick="downloadBackup()">
                                    <span class="glyphicon glyphicon-download-alt"></span> <span data-i18n="admin.download_backup_btn">Baixar Backup (.sql)</span>
                                </button>
                                <hr>
                                <p class="text-muted" style="font-size:12px;" data-i18n="admin.save_server_hint">Ou salve diretamente no servidor:</p>
                                <button class="btn btn-default btn-block" id="save-server-btn" onclick="saveBackupToServer()">
                                    <span class="glyphicon glyphicon-floppy-disk"></span> <span data-i18n="admin.save_server_btn">Salvar Backup no Servidor</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Restaurar por upload -->
                    <div class="col-md-6">
                        <div class="panel panel-warning">
                            <div class="panel-heading">
                                <h3 class="panel-title">
                                    <span class="glyphicon glyphicon-cloud-upload"></span> <span data-i18n="admin.restore_file_title">Restaurar de Arquivo</span>
                                </h3>
                            </div>
                            <div class="panel-body">
                                <div class="alert alert-danger" style="font-size:13px;">
                                    <span class="glyphicon glyphicon-warning-sign"></span>
                                    <strong data-i18n="admin.restore_warning_label">Atenção:</strong> <span data-i18n="admin.restore_warning_text">Restaurar substitui todos os dados atuais. Faça um backup antes de continuar.</span>
                                </div>
                                <p class="text-muted" style="font-size:12px">
                                    <span class="glyphicon glyphicon-shield"></span>
                                    Antes de restaurar, o sistema grava automaticamente um backup de segurança do estado atual.
                                    Se a restauração falhar, o banco volta sozinho a esse estado.
                                </p>
                                <div class="form-group">
                                    <label data-i18n-html="admin.backup_file_label">Arquivo <code>.sql</code> de backup</label>
                                    <input type="file" id="backup-file-input" accept=".sql" class="form-control">
                                </div>
                                <button class="btn btn-warning btn-block" onclick="restoreFromUpload()">
                                    <span class="glyphicon glyphicon-upload"></span> <span data-i18n="admin.restore_file_btn">Restaurar do Arquivo</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Lista de backups no servidor -->
                <div class="panel panel-default">
                    <div class="panel-heading">
                        <h3 class="panel-title">
                            <span class="glyphicon glyphicon-list"></span> <span data-i18n="admin.saved_backups_title">Backups Salvos no Servidor</span>
                            <button class="btn btn-xs btn-default pull-right" onclick="loadBackupList()">
                                <span class="glyphicon glyphicon-refresh"></span> <span data-i18n="admin.refresh">Atualizar</span>
                            </button>
                        </h3>
                    </div>
                    <div class="panel-body" id="backup-list-container">
                        <p class="text-muted" data-i18n="admin.select_tab_hint">Selecione a aba para carregar a lista...</p>
                    </div>
                </div>

            </div>

        </div>

    </div>

    <!-- Confirmar restauração -->
    <div class="modal fade" id="restoreConfirmModal" data-backdrop="static">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header" style="background:#f2dede">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title text-danger"><span class="glyphicon glyphicon-warning-sign"></span> Confirmar restauração do banco</h4>
                </div>
                <div class="modal-body">
                    <p>Origem: <strong id="restore-source-label"></strong></p>
                    <ul style="padding-left:18px">
                        <li>Todos os dados atuais (usuários, turmas, resultados, conversas do Tutor IA…) serão substituídos pelos do backup.</li>
                        <li>Usuários e senhas voltam a ser os do backup. Se a sua conta não existir nele, você perde o acesso.</li>
                        <li>Todas as sessões abertas são encerradas. Será preciso entrar de novo.</li>
                        <li>Um backup de segurança do estado atual é gravado antes, automaticamente.</li>
                    </ul>
                    <div class="form-group">
                        <label for="restore-confirm-input">Para confirmar, digite <code>RESTAURAR</code>:</label>
                        <input type="text" id="restore-confirm-input" class="form-control" autocomplete="off">
                    </div>
                    <div id="restore-progress" class="alert alert-info" style="display:none">
                        <span class="glyphicon glyphicon-refresh spinning"></span>
                        Restaurando… não feche esta página (pode levar alguns minutos).
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-default" data-dismiss="modal" id="restore-cancel-btn">Cancelar</button>
                    <button type="button" class="btn btn-danger" id="restore-confirm-btn" disabled>
                        <span class="glyphicon glyphicon-repeat"></span> Restaurar agora
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Create User Modal -->
    <div class="modal fade" id="createUserModal">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                    <h4 class="modal-title" data-i18n="admin.new_user_modal_title">Criar Novo Usuário</h4>
                </div>
                <form id="createUserForm">
                    <div class="modal-body">
                        <div class="form-group">
                            <label data-i18n="admin.full_name_label">Nome Completo</label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label data-i18n="admin.email_label">Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label data-i18n="admin.username_label">Usuário</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label data-i18n="admin.password_label">Senha</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label data-i18n="admin.role_label">Função</label>
                            <select name="role" class="form-control" required>
                                <option value="student">Estudante</option>
                                <option value="professor" data-i18n="admin.role_professor">Professor</option>
                                <option value="diretor_pedagogico">Diretor Pedagógico</option>
                                <option value="admin" data-i18n="admin.role_admin">Administrador</option>
                                <option value="super_admin" data-i18n="admin.role_super_admin">Super Administrador</option>
                            </select>
                        </div>
                        <div class="form-group" id="create-modalidade-group">
                            <label>Modalidade do estudante</label>
                            <select name="modalidade_acesso" class="form-control">
                                <option value="independente">Independente (sem turma)</option>
                                <option value="turma">Vinculado a uma turma (gerido pelo professor)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal" data-i18n="common.cancel">Cancelar</button>
                        <button type="submit" class="btn btn-primary" data-i18n="admin.create_user_btn">Criar Usuário</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Configuração das rotas do backend CI3 -->
    <script>
        window.IFR_API = {
            admin:   '<?php echo app_url("admin/"); ?>',
            diretor: '<?php echo app_url("diretor/"); ?>',
            auth:    '<?php echo app_url("auth/"); ?>',
            api:     '<?php echo app_url("api/"); ?>'
        };
        window.IFR_MODE = '<?php echo $isDiretor ? 'diretor' : 'admin'; ?>';
    </script>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>
    <script src="<?php echo static_url('js/i18n/translations.js?v=27'); ?>"></script>
    <script src="<?php echo static_url('js/i18n/i18n.js?v=2'); ?>"></script>
    <script src="<?php echo static_url('js/admin-dashboard.js?v=6'); ?>"></script>
    <script src="https://d3js.org/d3.v7.min.js"></script>
    <script src="<?php echo static_url('js/grafos/knowledge-graph-d3.js?v=6'); ?>"></script>
    <script src="<?php echo static_url('js/admin-analytics.js?v=3'); ?>"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            loadAdminData();
            initAdminAnalytics();
        });
        function showCreateUserModal() { $('#createUserModal').modal('show'); }
        function switchLang(lang) {
            i18n.setLang(lang);
            // Grafos (Conceito/Pré-requisito/Erro e Rede Bayesiana) são desenhados via
            // D3, sem data-i18n — re-renderiza pra pegar o idioma novo.
            if (typeof loadAdminAnalyticsTab === 'function') {
                loadAdminAnalyticsTab('neo4j-graph');
                loadAdminAnalyticsTab('bayesian');
            }
        }
        function logout() {
            fetch(window.IFR_API.auth + 'logout', {method:'POST', credentials:'include'})
                .finally(() => window.location.href = '<?php echo static_url("login.html"); ?>');
        }
    </script>

    <style>
        .lang-sw{position:fixed;top:0;right:0;z-index:999;background:rgba(0,0,0,.45);padding:3px 10px;border-radius:0 0 0 8px}
        .lang-sw a{color:rgba(255,255,255,.7);font-size:17px;text-decoration:none;margin:0 2px}
        .lang-sw a:hover{color:#fff}
    </style>
    <div class="lang-sw">
        <a href="javascript:void(0)" onclick="switchLang('pt')">🇧🇷</a>
        <a href="javascript:void(0)" onclick="switchLang('en')">🇺🇸</a>
        <a href="javascript:void(0)" onclick="switchLang('fr')">🇫🇷</a>
        <a href="javascript:void(0)" onclick="switchLang('es')">🇪🇸</a>
        <a href="javascript:void(0)" onclick="switchLang('it')">🇮🇹</a>
    </div>

</body>
</html>
