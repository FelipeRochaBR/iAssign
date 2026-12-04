<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tutor IA - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-nav.css?v=5'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/tutor-ia-chat.css?v=15'); ?>">
    <style>
        body { background: #f5f7fa; --tg-top: 16px; } /* o menu do professor não é fixo: o painel gruda perto do topo */
        .prof-tutor-main { margin-top: 28px; margin-bottom: 48px; }
        .prof-tutor-header { margin: 0 0 18px; padding-bottom: 14px; border-bottom: 1px solid #e3e8ef; }
        .prof-tutor-header h1 { margin: 0; color: #1b2437; font-size: 26px; font-weight: 700; }
        .prof-tutor-header p { margin: 6px 0 0; color: #6b778c; }
        .graph-wrap { background: #fff; border-radius: 12px; border: 1px solid #e3e8ef; box-shadow: 0 2px 8px rgba(16,24,40,.05); overflow: hidden; padding: 16px; }
    </style>
    <link rel="stylesheet" href="<?php echo static_url('style/tutor-guided.css?v=1'); ?>">
</head>
<body>
    <?php $this->load->view('professor/_nav', ['professor' => $professor, 'activeMenu' => 'tutor']); ?>

    <main class="container prof-tutor-main">
        <div class="tutor-layout" id="tutor-layout">
            <div class="graph-wrap tutor-chat">
                <div id="tutor-ia-page-container"></div>
            </div>
        </div>
    </main>

    <script>
        window.IFR_API = {
            professor: '<?php echo app_url("professor/"); ?>',
            auth: '<?php echo app_url("auth/"); ?>',
            shared: '<?php echo app_url(""); ?>'
        };
        window.IFR_GRAPH_KT_STUDENT_URL = '<?php echo app_url("api/graph_kt/student"); ?>';
        window.IFR_GAME_URL = '<?php echo static_url("index.html"); ?>';
    </script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>
    <script src="<?php echo static_url('js/i18n/translations.js?v=31'); ?>"></script>
    <script src="<?php echo static_url('js/i18n/i18n.js?v=2'); ?>"></script>
    <script src="<?php echo static_url('js/tutor-figures.js?v=2'); ?>"></script>
<script src="<?php echo static_url('js/ifr-speech.js?v=1'); ?>"></script>
<script src="<?php echo static_url('js/tutor-ia-chat.js?v=23'); ?>"></script>
    <script src="<?php echo static_url('js/fraction-bars.js?v=2'); ?>"></script>
    <script>
        (function () {
            var ud = {};
            try { ud = JSON.parse(localStorage.getItem('user_data') || '{}'); } catch (e) {}
            var params = new URLSearchParams(window.location.search);
            // ?pergunta=… (vindo de outra página): conversa nova com essa pergunta; sai da URL logo em seguida
            var initialQuestion = (params.get('pergunta') || '').slice(0, 600);
            if (initialQuestion) {
                params.delete('pergunta');
                history.replaceState(null, '', location.pathname + (params.toString() ? '?' + params.toString() : ''));
            }

            document.addEventListener('DOMContentLoaded', function () {
                initTutorIaChat({
                    apiBase: '<?php echo app_url("api/tutor_ia/"); ?>',
                    role: 'student', // o tutor do aluno
                    userId: ud.user_id,
                    embedContainerId: 'tutor-ia-page-container',
                    gameUrl: '<?php echo static_url("index.html"); ?>',
                    audio: true,
                    initialQuestion: initialQuestion || null
                });
            });
        })();
    </script>
</body>
</html>
