/**
 * Análise de Erros - Dashboard do Professor
 * LInE - Free Education, Private Data
 */

const analyticsUserData = (() => {
    try {
        return JSON.parse(localStorage.getItem('user_data') || '{}');
    } catch (e) {
        return {};
    }
})();

let analyticsActiveTab = 'class-errors';
let analyticsLoaded = {};

function gameLabelA(name) {
    const labels = {
        squareOne: 'Quadrado I', circleOne: 'Círculo I', squareTwo: 'Quadrado II',
        squareThree: 'Quadrado III', squareFour: 'Quadrado IV',
        planeOne: 'Plano I', mixedOne: 'Misto I',
    };
    return labels[name] || String(name || '').replace(/([a-z])([A-Z])/g, '$1 $2');
}

function analyticsFetch(action, extraParams) {
    const params = new URLSearchParams(Object.assign({}, currentAnalyticsFilters(), extraParams || {}));
    const route = action.replace(/-/g, '_');
    const qs = params.toString();
    const url = window.IFR_API.professor + `analytics/${route}` + (qs ? `?${qs}` : '');
    return fetch(url, {
        headers: { 'Authorization': `Bearer ${analyticsUserData.session_token}` }
    }).then(r => r.json());
}

function currentAnalyticsFilters() {
    const filters = {};
    const classId = document.getElementById('af-class').value;
    const year = document.getElementById('af-year').value;
    const semester = document.getElementById('af-semester').value;
    const student = document.getElementById('af-student').value;
    const game = document.getElementById('af-game').value;
    const operator = document.getElementById('af-operator').value;

    if (classId) filters.class_id = classId;
    if (year) filters.school_year = year;
    if (semester) filters.semester = semester;
    if (student) filters.student_id = student;
    if (game) filters.game_name = game;
    if (operator) filters.operator = operator;
    return filters;
}

function initProfessorAnalytics() {
    loadAnalyticsFilters();

    document.getElementById('af-apply').addEventListener('click', function() {
        analyticsLoaded = {};
        loadAnalyticsTab(analyticsActiveTab);
    });

    document.querySelectorAll('#analytics-tabs a[data-atab]').forEach(function(link) {
        link.addEventListener('click', function() {
            analyticsActiveTab = this.getAttribute('data-atab');
            loadAnalyticsTab(analyticsActiveTab);
        });
    });

    loadAnalyticsTab(analyticsActiveTab);
}

function loadAnalyticsFilters() {
    analyticsFetch('filters').then(function(resp) {
        if (!resp.success) return;
        const d = resp.data;

        const allLabel = (window.i18n && i18n.t('common.all')) || 'Todos';

        const classSel = document.getElementById('af-class');
        classSel.innerHTML = `<option value="">${allLabel}</option>` +
            d.classes.map(c => `<option value="${c.id}">${escapeHtmlA(c.name)} (${c.school_year}/${c.semester})</option>`).join('');

        const yearSel = document.getElementById('af-year');
        yearSel.innerHTML = `<option value="">${allLabel}</option>` +
            d.school_years.map(y => `<option value="${y}">${y}</option>`).join('');

        const studentSel = document.getElementById('af-student');
        studentSel.innerHTML = `<option value="">${allLabel}</option>` +
            d.students.map(s => `<option value="${s.id}">${escapeHtmlA(s.full_name)}</option>`).join('');

        const gameSel = document.getElementById('af-game');
        gameSel.innerHTML = `<option value="">${allLabel}</option>` +
            d.game_names.map(g => `<option value="${escapeHtmlA(g)}">${escapeHtmlA(gameLabelA(g))}</option>`).join('');

        const opSel = document.getElementById('af-operator');
        opSel.innerHTML = `<option value="">${allLabel}</option>` +
            d.operators.map(o => `<option value="${o}">${escapeHtmlA(o)}</option>`).join('');
    });
}

function loadAnalyticsTab(tab) {
    if (tab === 'class-errors') {
        showAnalyticsLoading('class-errors-container');
        analyticsFetch('class-errors').then(function(resp) {
            if (!resp.success) { showAnalyticsError('class-errors-container', resp.message); return; }
            document.getElementById('class-errors-container').innerHTML = '';
            renderErrorBars('class-errors-container', resp.data);
        });
    } else if (tab === 'student-analysis') {
        // mesma análise de erros do estudante (7 itens + gráficos), para o aluno escolhido no filtro
        const studentId = document.getElementById('af-student').value;
        const empty = document.getElementById('student-analysis-empty');
        const wrap = document.getElementById('student-analysis-wrap');
        if (!studentId || typeof initErrorAnalysis !== 'function') {
            if (empty) empty.style.display = '';
            if (wrap) wrap.style.display = 'none';
        } else {
            if (empty) empty.style.display = 'none';
            if (wrap) wrap.style.display = '';
            initErrorAnalysis({ studentId: studentId });
        }
    } else if (tab === 'student-compare') {
        showAnalyticsLoading('student-compare-container');
        analyticsFetch('student-errors').then(function(resp) {
            if (!resp.success) { showAnalyticsError('student-compare-container', resp.message); return; }
            document.getElementById('student-compare-container').innerHTML = '';
            renderStudentComparisonChart('student-compare-container', resp.data);
        });
    } else if (tab === 'individual-performance') {
        showAnalyticsLoading('individual-performance-container');
        analyticsFetch('student-errors').then(function(resp) {
            if (!resp.success) { showAnalyticsError('individual-performance-container', resp.message); return; }
            renderIndividualPerformanceTable('individual-performance-container', resp.data);
        }).catch(function(error) {
            showAnalyticsError('individual-performance-container', error.message);
        });
    } else if (tab === 'repeated-errors') {
        showAnalyticsLoading('repeated-errors-container');
        analyticsFetch('repeated-errors').then(function(resp) {
            if (!resp.success) { showAnalyticsError('repeated-errors-container', resp.message); return; }
            document.getElementById('repeated-errors-container').innerHTML = '';
            renderRepeatedErrorsChart('repeated-errors-container', resp.data);
        });
    } else if (tab === 'performance-evolution') {
        showAnalyticsLoading('errors-evolution-container');
        showAnalyticsLoading('hits-evolution-container');
        analyticsFetch('performance-evolution').then(function(resp) {
            if (!resp.success) {
                showAnalyticsError('errors-evolution-container', resp.message);
                showAnalyticsError('hits-evolution-container', resp.message);
                return;
            }
            document.getElementById('errors-evolution-container').innerHTML = '';
            document.getElementById('hits-evolution-container').innerHTML = '';
            const t = window.i18n ? window.i18n.t : (key => key);
            renderPerformanceLineChart('errors-evolution-container', resp.data, 'errors', {
                color: '#e53935', title: t('prof.chart_errors_by_year'), emptyMessage: t('prof.no_error_records_period')
            });
            renderPerformanceLineChart('hits-evolution-container', resp.data, 'hits', {
                color: '#43a047', title: t('prof.chart_hits_by_year'), emptyMessage: t('prof.no_hit_records_period')
            });
        });
    } else if (tab === 'diagnostic') {
        renderProfessorDiagControls();
        loadProfessorDiagnostic(false);
    }
}

function renderIndividualPerformanceTable(containerId, students) {
    const container = document.getElementById(containerId);
    if (!container) return;
    if (!students.length) {
        container.innerHTML = '<div class="alert alert-info">Nenhum aluno encontrado para os filtros selecionados.</div>';
        return;
    }

    const rows = students.map(function(student) {
        const studentId = Number(student.student_id);
        if (!Number.isInteger(studentId) || studentId <= 0) return '';
        const studentUrl = window.IFR_API.professor + 'desempenho-individual/' + encodeURIComponent(studentId);
        const name = escapeHtmlA(student.full_name || ('Aluno ' + studentId));
        const attempts = Number(student.total_attempts) || 0;
        const errors = Number(student.total_errors) || 0;

        return `<tr>
            <td><a class="student-map-link" href="${studentUrl}">${name}</a></td>
            <td class="text-right">${attempts}</td>
            <td class="text-right">${errors}</td>
            <td><a class="btn btn-primary btn-xs" href="${studentUrl}"><span class="glyphicon glyphicon-map-marker"></span> Ver mapa</a></td>
        </tr>`;
    }).filter(Boolean).join('');

    if (!rows) {
        container.innerHTML = '<div class="alert alert-info">Nenhum aluno encontrado para os filtros selecionados.</div>';
        return;
    }
    container.innerHTML = `<div class="table-responsive">
        <table class="table table-hover individual-performance-table">
            <thead><tr><th>Aluno</th><th class="text-right">Respostas</th><th class="text-right">Erros</th><th>Ação</th></tr></thead>
            <tbody>${rows}</tbody>
        </table>
    </div>`;
}

// ── Diagnóstico IA (reaproveita apiFetch/escapeHtml de knowledge-graph-d3.js,
//    mesmo padrão de grafo-conhecimento.html, escopado pelo filtro #af-class) ──
function diagScopeProfessor() {
    const classId = document.getElementById('af-class').value;
    return classId ? { scope_type: 'class', scope_id: classId } : { scope_type: 'class', scope_id: '' };
}

function renderProfessorDiagControls() {
    const scope = diagScopeProfessor();
    const box = document.getElementById('diag-controls');
    if (!box) return;
    if (!scope.scope_id) {
        const t = window.i18n ? window.i18n.t : (key => key);
        box.innerHTML = `<div class="alert alert-warning">${t('prof.select_class_first_warning')}</div>`;
        return;
    }
    box.innerHTML = '<button type="button" class="btn btn-primary btn-sm" id="diag-refresh-btn">' +
        '<span class="glyphicon glyphicon-refresh"></span> Gerar/Atualizar diagnóstico</button>' +
        '<span style="font-size:12px;color:#888;margin-left:8px" id="diag-meta"></span>';
    document.getElementById('diag-refresh-btn').addEventListener('click', () => loadProfessorDiagnostic(true));
}

function loadProfessorDiagnostic(force) {
    const scope = diagScopeProfessor();
    if (!scope.scope_id) return;
    const content = document.getElementById('diag-content');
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
        const meta = document.getElementById('diag-meta');
        if (meta) meta.textContent = d.cached ? `(em cache, gerado em ${d.generated_at})` : `(gerado agora, ${d.model_used || ''})`;
        content.innerHTML = `
            <h4>Diagnóstico</h4>
            <p style="white-space:pre-wrap">${d.diagnosis ? escapeHtml(d.diagnosis) : '<em>Sem diagnóstico disponível ainda.</em>'}</p>
            ${d.recommendations ? `<h4>Recomendações</h4><p style="white-space:pre-wrap">${escapeHtml(d.recommendations)}</p>` : ''}`;
    }).catch(e => {
        content.innerHTML = `<div class="alert alert-danger">Erro de rede: ${escapeHtml(e.message)}</div>`;
    });
}

function showAnalyticsLoading(containerId) {
    const el = document.getElementById(containerId);
    const label = (window.i18n && i18n.t('common.loading')) || 'Carregando...';
    if (el) el.innerHTML = `<div class="alert alert-info" style="margin:20px">${label}</div>`;
}

function showAnalyticsError(containerId, message) {
    const el = document.getElementById(containerId);
    if (el) el.innerHTML = `<div class="alert alert-danger" style="margin:20px">${escapeHtmlA(message)}</div>`;
}

function escapeHtmlA(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
}
