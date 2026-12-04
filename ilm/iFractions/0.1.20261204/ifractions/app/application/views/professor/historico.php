<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Histórico de Aprendizagem - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/graph-kt.css?v=9'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-nav.css?v=5'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-filters.css?v=1'); ?>">
    <style>
        #hist-kg { width: 100%; height: 560px; }
        #node-info-panel {
            display: none; position: fixed; right: 16px; top: 80px; width: 270px; z-index: 100;
            box-shadow: 0 4px 14px rgba(0,0,0,.18); border-radius: 6px; overflow: hidden;
        }
        .kg-node { cursor: pointer; }
        .kg-node:hover circle { filter: brightness(1.15); }
    </style>
</head>
<body class="prof-page">
    <?php $this->load->view('professor/_nav', ['professor' => $professor, 'activeMenu' => 'history']); ?>

    <main class="container prof-page-main">
        <header class="prof-page-header">
            <h1 data-i18n="nav.learning_history">Histórico de Aprendizagem</h1>
            <p>Veja os grafos de conhecimento de todas as turmas, de uma turma ou de cada aluno das turmas em que você leciona.</p>
        </header>

        <?php $this->load->view('professor/_student_filters'); ?>

        <!-- Sem aluno escolhido: visão coletiva da turma (ou de todas as turmas) -->
        <div id="hist-empty" class="prof-content"><div id="hist-class-root"></div></div>

        <div id="hist-body" style="display:none">
            <ul class="nav nav-tabs prof-tabs" id="hist-tabs">
                <li class="active"><a href="#hist-pane-conceitos" data-toggle="tab" data-hist="conceitos"><span class="glyphicon glyphicon-th"></span> Mapa de conceitos</a></li>
                <li><a href="#hist-pane-percurso" data-toggle="tab" data-hist="percurso"><span class="glyphicon glyphicon-map-marker"></span> Mapa do percurso</a></li>
            </ul>
            <div class="tab-content prof-tab-body">
                <div class="tab-pane active" id="hist-pane-conceitos">
                    <div class="prof-graph-box"><div id="hist-kg"></div></div>
                    <div class="alert alert-info" style="margin-top:12px; font-size:12px">
                        <b>Dica:</b> arraste os nós para reorganizar e clique num conceito para ver os detalhes. Losangos vermelhos são erros cometidos,
                        ligados ao conceito de origem; o anel laranja tracejado marca um conceito que é pré-requisito de outro e ainda não foi dominado.
                    </div>
                </div>
                <div class="tab-pane" id="hist-pane-percurso">
                    <div id="hist-map-root"></div>
                </div>
            </div>
        </div>
    </main>

    <div id="node-info-panel"></div>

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
    <script src="https://d3js.org/d3.v7.min.js"></script>
    <script src="<?php echo static_url('js/grafos/knowledge-graph-d3.js?v=6'); ?>"></script>
    <script src="https://unpkg.com/react@18.3.1/umd/react.production.min.js"></script>
    <script src="https://unpkg.com/react-dom@18.3.1/umd/react-dom.production.min.js"></script>
    <script src="https://unpkg.com/htm@3.1.1/dist/htm.umd.js"></script>
    <script src="<?php echo static_url('js/graph-kt-app.js?v=19'); ?>"></script>
    <script src="<?php echo static_url('js/professor-student-filter.js?v=3'); ?>"></script>
    <script>
        (function () {
            var studentId = null;
            var active = 'conceitos';
            var loaded = {};
            var mapRoot = null;
            var classRoot = null;

            function box(id, msg, cls) {
                document.getElementById(id).innerHTML = '<div class="alert alert-' + (cls || 'info') + '" style="margin:20px">' + msg + '</div>';
            }
            function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

            // Mapa de conceitos: mesmo grafo (Neo4j) que o aluno vê, escopado ao aluno escolhido
            function loadConcepts() {
                box('hist-kg', 'Carregando o mapa de conceitos...');
                fetch('<?php echo app_url("api/neo4j_tutor/graph"); ?>?student_id=' + encodeURIComponent(studentId), { credentials: 'include' })
                    .then(function (r) { return r.json(); })
                    .then(function (resp) {
                        if (!resp.success) throw new Error(resp.message || 'Erro ao carregar o grafo');
                        document.getElementById('hist-kg').innerHTML = '';
                        renderKnowledgeGraph('hist-kg', resp.data.nodes, resp.data.edges, null, resp.data.mastery,
                            resp.data.error_nodes, resp.data.error_edges, resp.data.graph_kt);
                    })
                    .catch(function (e) { box('hist-kg', 'Erro: ' + esc(e.message), 'danger'); });
            }

            // Mapa do percurso: grafo de rastreamento individual (BKT + Graph KT)
            function loadPath() {
                if (mapRoot) { try { mapRoot.unmount(); } catch (e) { } mapRoot = null; }
                var holder = document.getElementById('hist-map-root');
                holder.innerHTML = '';
                if (!window.GraphKT || !GraphKT.mountStudentMap) {
                    holder.innerHTML = '<div class="alert alert-danger">Não foi possível carregar o mapa do percurso (React indisponível).</div>';
                    return;
                }
                var node = document.createElement('div');
                holder.appendChild(node);
                mapRoot = GraphKT.mountStudentMap(node, {
                    apiBase: '<?php echo app_url("api/graph_kt/"); ?>',
                    studentId: studentId,
                    audience: 'professor'
                });
            }

            // cada grafo só é desenhado com a aba visível (o D3 mede a largura do espaço)
            function loadActive() {
                if (!studentId || loaded[active]) return; // sem aluno escolhido não há o que carregar
                loaded[active] = true;
                if (active === 'conceitos') loadConcepts(); else loadPath();
            }

            function show(ctx) {
                studentId = ctx.studentId;
                loaded = {};
                document.getElementById('hist-empty').style.display = studentId ? 'none' : '';
                document.getElementById('hist-body').style.display = studentId ? '' : 'none';
                if (classRoot) { try { classRoot.unmount(); } catch (e) { } classRoot = null; }
                if (!studentId) {
                    if (mapRoot) { try { mapRoot.unmount(); } catch (e) { } mapRoot = null; }
                    var holder = document.getElementById('hist-class-root');
                    holder.innerHTML = '';
                    if (!window.GraphKT || !GraphKT.mountClass) {
                        holder.innerHTML = '<div class="alert alert-danger">Não foi possível carregar o histórico coletivo (React indisponível).</div>';
                        return;
                    }
                    var node = document.createElement('div');
                    holder.appendChild(node);
                    var f = ProfStudentFilter.current();
                    classRoot = GraphKT.mountClass(node, {
                        apiBase: '<?php echo app_url("api/graph_kt/"); ?>',
                        gameUrl: '<?php echo static_url("index.html"); ?>',
                        filtered: true, classId: ctx.classId || '', schoolYear: f.year, semester: f.semester
                    });
                    return;
                }
                loadActive();
            }

            document.addEventListener('DOMContentLoaded', function () {
                // Bootstrap 3 avisa a troca de aba por evento do jQuery
                $('#hist-tabs a[data-hist]').on('shown.bs.tab', function () {
                    active = this.getAttribute('data-hist');
                    loadActive();
                });
                window.refreshData = function () { ProfStudentFilter.reapply(); };
                ProfStudentFilter.init({ onApply: show, allowAll: true });
            });
        })();
    </script>
</body>
</html>
