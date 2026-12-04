/**
 * Painel do Diretor Pedagógico
 * LInE - Free Education, Private Data
 *
 * Dados: diretor/supervisao/{resumo, evolucao, conteudos, alunos_atencao, overview}.
 * A aba "Análise detalhada" reaproveita js/admin-analytics.js (iniciada só na
 * primeira abertura, para os gráficos D3 já nascerem com a largura certa).
 */
(function () {
    'use strict';

    const API = window.IFR_API.diretor + 'supervisao/';
    const state = { dias: 30, classId: '', atencao: [], motivo: '', turmas: [], professores: [] };

    const OPERATORS = { plus: 'Adição', minus: 'Subtração', mixed: 'Misto', equal: 'Equivalência' };
    const ERR_LABELS = { conceptual: 'Conceitual', procedural: 'Procedimental', careless: 'Distração' };
    const MOTIVOS = { baixo_desempenho: 'Baixo desempenho', inativo: 'Sem atividade recente', nunca_praticou: 'Nunca praticou' };

    // ─── Utilitários ───────────────────────────────────────────────────────

    // Global: também usado por admin-analytics.js
    window.escapeHtml = function (text) {
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text == null ? '' : text).replace(/[&<>"']/g, m => map[m]);
    };
    const esc = window.escapeHtml;
    const fmt = n => (n == null ? '—' : Number(n).toLocaleString('pt-BR'));
    const el = id => document.getElementById(id);

    function api(action, extra) {
        const params = new URLSearchParams(Object.assign({ dias: state.dias }, state.classId ? { class_id: state.classId } : {}, extra || {}));
        return fetch(API + action + '?' + params.toString(), { credentials: 'include' })
            .then(r => {
                if (r.status === 401 || r.status === 403) { window.location.href = window.IFR_LOGIN_URL; throw new Error('auth'); }
                return r.json();
            })
            .then(d => { if (!d.success) throw new Error(d.message || 'Erro'); return d.data; });
    }

    function rateClass(rate) {
        if (rate == null) return '';
        return rate >= 70 ? 'good' : (rate >= 50 ? 'mid' : 'bad');
    }

    function rateBar(rate) {
        if (rate == null) return '<span class="text-muted">—</span>';
        const c = rateClass(rate);
        return `<div class="rate"><div class="rate-track"><div class="rate-fill rate-${c}" style="width:${Math.min(100, rate)}%"></div></div>` +
               `<span class="rate-val txt-${c}">${String(rate).replace('.', ',')}%</span></div>`;
    }

    function dateBR(s) {
        if (!s) return '—';
        const d = new Date(s.replace(' ', 'T'));
        return isNaN(d) ? esc(s) : d.toLocaleDateString('pt-BR');
    }

    function periodLabel() {
        return state.dias ? `nos ${state.dias} dias anteriores` : '';
    }

    /** Variação vs. período anterior: em pontos percentuais (taxa) ou em % (contagens). */
    function trend(cur, prev, isRate) {
        if (prev == null || cur == null || !state.dias) return '';
        if (isRate) {
            const diff = Math.round((cur - prev) * 10) / 10;
            if (diff === 0) return '<span class="trend-flat">= período anterior</span>';
            return `<span class="${diff > 0 ? 'trend-up' : 'trend-down'}">${diff > 0 ? '▲' : '▼'} ${Math.abs(diff).toString().replace('.', ',')} p.p.</span> vs. anterior`;
        }
        if (prev === 0) return cur > 0 ? '<span class="trend-up">▲ novo</span> vs. anterior' : '';
        const pct = Math.round(100 * (cur - prev) / prev);
        if (pct === 0) return '<span class="trend-flat">= período anterior</span>';
        return `<span class="${pct > 0 ? 'trend-up' : 'trend-down'}">${pct > 0 ? '▲' : '▼'} ${Math.abs(pct)}%</span> vs. anterior`;
    }

    function loading(id) { el(id).innerHTML = '<p class="dir-empty"><span class="glyphicon glyphicon-refresh spinning"></span> Carregando…</p>'; }
    function failed(id, err) { el(id).innerHTML = `<p class="dir-empty text-danger">Erro ao carregar: ${esc(err.message)}</p>`; }
    function empty(msg) { return `<p class="dir-empty">${msg}</p>`; }

    // ─── Indicadores ───────────────────────────────────────────────────────

    function loadResumo() {
        api('resumo').then(d => {
            el('k-ativos').textContent = fmt(d.alunos_ativos);
            el('k-ativos-sub').innerHTML = `de ${fmt(d.alunos)} com conta ativa` + (state.dias ? '<br>' + trend(d.alunos_ativos, d.alunos_ativos_prev) : '');
            el('k-ex').textContent = fmt(d.exercicios);
            el('k-ex-sub').innerHTML = trend(d.exercicios, d.exercicios_prev) || '&nbsp;';
            el('k-rate').innerHTML = d.taxa_acerto == null ? '—' : String(d.taxa_acerto).replace('.', ',') + '%';
            el('k-rate').className = 'dir-kpi-value ' + (d.taxa_acerto == null ? '' : 'txt-' + rateClass(d.taxa_acerto));
            el('k-rate-sub').innerHTML = trend(d.taxa_acerto, d.taxa_acerto_prev, true) || '&nbsp;';
            el('k-turmas').textContent = state.classId ? '1 turma' : `${fmt(d.turmas)} · ${fmt(d.professores)}`;
            el('k-turmas-sub').textContent = state.classId ? 'filtro aplicado' : 'turmas ativas · professores';
            el('k-atencao').textContent = fmt(d.alunos_atencao);
            el('k-atencao-card').classList.toggle('alert-state', d.alunos_atencao > 0);
            el('atencao-badge').textContent = d.alunos_atencao || '';
        }).catch(() => {});
    }

    // ─── Evolução semanal (SVG simples, sem biblioteca) ────────────────────

    function loadEvolucao() {
        loading('chart-evolucao');
        api('evolucao', { semanas: 12 }).then(renderEvolucao).catch(e => failed('chart-evolucao', e));
    }

    function renderEvolucao(rows) {
        const box = el('chart-evolucao');
        if (!rows.some(r => r.exercicios > 0)) { box.innerHTML = empty('Nenhum exercício nas últimas 12 semanas.'); return; }

        const W = Math.max(320, box.clientWidth || 640), H = 260;
        const m = { t: 12, r: 40, b: 28, l: 38 };
        const iw = W - m.l - m.r, ih = H - m.t - m.b;
        const maxEx = Math.max(1, ...rows.map(r => r.exercicios));
        const niceMax = Math.ceil(maxEx / 5) * 5 || 5;
        const step = iw / rows.length;
        const bw = Math.max(4, step * 0.6);
        const y = v => m.t + ih - (v / niceMax) * ih;
        const yr = v => m.t + ih - (v / 100) * ih;
        const x = i => m.l + step * i + step / 2;

        let svg = `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="Exercícios e taxa de acerto por semana">`;
        svg += '<g class="grid">';
        for (let i = 0; i <= 4; i++) {
            const yy = m.t + ih * i / 4;
            svg += `<line x1="${m.l}" x2="${W - m.r}" y1="${yy}" y2="${yy}"/>`;
        }
        svg += '</g><g class="axis">';
        for (let i = 0; i <= 4; i++) {
            const yy = m.t + ih * i / 4;
            svg += `<text x="${m.l - 6}" y="${yy + 4}" text-anchor="end">${Math.round(niceMax * (4 - i) / 4)}</text>`;
            svg += `<text x="${W - m.r + 6}" y="${yy + 4}">${100 - 25 * i}%</text>`;
        }
        rows.forEach((r, i) => {
            if (i % (rows.length > 8 ? 2 : 1) === 0) {
                const d = new Date(r.semana + 'T00:00:00');
                svg += `<text x="${x(i)}" y="${H - 8}" text-anchor="middle">${d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })}</text>`;
            }
        });
        svg += '</g>';

        rows.forEach((r, i) => {
            const d = new Date(r.semana + 'T00:00:00').toLocaleDateString('pt-BR');
            const tip = `Semana de ${d}: ${r.exercicios} exercício(s), ${r.alunos} aluno(s)` +
                        (r.taxa_acerto == null ? '' : `, ${String(r.taxa_acerto).replace('.', ',')}% de acerto`);
            svg += `<rect class="bar" x="${x(i) - bw / 2}" y="${y(r.exercicios)}" width="${bw}" height="${m.t + ih - y(r.exercicios)}" rx="2"><title>${esc(tip)}</title></rect>`;
        });

        // Linha da taxa de acerto — só liga semanas com atividade
        let path = '', pen = false;
        rows.forEach((r, i) => {
            if (r.taxa_acerto == null) { pen = false; return; }
            path += `${pen ? 'L' : 'M'}${x(i)},${yr(r.taxa_acerto)}`;
            pen = true;
        });
        svg += `<path class="line" d="${path}"/>`;
        rows.forEach((r, i) => {
            if (r.taxa_acerto != null) svg += `<circle class="dot" cx="${x(i)}" cy="${yr(r.taxa_acerto)}" r="3.5"><title>${String(r.taxa_acerto).replace('.', ',')}%</title></circle>`;
        });
        box.innerHTML = svg + '</svg>';
    }

    // ─── Conteúdos ─────────────────────────────────────────────────────────

    function gameLabel(name) {
        const labels = {
            squareOne: 'Quadrado I', circleOne: 'Círculo I', squareTwo: 'Quadrado II',
            squareThree: 'Quadrado III', squareFour: 'Quadrado IV',
            planeOne: 'Plano I', mixedOne: 'Misto I',
        };
        return labels[name] || String(name || '').replace(/([a-z])([A-Z])/g, '$1 $2').replace(/^./, c => c.toUpperCase());
    }

    function loadConteudos() {
        ['tbl-jogos', 'tbl-conceitos', 'chart-erros'].forEach(loading);
        api('conteudos').then(d => {
            el('tbl-jogos').innerHTML = d.jogos.length ? `
                <div class="table-responsive"><table class="table table-condensed">
                <thead><tr><th>Atividade</th><th>Operação</th><th class="num">Exercícios</th><th class="num">Alunos</th><th>Acerto</th></tr></thead>
                <tbody>${d.jogos.map(j => `<tr>
                    <td>${esc(gameLabel(j.game_name))}</td>
                    <td>${esc(OPERATORS[j.operator] || j.operator || '—')}</td>
                    <td class="num">${fmt(j.exercicios)}</td><td class="num">${fmt(j.alunos)}</td>
                    <td>${rateBar(j.taxa_acerto)}</td></tr>`).join('')}</tbody></table></div>`
                : empty('Nenhum exercício no período.');

            el('tbl-conceitos').innerHTML = d.conceitos.length ? `
                <div class="table-responsive"><table class="table table-condensed">
                <thead><tr><th>Conceito</th><th class="num">Alunos</th><th class="num">Dominaram</th><th>Domínio médio</th></tr></thead>
                <tbody>${d.conceitos.map(c => `<tr>
                    <td>${esc(c.label)}</td><td class="num">${fmt(c.alunos)}</td>
                    <td class="num">${fmt(c.dominaram)} <small class="text-muted">(${c.alunos ? Math.round(100 * c.dominaram / c.alunos) : 0}%)</small></td>
                    <td>${rateBar(c.dominio_medio)}</td></tr>`).join('')}</tbody></table></div>`
                : empty('Ainda não há estimativas de domínio para os alunos deste filtro.');

            const totalErr = d.erros.reduce((s, e) => s + e.total, 0);
            el('chart-erros').innerHTML = totalErr ? d.erros.map(e => {
                const pct = Math.round(100 * e.total / totalErr);
                const cls = e.categoria === 'conceptual' ? 'bad' : (e.categoria === 'procedural' ? 'mid' : 'good');
                return `<div class="err-row"><div class="err-head"><span>${esc(ERR_LABELS[e.categoria] || e.categoria)}</span>
                        <span><strong>${fmt(e.total)}</strong> <span class="text-muted">(${pct}%)</span></span></div>
                        <div class="rate-track"><div class="rate-fill rate-${cls}" style="width:${pct}%"></div></div></div>`;
            }).join('') : empty('Nenhum erro classificado no período.');
        }).catch(e => ['tbl-jogos', 'tbl-conceitos', 'chart-erros'].forEach(id => failed(id, e)));
    }

    // ─── Alunos em atenção ─────────────────────────────────────────────────

    function loadAtencao() {
        loading('tbl-atencao');
        api('alunos_atencao').then(d => {
            const c = d.criterios;
            el('atencao-criterios').textContent =
                `Critérios: taxa de acerto abaixo de ${c.taxa_minima}% com pelo menos ${c.min_exercicios} exercícios no período; ` +
                `mais de ${c.dias_inatividade} dias sem praticar; ou conta com mais de ${c.dias_inatividade} dias sem nenhum exercício.`;
            state.atencao = d.alunos;
            renderAtencao();
        }).catch(e => failed('tbl-atencao', e));
    }

    function renderAtencao() {
        const rows = state.motivo ? state.atencao.filter(a => a.motivos.includes(state.motivo)) : state.atencao;
        if (!rows.length) {
            el('tbl-atencao').innerHTML = empty(state.atencao.length ? 'Nenhum aluno neste critério.' : 'Nenhum aluno precisa de atenção neste filtro. 🎉');
            return;
        }
        el('tbl-atencao').innerHTML = `
            <div class="table-responsive"><table class="table table-hover">
            <thead><tr><th>Aluno</th><th>Turma · Professor</th><th>Motivo</th><th class="num">Exercícios</th><th>Acerto</th><th>Última atividade</th></tr></thead>
            <tbody>${rows.map(a => `<tr>
                <td><strong>${esc(a.full_name)}</strong></td>
                <td>${a.turmas ? esc(a.turmas) + '<br><small class="text-muted">' + esc(a.professores || '') + '</small>'
                               : '<span class="text-muted">Independente (sem turma)</span>'}</td>
                <td>${a.motivos.map(mo => `<span class="motivo motivo-${mo}">${esc(MOTIVOS[mo] || mo)}</span>`).join('')}</td>
                <td class="num">${fmt(a.exercicios)}</td>
                <td>${rateBar(a.taxa_acerto)}</td>
                <td>${a.ultima_atividade ? dateBR(a.ultima_atividade) + `<br><small class="text-muted">há ${a.dias_sem_praticar} dia(s)</small>` : '<span class="text-muted">nunca</span>'}</td>
            </tr>`).join('')}</tbody></table></div>`;
    }

    // ─── Turmas e professores ──────────────────────────────────────────────

    function loadOverview() {
        ['tbl-turmas', 'tbl-professores'].forEach(loading);
        api('overview').then(d => {
            state.turmas = d.turmas;
            state.professores = d.professores;
            fillClassFilter(d.turmas);
            populateClassProfessorSelect();
            renderTurmas();
            renderProfessores();
            const ind = d.independentes || {};
            el('card-independentes').innerHTML = `
                <div class="dir-card-head"><h3><span class="glyphicon glyphicon-user"></span> Estudantes independentes (sem turma)</h3></div>
                <strong>${fmt(ind.alunos)}</strong> estudante(s), ${fmt(ind.ativos)} com conta ativa ·
                <strong>${fmt(ind.exercicios)}</strong> exercício(s) no período
                <div style="max-width:320px;margin-top:6px">${rateBar(ind.taxa_acerto)}</div>`;
        }).catch(e => ['tbl-turmas', 'tbl-professores'].forEach(id => failed(id, e)));
    }

    function fillClassFilter(turmas) {
        const sel = el('dir-class');
        const selectedId = sel.value || state.pendingClass || '';
        while (sel.options.length > 1) sel.remove(1);
        turmas.filter(t => t.is_active).forEach(t => {
            const o = document.createElement('option');
            o.value = t.id;
            o.textContent = `${t.name}${t.school_year ? ' (' + t.school_year + (t.semester ? '/' + t.semester : '') + ')' : ''} — ${t.professor}`;
            sel.appendChild(o);
        });
        sel.value = Array.from(sel.options).some(option => option.value === selectedId) ? selectedId : '';
    }

    function populateClassProfessorSelect() {
        const select = el('director-class-professor');
        if (!select) return;
        const activeProfessors = state.professores.filter(p => String(p.is_active) === '1');
        select.innerHTML = '<option value="">Selecione um professor...</option>' +
            activeProfessors.map(p => `<option value="${esc(p.id)}">${esc(p.full_name)}</option>`).join('');
        select.disabled = activeProfessors.length === 0;
    }

    /** Tabela ordenável + busca, reaproveitada por turmas e professores. */
    function sortableTable(cfg) {
        const term = (el(cfg.searchId).value || '').trim().toLowerCase();
        let rows = cfg.rows.filter(r => !term || cfg.searchText(r).toLowerCase().includes(term));
        const s = cfg.sort;
        rows = rows.slice().sort((a, b) => {
            const va = a[s.key], vb = b[s.key];
            if (va == null && vb == null) return 0;
            if (va == null) return 1;
            if (vb == null) return -1;
            const r = typeof va === 'number' ? va - vb : String(va).localeCompare(String(vb), 'pt-BR');
            return s.dir === 'asc' ? r : -r;
        });
        if (!rows.length) { el(cfg.targetId).innerHTML = empty(term ? 'Nada encontrado.' : cfg.emptyMsg); return; }

        const head = cfg.cols.map(c => {
            const cls = ['sortable', c.num ? 'num' : '', s.key === c.key ? 'sorted-' + s.dir : ''].join(' ');
            return `<th class="${cls}" data-key="${c.key}">${c.label}</th>`;
        }).join('');
        el(cfg.targetId).innerHTML = `<div class="table-responsive"><table class="table table-hover">
            <thead><tr>${head}</tr></thead>
            <tbody>${rows.map(r => `<tr${cfg.rowClass ? cfg.rowClass(r) : ''}>${cfg.cols.map(c =>
                `<td${c.num ? ' class="num"' : ''}>${c.render ? c.render(r) : esc(r[c.key])}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;

        el(cfg.targetId).querySelectorAll('th.sortable').forEach(th => th.addEventListener('click', () => {
            const k = th.getAttribute('data-key');
            s.dir = s.key === k && s.dir === 'desc' ? 'asc' : 'desc';
            s.key = k;
            cfg.rerender();
        }));
    }

    const turmasSort = { key: 'alunos', dir: 'desc' };
    function renderTurmas() {
        sortableTable({
            rows: state.turmas, targetId: 'tbl-turmas', searchId: 'search-turmas', sort: turmasSort, rerender: renderTurmas,
            emptyMsg: 'Nenhuma turma cadastrada.',
            searchText: t => `${t.name} ${t.professor}`,
            rowClass: t => (t.is_active ? '' : ' class="text-muted"'),
            cols: [
                { key: 'name', label: 'Turma', render: t => `<strong>${esc(t.name)}</strong>${t.is_active ? '' : ' <small>(inativa)</small>'}` +
                    (t.grade_level ? `<br><small class="text-muted">${esc(t.grade_level)}</small>` : '') },
                { key: 'professor', label: 'Professor' },
                { key: 'school_year', label: 'Ano/Sem.', render: t => esc(t.school_year || '—') + (t.semester ? '/' + esc(t.semester) : '') },
                { key: 'alunos', label: 'Alunos', num: true, render: t => fmt(t.alunos) },
                { key: 'alunos_ativos', label: 'Praticaram', num: true, render: t => `${fmt(t.alunos_ativos)}` +
                    (t.alunos ? ` <small class="text-muted">(${Math.round(100 * t.alunos_ativos / t.alunos)}%)</small>` : '') },
                { key: 'exercicios', label: 'Exercícios', num: true, render: t => fmt(t.exercicios) },
                { key: 'taxa_acerto', label: 'Acerto', render: t => rateBar(t.taxa_acerto) },
                { key: 'ultima_atividade', label: 'Última atividade', render: t => dateBR(t.ultima_atividade) },
            ],
        });
    }

    const profSort = { key: 'alunos', dir: 'desc' };
    function renderProfessores() {
        sortableTable({
            rows: state.professores, targetId: 'tbl-professores', searchId: 'search-professores', sort: profSort, rerender: renderProfessores,
            emptyMsg: 'Nenhum professor cadastrado.',
            searchText: p => `${p.full_name} ${p.email}`,
            cols: [
                { key: 'full_name', label: 'Professor', render: p => `<strong>${esc(p.full_name)}</strong>` +
                    (p.is_active ? '' : ' <span class="label label-default">Inativo</span>') + `<br><small class="text-muted">${esc(p.email)}</small>` },
                { key: 'turmas', label: 'Turmas ativas', num: true, render: p => fmt(p.turmas) },
                { key: 'alunos', label: 'Alunos', num: true, render: p => fmt(p.alunos) },
                { key: 'exercicios', label: 'Exercícios', num: true, render: p => fmt(p.exercicios) },
                { key: 'taxa_acerto', label: 'Acerto dos alunos', render: p => rateBar(p.taxa_acerto) },
                { key: 'ultima_atividade', label: 'Última atividade dos alunos', render: p => dateBR(p.ultima_atividade) },
            ],
        });
    }

    // ─── Orquestração ──────────────────────────────────────────────────────

    function loadAll() {
        loadResumo();
        loadEvolucao();
        loadAnnualPerformance();
        loadConteudos();
        loadAtencao();
        loadOverview();
    }

    let annualPerformanceRequest = 0;
    function loadAnnualPerformance() {
        const requestId = ++annualPerformanceRequest;
        loading('chart-annual-performance');
        let userData = {};
        try {
            userData = JSON.parse(localStorage.getItem('user_data') || '{}');
        } catch (error) {
            failed('chart-annual-performance', new Error('Não foi possível ler a sessão.'));
            return;
        }
        if (!userData.session_token) {
            failed('chart-annual-performance', new Error('Sessão expirada. Entre novamente.'));
            return;
        }

        const params = new URLSearchParams();
        if (state.classId) params.set('class_id', state.classId);
        const query = params.toString();
        fetch(window.IFR_API.admin + 'analytics/performance_evolution' + (query ? '?' + query : ''), {
            headers: { 'Authorization': 'Bearer ' + userData.session_token }
        }).then(response => response.json().then(data => {
            if (!response.ok || !data.success || !Array.isArray(data.data)) {
                throw new Error(data.message || 'Não foi possível carregar o desempenho anual.');
            }
            return data.data;
        })).then(rows => {
            if (requestId !== annualPerformanceRequest) return;
            IfrCharts.line(el('chart-annual-performance'), {
                labels: rows.map(row => String(row.year)),
                series: [{
                    name: 'Taxa média de acerto',
                    color: '#22a565',
                    values: rows.map(row => row.hit_rate == null ? null : Number(row.hit_rate))
                }],
                min: 0,
                max: 100,
                format: value => Math.round(value) + '%',
                ariaLabel: 'Taxa média de acerto dos alunos por ano-calendário',
                emptyMessage: 'Ainda não há exercícios registrados para este filtro.'
            });
        }).catch(error => {
            if (requestId === annualPerformanceRequest) failed('chart-annual-performance', error);
        });
    }

    function readFilters() {
        state.dias = parseInt(el('dir-period').value, 10) || 0;
        state.classId = el('dir-class').value;
        try { localStorage.setItem('dir_filters', JSON.stringify({ dias: state.dias, classId: state.classId })); } catch (e) { /* opcional */ }
    }

    window.dirLogout = function () {
        fetch(window.IFR_API.auth + 'logout', { method: 'POST', credentials: 'include' })
            .finally(() => { try { localStorage.removeItem('user_data'); } catch (e) {} window.location.href = window.IFR_LOGIN_URL; });
    };

    $(function () {
        // Filtros lembrados por navegador (só conveniência)
        try {
            const saved = JSON.parse(localStorage.getItem('dir_filters') || 'null');
            if (saved && el('dir-period').querySelector(`option[value="${saved.dias}"]`)) el('dir-period').value = String(saved.dias);
            if (saved && saved.classId) state.pendingClass = String(saved.classId);
        } catch (e) { /* ignora */ }
        state.dias = parseInt(el('dir-period').value, 10) || 0;

        el('dir-period').addEventListener('change', () => { readFilters(); loadAll(); });
        el('dir-class').addEventListener('change', () => { readFilters(); loadAll(); });
        el('dir-refresh').addEventListener('click', loadAll);
        el('search-turmas').addEventListener('input', renderTurmas);
        el('search-professores').addEventListener('input', renderProfessores);
        el('director-create-class-form').addEventListener('submit', event => {
            event.preventDefault();
            const form = event.currentTarget;
            const button = el('director-class-submit');
            const error = el('director-class-error');
            error.style.display = 'none';
            button.disabled = true;
            button.textContent = 'Criando...';

            const payload = {
                professor_id: parseInt(form.elements.professor_id.value, 10),
                class_name: form.elements.class_name.value.trim(),
                description: form.elements.description.value.trim(),
                grade_level: form.elements.grade_level.value.trim(),
                school_year: parseInt(form.elements.school_year.value, 10),
                semester: parseInt(form.elements.semester.value, 10),
            };

            fetch(window.IFR_API.diretor + 'classes/create', {
                method: 'POST',
                credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            }).then(response => response.json().then(data => {
                if (!response.ok || !data.success) throw new Error(data.message || 'Não foi possível criar a turma.');
                return data;
            })).then(() => {
                form.reset();
                el('director-class-year').value = new Date().getFullYear();
                $('#director-create-class-modal').modal('hide');
                loadAll();
            }).catch(err => {
                error.textContent = err.message;
                error.style.display = 'block';
            }).finally(() => {
                button.disabled = false;
                button.textContent = 'Criar turma';
            });
        });

        el('k-atencao-card').addEventListener('click', e => { e.preventDefault(); $('#dir-tab-atencao').tab('show'); });
        el('atencao-filter').querySelectorAll('button').forEach(b => b.addEventListener('click', () => {
            el('atencao-filter').querySelectorAll('button').forEach(x => x.classList.toggle('active', x === b));
            state.motivo = b.getAttribute('data-motivo');
            renderAtencao();
        }));

        // Redesenha o gráfico quando a aba volta a ficar visível ou a janela muda de tamanho
        let lastEvolucao = null;
        const origRender = renderEvolucao;
        renderEvolucao = rows => { lastEvolucao = rows; origRender(rows); };
        let resizeT;
        window.addEventListener('resize', () => { clearTimeout(resizeT); resizeT = setTimeout(() => lastEvolucao && origRender(lastEvolucao), 150); });
        $('a[href="#tab-geral"]').on('shown.bs.tab', () => lastEvolucao && origRender(lastEvolucao));

        // Análise detalhada: inicia só na primeira abertura
        let analyticsReady = false;
        $('#analytics-tab-link').on('shown.bs.tab', () => {
            if (!analyticsReady && typeof initAdminAnalytics === 'function') { analyticsReady = true; initAdminAnalytics(); }
        });

        // Turma salva: só aplica depois de a lista de turmas existir
        if (state.pendingClass) {
            api('overview').then(d => {
                state.turmas = d.turmas; state.professores = d.professores;
                fillClassFilter(d.turmas);
                if (el('dir-class').querySelector(`option[value="${state.pendingClass}"]`)) el('dir-class').value = state.pendingClass;
                readFilters();
                loadAll();
            }).catch(loadAll);
        } else {
            loadAll();
        }
    });
})();
