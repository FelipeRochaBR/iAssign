<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Desempenho individual - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/graph-kt.css?v=6'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-nav.css?v=5'); ?>">
    <style>
        body { background: #f5f7fa; }
        .student-performance-main { margin: 28px auto 48px; }
        .student-performance-header { margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid #e3e8ef; }
        .student-performance-header h1 { margin: 0; color: #1b2437; font-size: 26px; font-weight: 700; }
        .student-performance-header p { margin: 6px 0 0; color: #6b778c; }
        .student-performance-content { padding: 14px; background: #fff; border: 1px solid #e3e8ef; border-radius: 12px; box-shadow: 0 2px 8px rgba(16,24,40,.05); }
        @media (max-width: 767px) {
            .student-performance-main { margin-top: 18px; }
            .student-performance-content { padding: 8px; }
        }
    </style>
</head>
<body>
    <?php $this->load->view('professor/_nav', [
        'professor' => $professor,
        'activeMenu' => 'student-performance',
        'selectedStudentId' => $studentId,
    ]); ?>

    <main class="container student-performance-main">
        <header class="student-performance-header">
            <h1>Desempenho individual</h1>
            <p>Aluno: <strong data-professor-selected-student-name><?php echo htmlspecialchars($studentName ?? '', ENT_QUOTES, 'UTF-8'); ?></strong>
                · <a href="<?php echo app_url('professor/trilha'); ?>">escolher outro aluno na Trilha Adaptativa</a></p>
        </header>
        <section id="professor-student-map" class="student-performance-content" aria-live="polite">
            <div class="alert alert-info">Carregando o mapa individual...</div>
        </section>
    </main>

    <script>
        window.IFR_API = {
            professor: '<?php echo app_url("professor/"); ?>',
            auth: '<?php echo app_url("auth/"); ?>',
            shared: '<?php echo app_url(""); ?>'
        };
        document.addEventListener('DOMContentLoaded', function() {
            var root = document.getElementById('professor-student-map');
            if (!window.GraphKT) {
                root.innerHTML = '<div class="alert alert-danger">Não foi possível iniciar o mapa de aprendizagem.</div>';
                return;
            }
            GraphKT.mountStudent('professor-student-map', {
                apiBase: '<?php echo app_url("api/graph_kt/"); ?>',
                studentId: <?php echo (int) $studentId; ?>,
                audience: 'professor',
                gameUrl: '<?php echo static_url("index.html"); ?>'
            });
        });
    </script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>
    <script src="https://unpkg.com/react@18.3.1/umd/react.production.min.js"></script>
    <script src="https://unpkg.com/react-dom@18.3.1/umd/react-dom.production.min.js"></script>
    <script src="https://unpkg.com/htm@3.1.1/dist/htm.umd.js"></script>
    <script src="<?php echo static_url('js/graph-kt-app.js?v=14'); ?>"></script>
</body>
</html>
