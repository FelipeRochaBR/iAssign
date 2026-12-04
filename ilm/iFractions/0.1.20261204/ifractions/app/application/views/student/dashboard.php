<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iFrações - Painel do aluno</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/ifr-charts.css?v=1'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/student-dashboard.css?v=21'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/student-dashboard-v2.css?v=3'); ?>">
</head>
<body class="sd-body sd2-body">

    <!-- Menu geral (o mesmo do grafo-conhecimento.html e do tutor-ia.html) -->
    <nav class="navbar navbar-default">
        <div class="container">
            <div class="navbar-header">
                <span class="navbar-brand ifr-brand">iFractions game :: by LInE</span>
            </div>
            <ul class="nav navbar-nav navbar-right sd-menu">
                <li><a href="<?php echo static_url('index.html'); ?>"><span class="glyphicon glyphicon-play"></span> <span data-i18n="nav.play">Jogar</span></a></li>
                <li><a href="<?php echo static_url('index.html#gerar'); ?>" title="Gera exercícios do jogo a partir da sua Trilha das Conquistas"><span class="glyphicon glyphicon-plus-sign"></span> <span data-i18n="nav.generate_exercise">Gerar novos exercícios</span></a></li>
                <li><a href="<?php echo static_url('grafo-conhecimento.html#trilha'); ?>"><span class="glyphicon glyphicon-road"></span> <span data-i18n="nav.trail">Trilha das Conquistas</span></a></li>
                <li><a href="<?php echo static_url('grafo-conhecimento.html#erros'); ?>"><span class="glyphicon glyphicon-stats"></span> <span data-i18n="nav.error_analysis">Análise de erros</span></a></li>
                <li><a href="<?php echo static_url('grafo-conhecimento.html#historico'); ?>"><span class="glyphicon glyphicon-time"></span> <span data-i18n="nav.learning_history">Histórico de Aprendizagem</span></a></li>
                <li><a href="<?php echo static_url('tutor-ia.html'); ?>"><span class="glyphicon glyphicon-comment"></span> <span data-i18n="nav.tutor_ia">Tutor IA</span></a></li>
                <li class="active" id="dashboard-link"><a href="<?php echo app_url('student/dashboard'); ?>" id="dash-link"><span class="glyphicon glyphicon-th-large"></span> <span data-i18n="nav.dashboard">Dashboard</span></a></li>
                <li><a href="#" onclick="logout(); return false;"><span class="glyphicon glyphicon-log-out"></span> <span data-i18n="nav.logout">Sair</span></a></li>
            </ul>
        </div>
    </nav>

    <main class="container sd-wrap">
<?php
        $sdName = $student['full_name'];
        $sdFirst = trim(strtok($sdName, ' ')) ?: $sdName; // «Olá, <primeiro nome de quem entrou>»
        $sdErrorsUrl = static_url('grafo-conhecimento.html#erros');
        $sdTrailUrl = static_url('grafo-conhecimento.html#trilha');
        $sdTutorUrl = static_url('tutor-ia.html');
        $this->load->view('student/_dashboard_v2', compact('sdName', 'sdFirst', 'sdErrorsUrl', 'sdTrailUrl', 'sdTutorUrl'));
        ?>
    </main>

    <script>
        window.IFR_API = {
            student: '<?php echo app_url("student/"); ?>',
            auth:    '<?php echo app_url("auth/"); ?>',
            graphKt: '<?php echo app_url("api/graph_kt/"); ?>',
            game:    '<?php echo static_url("index.html"); ?>',
            login:   '<?php echo static_url("login.html"); ?>'
        };
    </script>
    <script src="<?php echo static_url('js/i18n/translations.js?v=31'); ?>"></script>
    <script src="<?php echo static_url('js/i18n/i18n.js?v=2'); ?>"></script>
    <script src="<?php echo static_url('js/navbar-toggle.js'); ?>"></script>
    <script src="<?php echo static_url('js/charts/ifr-charts.js?v=2'); ?>"></script>
    <script src="<?php echo static_url('js/ifr-speech.js?v=1'); ?>"></script>
    <script src="<?php echo static_url('js/dashboard/student-home-v2.js?v=3'); ?>"></script>
</body>
</html>

