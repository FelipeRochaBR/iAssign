<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trilha das Conquistas - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/graph-kt.css?v=16'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-nav.css?v=5'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-filters.css?v=1'); ?>">
</head>
<body class="prof-page">
    <?php $this->load->view('professor/_nav', ['professor' => $professor, 'activeMenu' => 'trail']); ?>

    <main class="container prof-page-main">
        <header class="prof-page-header">
            <h1 data-i18n="nav.trail">Trilha das Conquistas</h1>
            <p>Acompanhe a trilha de aprendizagem de cada aluno das turmas em que você leciona.</p>
        </header>

        <?php $this->load->view('professor/_student_filters'); ?>

        <div class="prof-content" id="trilha-root" aria-live="polite"></div>
    </main>

    <script>
        window.IFR_API = {
            professor: '<?php echo app_url("professor/"); ?>',
            auth: '<?php echo app_url("auth/"); ?>',
            shared: '<?php echo app_url(""); ?>'
        };
    </script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>
    <script src="<?php echo static_url('js/i18n/translations.js?v=31'); ?>"></script>
    <script src="<?php echo static_url('js/i18n/i18n.js?v=2'); ?>"></script>
    <script src="https://unpkg.com/react@18.3.1/umd/react.production.min.js"></script>
    <script src="https://unpkg.com/react-dom@18.3.1/umd/react-dom.production.min.js"></script>
    <script src="https://unpkg.com/htm@3.1.1/dist/htm.umd.js"></script>
    <script src="https://d3js.org/d3.v7.min.js"></script>
    <script src="<?php echo static_url('js/trail-stages.js?v=5'); ?>"></script>
    <script src="<?php echo static_url('js/graph-kt-app.js?v=24'); ?>"></script>
    <script src="<?php echo static_url('js/professor-student-filter.js?v=3'); ?>"></script>
    <script>
        (function () {
            var root = null;
            var holder = document.getElementById('trilha-root');

            function clear() {
                if (root) { try { root.unmount(); } catch (e) { /* já desmontado */ } root = null; }
                holder.innerHTML = '';
            }

            function show(ctx) {
                clear();
                if (!window.GraphKT) {
                    holder.innerHTML = '<div class="alert alert-danger">Não foi possível carregar a trilha (React indisponível). Recarregue a página.</div>';
                    return;
                }
                var node = document.createElement('div');
                holder.appendChild(node);
                if (!ctx.studentId) {
                    // sem aluno: visão coletiva da turma escolhida, ou de todas as turmas (Ano/Semestre limitam)
                    var f = ProfStudentFilter.current();
                    root = GraphKT.mountClass(node, {
                        apiBase: '<?php echo app_url("api/graph_kt/"); ?>',
                        gameUrl: '<?php echo static_url("index.html"); ?>',
                        filtered: true, classId: ctx.classId || '', schoolYear: f.year, semester: f.semester
                    });
                    return;
                }
                root = GraphKT.mountStudent(node, {
                    apiBase: '<?php echo app_url("api/graph_kt/"); ?>',
                    studentId: ctx.studentId,
                    audience: 'professor',
                    gameUrl: '<?php echo static_url("index.html"); ?>'
                });
            }

            window.refreshData = function () { ProfStudentFilter.reapply(); };
            document.addEventListener('DOMContentLoaded', function () {
                ProfStudentFilter.init({ onApply: show, allowAll: true });
            });
        })();
    </script>
</body>
</html>
