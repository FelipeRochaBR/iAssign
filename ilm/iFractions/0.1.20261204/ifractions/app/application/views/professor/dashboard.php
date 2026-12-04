<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Professor - iFrações</title>
    <link rel="stylesheet" href="<?php echo static_url('style/bootstrap/bootstrap.min.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/IFractions.css'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-nav.css?v=5'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/professor-filters.css?v=1'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/ifr-charts.css?v=1'); ?>">
    <link rel="stylesheet" href="<?php echo static_url('style/student-dashboard.css?v=21'); ?>">
    <style>
        /* o dashboard do estudante tem fundo próprio; aqui vale o fundo das páginas do professor */
        body.sd-body { background: #f5f7fa; }
        .prof-dash-main { margin-top: 28px; margin-bottom: 48px; }
        .prof-dash-main .filter-panel { margin-bottom: 18px; }
        .prof-annual-performance { margin-bottom: 18px; }
        .prof-overview { margin-bottom: 22px; }
        .prof-overview-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 18px; }
        .prof-overview-kpi {
            --kpi: #1565c0; --kpi-soft: #e3edfd;
            display: flex; align-items: center; gap: 12px; min-width: 0; padding: 10px 14px;
            background: #fff; border: 1px solid #e3e8ef; border-left: 4px solid var(--kpi);
            border-radius: 10px; box-shadow: 0 1px 2px rgba(16,24,40,.05);
        }
        .prof-overview-icon {
            display: grid; place-items: center; flex: none; width: 38px; height: 38px;
            border-radius: 10px; background: var(--kpi-soft); color: var(--kpi); font-size: 17px;
        }
        .prof-overview-value { color: #1b2437; font-size: 24px; font-weight: 800; line-height: 1.15; font-variant-numeric: tabular-nums; }
        .prof-overview-label { margin-top: 2px; color: #6b778c; font-size: 12px; }
        .prof-kpi-green { --kpi: #2e9e5b; --kpi-soft: #e3f4ea; }
        .prof-kpi-teal { --kpi: #00897b; --kpi-soft: #def3f0; }
        .prof-kpi-orange { --kpi: #ef7d00; --kpi-soft: #fdeedb; }
        .prof-classes-heading { display: flex; align-items: center; justify-content: space-between; margin: 0 0 10px; }
        .prof-classes-heading h2 { margin: 0; color: #1b2437; font-size: 18px; font-weight: 700; }
        .prof-class-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 12px; }
        .prof-class-card { min-width: 0; padding: 14px; background: #fff; border: 1px solid #e3e8ef; border-left: 4px solid #1565c0; border-radius: 10px; }
        .prof-class-heading { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
        .prof-class-card h3 { margin: 0 0 10px; color: #263238; font-size: 16px; font-weight: 700; overflow-wrap: anywhere; }
        .prof-class-meta, .prof-class-stats { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
        .prof-class-stats { margin-top: 10px; color: #607d8b; font-size: 12px; }
        .prof-class-stats span { padding: 4px 8px; background: #f5f7fa; border-radius: 14px; }
        .prof-class-inactive { border-left-color: #90a4ae; }
        @media (max-width: 991px) { .prof-overview-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 480px) { .prof-overview-kpis { grid-template-columns: minmax(0, 1fr); } }
    </style>
</head>
<body class="sd-body prof-page">
    <?php $this->load->view('professor/_nav', ['professor' => $professor, 'activeMenu' => 'dashboard']); ?>

    <main class="container prof-dash-main">
        <?php $this->load->view('professor/_student_filters'); ?>

        <section class="prof-overview" aria-label="Resumo das turmas">
            <div class="prof-overview-kpis">
                <div class="prof-overview-kpi">
                    <span class="prof-overview-icon glyphicon glyphicon-list-alt" aria-hidden="true"></span>
                    <div><div class="prof-overview-value" id="total-classes">—</div><div class="prof-overview-label" data-i18n="prof.classes">Turmas</div></div>
                </div>
                <div class="prof-overview-kpi prof-kpi-green">
                    <span class="prof-overview-icon glyphicon glyphicon-education" aria-hidden="true"></span>
                    <div><div class="prof-overview-value" id="total-students">—</div><div class="prof-overview-label" data-i18n="prof.students">Alunos</div></div>
                </div>
                <div class="prof-overview-kpi prof-kpi-teal">
                    <span class="prof-overview-icon glyphicon glyphicon-pencil" aria-hidden="true"></span>
                    <div><div class="prof-overview-value" id="total-exercises">—</div><div class="prof-overview-label" data-i18n="prof.total_exercises">Exercícios</div></div>
                </div>
                <div class="prof-overview-kpi prof-kpi-orange">
                    <span class="prof-overview-icon glyphicon glyphicon-stats" aria-hidden="true"></span>
                    <div><div class="prof-overview-value" id="avg-performance">—</div><div class="prof-overview-label" data-i18n="prof.avg_performance">Desempenho Médio</div></div>
                </div>
            </div>
            <div class="prof-classes-heading"><h2 data-i18n="prof.classes">Turmas</h2></div>
            <div class="prof-class-grid" id="prof-class-list" aria-live="polite">
                <p class="text-muted">Carregando turmas...</p>
            </div>
        </section>

        <?php
        $sdEyebrow = '';
        $sdName = 'Todas as turmas';
        $sdErrorsUrl = app_url('professor/analise-erros');
        $sdTrailUrl = app_url('professor/trilha');
        $this->load->view('student/_dashboard_body', compact('sdEyebrow', 'sdName', 'sdErrorsUrl', 'sdTrailUrl'));
        ?>

        <!-- Último gráfico da página -->
        <section class="sd-card prof-annual-performance" style="margin-top:18px;margin-bottom:0" aria-labelledby="prof-annual-performance-title">
            <header class="sd-card-head">
                <h2 id="prof-annual-performance-title">Desempenho médio dos alunos por ano</h2>
            </header>
            <p class="sd-muted">Taxa de acerto agregada por ano-calendário de realização dos exercícios.</p>
            <div id="prof-annual-performance-chart" class="sd-chart" aria-live="polite">
                <p class="sd-muted">Carregando…</p>
            </div>
        </section>
    </main>

    <script>
        window.IFR_API = {
            professor: '<?php echo app_url("professor/"); ?>',
            auth: '<?php echo app_url("auth/"); ?>',
            shared: '<?php echo app_url(""); ?>'
        };
        window.IFR_DASH = { mode: 'professor', auto: false }; // os números vêm do filtro (api/graph_kt/dashboard)
    </script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.4.1/js/bootstrap.min.js"></script>
    <script src="<?php echo static_url('js/i18n/translations.js?v=31'); ?>"></script>
    <script src="<?php echo static_url('js/i18n/i18n.js?v=2'); ?>"></script>
    <script src="<?php echo static_url('js/charts/ifr-charts.js?v=3'); ?>"></script>
    <script src="<?php echo static_url('js/ifr-speech.js?v=1'); ?>"></script>
    <script src="<?php echo static_url('js/dashboard/student-home.js?v=26'); ?>"></script>
    <script src="<?php echo static_url('js/professor-student-filter.js?v=3'); ?>"></script>
    <script>
        (function () {
            var requestId = 0;
            var annualRequestId = 0;
            var dashboardUserData = {};
            try { dashboardUserData = JSON.parse(localStorage.getItem('user_data') || '{}'); } catch (e) {}

            function loadAnnualPerformance(ctx, filters) {
                var chartId = ++annualRequestId;
                var params = new URLSearchParams();
                if (ctx.studentId) params.set('student_id', ctx.studentId);
                else if (ctx.classId) params.set('class_id', ctx.classId);
                else {
                    if (filters.year) params.set('school_year', filters.year);
                    if (filters.semester) params.set('semester', filters.semester);
                }

                var chart = document.getElementById('prof-annual-performance-chart');
                chart.innerHTML = '<p class="sd-muted">Carregando…</p>';
                if (!dashboardUserData.session_token) {
                    chart.textContent = 'Sessão expirada. Entre novamente para carregar o desempenho anual.';
                    return;
                }

                var query = params.toString();
                fetch('<?php echo app_url("professor/analytics/performance_evolution"); ?>' + (query ? '?' + query : ''), {
                    headers: { 'Authorization': 'Bearer ' + dashboardUserData.session_token }
                }).then(function (response) {
                    return response.json().then(function (payload) {
                        if (!response.ok || !payload.success || !Array.isArray(payload.data)) {
                            throw new Error(payload.message || 'Não foi possível carregar o desempenho anual.');
                        }
                        return payload.data;
                    });
                }).then(function (rows) {
                    if (chartId !== annualRequestId) return;
                    IfrCharts.line(chart, {
                        labels: rows.map(function (row) { return String(row.year); }),
                        series: [{
                            name: 'Taxa média de acerto',
                            color: '#22a565',
                            values: rows.map(function (row) { return row.hit_rate == null ? null : Number(row.hit_rate); })
                        }],
                        min: 0,
                        max: 100,
                        format: function (value) { return Math.round(value) + '%'; },
                        ariaLabel: 'Taxa média de acerto dos alunos por ano-calendário',
                        emptyMessage: 'Ainda não há exercícios registrados para este filtro.'
                    });
                }).catch(function (error) {
                    if (chartId !== annualRequestId) return;
                    chart.textContent = 'Não foi possível carregar o gráfico: ' + error.message;
                });
            }

            function load(ctx) {
                var id = ++requestId; // só vale a resposta do último filtro escolhido
                var f = ProfStudentFilter.current();
                loadAnnualPerformance(ctx, f);
                var qs = new URLSearchParams();
                if (ctx.studentId) qs.set('student_id', ctx.studentId);
                else if (ctx.classId) qs.set('class_id', ctx.classId);
                else { if (f.year) qs.set('school_year', f.year); if (f.semester) qs.set('semester', f.semester); }

                SdDashboard.loading();
                fetch('<?php echo app_url("api/graph_kt/dashboard"); ?>' + (qs.toString() ? '?' + qs : ''), { credentials: 'include' })
                    .then(function (r) { return r.text().then(function (t) { try { return JSON.parse(t); } catch (e) { throw new Error('resposta inesperada do servidor (HTTP ' + r.status + ')'); } }); })
                    .then(function (resp) {
                        if (id !== requestId) return;
                        if (!resp.success) throw new Error(resp.message || 'Erro');
                        SdDashboard.apply(resp.data);
                    })
                    .catch(function (e) { if (id === requestId) SdDashboard.error('Não foi possível carregar o dashboard: ' + e.message); });
            }

            window.refreshData = function () { ProfStudentFilter.reapply(); };
            document.addEventListener('DOMContentLoaded', function () {
                ProfStudentFilter.init({ onApply: load, allowAll: true });
            });
        })();
    </script>
    <script>
        (function () {
            var u = {}; try { u = JSON.parse(localStorage.getItem('user_data') || '{}'); } catch (e) {}
            var list = document.getElementById('prof-class-list');
            function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
            fetch('<?php echo app_url("professor/classes/list"); ?>', { headers: { 'Authorization': 'Bearer ' + u.session_token } })
                .then(function (r) { return r.json().then(function (p) {
                    if (!r.ok || !p.success || !Array.isArray(p.data)) throw new Error(p.message || 'Não foi possível carregar o resumo das turmas.');
                    return p.data;
                }); })
                .then(function (classes) {
                    var st = 0, ex = 0, hits = 0;
                    classes.forEach(function (c) { st += +c.student_count || 0; ex += +c.total_exercises || 0; hits += +c.total_hits || 0; });
                    document.getElementById('total-classes').textContent = classes.length;
                    document.getElementById('total-students').textContent = st;
                    document.getElementById('total-exercises').textContent = ex;
                    document.getElementById('avg-performance').textContent = ex ? Math.round(hits / ex * 100) + '%' : '—';
                    list.innerHTML = classes.length ? classes.map(function (c) {
                        var active = String(c.is_active) === '1';
                        return '<article class="prof-class-card' + (active ? '' : ' prof-class-inactive') + '">' +
                            '<div class="prof-class-heading"><h3>' + esc(c.name) + '</h3><span class="label ' + (active ? 'label-success' : 'label-default') + '">' + (active ? 'Ativa' : 'Inativa') + '</span></div>' +
                            '<div class="prof-class-meta"><span class="label label-info">' + esc(c.school_year || '—') + ' / ' + (c.semester ? esc(c.semester) + 'º' : '—') + ' sem.</span></div>' +
                            '<div class="prof-class-stats"><span>' + (+c.student_count || 0) + ' aluno(s)</span><span>' + (+c.total_exercises || 0) + ' exercício(s)</span></div></article>';
                    }).join('') : '<p class="text-muted">Nenhuma turma cadastrada ainda.</p>';
                })
                .catch(function (e) { list.innerHTML = '<div class="alert alert-danger">' + esc(e.message) + '</div>'; });
        })();
    </script>
</body>
</html>
