/**
 * Análise Global / Rede Bayesiana - Dashboard do Admin
 * LInE - Free Education, Private Data
 */

const adminAnalyticsUserData = (() => {
    try {
        return JSON.parse(localStorage.getItem('user_data') || '{}');
    } catch (e) {
        return {};
    }
})();

let adminAnalyticsActiveTab = 'class-errors';

function gameLabelAA(name) {
    const labels = {
        squareOne: 'Quadrado I', circleOne: 'Círculo I', squareTwo: 'Quadrado II',
        squareThree: 'Quadrado III', squareFour: 'Quadrado IV',
        planeOne: 'Plano I', mixedOne: 'Misto I',
    };
    return labels[name] || String(name || '').replace(/([a-z])([A-Z])/g, '$1 $2');
}

function adminAnalyticsFetch(action, extraParams) {
    const params = new URLSearchParams(Object.assign({}, currentAdminAnalyticsFilters(), extraParams || {}));
    const route = action.replace(/-/g, '_');
    const qs = params.toString();
    const url = window.IFR_API.admin + `analytics/${route}` + (qs ? `?${qs}` : '');
    return fetch(url, {
        headers: { 'Authorization': `Bearer ${adminAnalyticsUserData.session_token}` }
    }).then(r => r.json());
}

function currentAdminAnalyticsFilters() {
    const filters = {};
    const ids = {
        class_id: 'aaf-class', school_year: 'aaf-year', semester: 'aaf-semester',
        student_id: 'aaf-student', professor_id: 'aaf-professor', game_name: 'aaf-game', operator: 'aaf-operator'
    };
    Object.keys(ids).forEach(function(key) {
        const el = document.getElementById(ids[key]);
        if (el && el.value) filters[key] = el.value;
    });
    return filters;
}

function initAdminAnalytics() {
    loadAdminAnalyticsFilters();

    document.getElementById('aaf-apply').addEventListener('click', function() {
        loadAdminAnalyticsTab(adminAnalyticsActiveTab);
    });

    document.querySelectorAll('#admin-analytics-tabs a[data-atab]').forEach(function(link) {
        link.addEventListener('click', function() {
            adminAnalyticsActiveTab = this.getAttribute('data-atab');
            loadAdminAnalyticsTab(adminAnalyticsActiveTab);
        });
    });

    const recomputeBtn = document.getElementById('aaf-recompute-bayesian');
    if (recomputeBtn) {
        recomputeBtn.addEventListener('click', recomputeBayesianNetwork);
    }

    loadAdminAnalyticsTab(adminAnalyticsActiveTab);
}

function loadAdminAnalyticsFilters() {
    adminAnalyticsFetch('filters').then(function(resp) {
        if (!resp.success) return;
        const d = resp.data;
        const allLabel = (window.i18n && i18n.t('common.all')) || 'Todos';

        document.getElementById('aaf-class').innerHTML = `<option value="">${allLabel}</option>` +
            d.classes.map(c => `<option value="${c.id}">${escapeHtmlAA(c.name)} (${c.school_year}/${c.semester}) — ${escapeHtmlAA(c.professor_name)}</option>`).join('');

        document.getElementById('aaf-year').innerHTML = `<option value="">${allLabel}</option>` +
            d.school_years.map(y => `<option value="${y}">${y}</option>`).join('');

        document.getElementById('aaf-student').innerHTML = `<option value="">${allLabel}</option>` +
            d.students.map(s => `<option value="${s.id}">${escapeHtmlAA(s.full_name)}</option>`).join('');

        document.getElementById('aaf-professor').innerHTML = `<option value="">${allLabel}</option>` +
            d.professors.map(p => `<option value="${p.id}">${escapeHtmlAA(p.full_name)}</option>`).join('');

        document.getElementById('aaf-game').innerHTML = `<option value="">${allLabel}</option>` +
            d.game_names.map(g => `<option value="${escapeHtmlAA(g)}">${escapeHtmlAA(gameLabelAA(g))}</option>`).join('');

        document.getElementById('aaf-operator').innerHTML = `<option value="">${allLabel}</option>` +
            d.operators.map(o => `<option value="${o}">${escapeHtmlAA(o)}</option>`).join('');
    });
}

function loadAdminAnalyticsTab(tab) {
    if (tab === 'class-errors') {
        showAdminAnalyticsLoading('admin-class-errors-container');
        adminAnalyticsFetch('class-errors').then(function(resp) {
            if (!resp.success) { showAdminAnalyticsError('admin-class-errors-container', resp.message); return; }
            document.getElementById('admin-class-errors-container').innerHTML = '';
            renderErrorBars('admin-class-errors-container', resp.data);
        });
    } else if (tab === 'student-compare') {
        showAdminAnalyticsLoading('admin-student-compare-container');
        adminAnalyticsFetch('student-errors').then(function(resp) {
            if (!resp.success) { showAdminAnalyticsError('admin-student-compare-container', resp.message); return; }
            document.getElementById('admin-student-compare-container').innerHTML = '';
            renderStudentComparisonChart('admin-student-compare-container', resp.data);
        });
    } else if (tab === 'repeated-errors') {
        showAdminAnalyticsLoading('admin-repeated-errors-container');
        adminAnalyticsFetch('repeated-errors').then(function(resp) {
            if (!resp.success) { showAdminAnalyticsError('admin-repeated-errors-container', resp.message); return; }
            document.getElementById('admin-repeated-errors-container').innerHTML = '';
            renderRepeatedErrorsChart('admin-repeated-errors-container', resp.data);
        });
    } else if (tab === 'neo4j-graph') {
        loadAdminNeo4jGraphTab();
    } else if (tab === 'bayesian') {
        showAdminAnalyticsLoading('admin-bayesian-container');
        const classId = document.getElementById('aaf-class').value;
        const params = new URLSearchParams();
        if (classId) params.set('class_id', classId);
        const qs = params.toString();
        fetch(window.IFR_API.api + 'knowledge_graph/bayesian' + (qs ? `?${qs}` : ''), { credentials: 'include' })
            .then(r => r.json())
            .then(function(resp) {
                if (!resp.success) { showAdminAnalyticsError('admin-bayesian-container', resp.message); return; }
                document.getElementById('admin-bayesian-container').innerHTML = '';
                renderBayesianNetwork('admin-bayesian-container', resp.data);
            });
    } else if (tab === 'performance-evolution') {
        showAdminAnalyticsLoading('admin-errors-evolution-container');
        showAdminAnalyticsLoading('admin-hits-evolution-container');
        adminAnalyticsFetch('performance-evolution').then(function(resp) {
            if (!resp.success) {
                showAdminAnalyticsError('admin-errors-evolution-container', resp.message);
                showAdminAnalyticsError('admin-hits-evolution-container', resp.message);
                return;
            }
            document.getElementById('admin-errors-evolution-container').innerHTML = '';
            document.getElementById('admin-hits-evolution-container').innerHTML = '';
            renderPerformanceLineChart('admin-errors-evolution-container', resp.data, 'errors', {
                color: '#e53935', title: 'Erros por ano', emptyMessage: 'Nenhum registro de erro encontrado no período filtrado.'
            });
            renderPerformanceLineChart('admin-hits-evolution-container', resp.data, 'hits', {
                color: '#43a047', title: 'Acertos por ano', emptyMessage: 'Nenhum registro de acerto encontrado no período filtrado.'
            });
        });
    } else if (tab === 'diagnostic') {
        renderAdminDiagControls();
        loadAdminDiagnostic(false);
    }
}

// ── Conceitos e Pré-requisitos (Neo4j) — mesmo padrão da aba equivalente do
//    professor (js/professor-analytics.js), escopado ao aluno selecionado no
//    filtro #aaf-student já existente em todas as abas.
function loadAdminNeo4jGraphTab() {
    const container = document.getElementById('admin-neo4j-graph-container');
    if (!container) return;
    const studentId = document.getElementById('aaf-student').value;
    const panel = document.getElementById('node-info-panel');
    if (panel) { panel.style.display = 'none'; panel.innerHTML = ''; }

    if (!studentId) {
        container.innerHTML = '<div class="alert alert-warning" style="margin:20px">Selecione um aluno no filtro acima para ver seus conceitos, pré-requisitos e erros.</div>';
        return;
    }

    showAdminAnalyticsLoading('admin-neo4j-graph-container');
    fetch(window.IFR_API.api + 'neo4j_tutor/graph?student_id=' + encodeURIComponent(studentId), { credentials: 'include' })
        .then(r => r.json())
        .then(resp => {
            if (!resp.success) { showAdminAnalyticsError('admin-neo4j-graph-container', resp.message); return; }
            container.innerHTML = '';
            renderKnowledgeGraph('admin-neo4j-graph-container', resp.data.nodes, resp.data.edges, null, resp.data.mastery,
                resp.data.error_nodes, resp.data.error_edges, resp.data.graph_kt);
        })
        .catch(e => showAdminAnalyticsError('admin-neo4j-graph-container', 'Erro de rede: ' + e.message));
}

// ── Diagnóstico IA (reaproveita apiFetch/escapeHtml de knowledge-graph-d3.js;
//    escopo = turma selecionada no filtro, ou sistema inteiro se nenhuma) ────
function diagScopeAdmin() {
    const classId = document.getElementById('aaf-class').value;
    return classId ? { scope_type: 'class', scope_id: classId } : { scope_type: 'system' };
}

function renderAdminDiagControls() {
    const box = document.getElementById('admin-diag-controls');
    if (!box) return;
    box.innerHTML = '<button type="button" class="btn btn-primary btn-sm" id="admin-diag-refresh-btn">' +
        '<span class="glyphicon glyphicon-refresh"></span> Gerar/Atualizar diagnóstico</button>' +
        '<span style="font-size:12px;color:#888;margin-left:8px" id="admin-diag-meta"></span>';
    document.getElementById('admin-diag-refresh-btn').addEventListener('click', () => loadAdminDiagnostic(true));
}

function loadAdminDiagnostic(force) {
    const scope = diagScopeAdmin();
    const content = document.getElementById('admin-diag-content');
    if (!content) return;
    content.innerHTML = '<div class="alert alert-info"><span class="spinner glyphicon glyphicon-refresh"></span> Gerando diagnóstico com IA (pode levar até um minuto)...</div>';

    const params = Object.assign({ action: 'diagnostic' }, scope);
    if (force) params.force = 'true';

    apiFetch(params).then(resp => {
        if (!resp.success) {
            const isUnavailable = (resp.error && resp.error.code === 'LLM_UNAVAILABLE') || /indispon/i.test(resp.message || '');
            content.innerHTML = `<div class="alert alert-${isUnavailable ? 'warning' : 'danger'}">${escapeHtml(resp.message || (resp.error && resp.error.message) || 'Erro ao gerar diagnóstico')}</div>`;
            return;
        }
        const d = resp.data;
        const meta = document.getElementById('admin-diag-meta');
        if (meta) meta.textContent = d.cached ? `(em cache, gerado em ${d.generated_at})` : `(gerado agora, ${d.model_used || ''})`;
        content.innerHTML = `
            <h4>Diagnóstico</h4>
            <p style="white-space:pre-wrap">${d.diagnosis ? escapeHtml(d.diagnosis) : '<em>Sem diagnóstico disponível ainda.</em>'}</p>
            ${d.recommendations ? `<h4>Recomendações</h4><p style="white-space:pre-wrap">${escapeHtml(d.recommendations)}</p>` : ''}`;
    }).catch(e => {
        content.innerHTML = `<div class="alert alert-danger">Erro de rede: ${escapeHtml(e.message)}</div>`;
    });
}

function recomputeBayesianNetwork() {
    const btn = document.getElementById('aaf-recompute-bayesian');
    const original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="glyphicon glyphicon-refresh spinning"></span> Recalculando...';

    fetch(window.IFR_API.admin + 'analytics/bayesian_recompute', {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${adminAnalyticsUserData.session_token}` }
    })
    .then(r => r.json())
    .then(function(resp) {
        btn.disabled = false;
        btn.innerHTML = original;
        const status = document.getElementById('aaf-recompute-status');
        if (resp.success) {
            status.textContent = `Concluído: ${resp.data.pairs_computed} pares calculados em ${resp.data.classes_processed} turmas.`;
            status.className = 'text-success';
            if (adminAnalyticsActiveTab === 'bayesian') loadAdminAnalyticsTab('bayesian');
        } else {
            status.textContent = 'Erro: ' + resp.message;
            status.className = 'text-danger';
        }
    })
    .catch(function() {
        btn.disabled = false;
        btn.innerHTML = original;
        const status = document.getElementById('aaf-recompute-status');
        status.textContent = 'Erro de conexão ao recalcular.';
        status.className = 'text-danger';
    });
}

function showAdminAnalyticsLoading(containerId) {
    const el = document.getElementById(containerId);
    const label = (window.i18n && i18n.t('common.loading')) || 'Carregando...';
    if (el) el.innerHTML = `<div class="alert alert-info" style="margin:20px">${label}</div>`;
}

function showAdminAnalyticsError(containerId, message) {
    const el = document.getElementById(containerId);
    if (el) el.innerHTML = `<div class="alert alert-danger" style="margin:20px">${escapeHtmlAA(message)}</div>`;
}

function escapeHtmlAA(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
}
