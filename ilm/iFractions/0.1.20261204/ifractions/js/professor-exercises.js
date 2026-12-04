/**
 * Gestão de exercícios pelo professor — index.html#exercicios
 * LInE - Free Education, Private Data
 *
 * O professor vê os exercícios adaptativos (Graph KT) de todas as turmas, filtrando por
 * Ano letivo, Semestre, Turma e Aluno; gera exercícios para o escopo escolhido (aluno,
 * turma ou todas as turmas) e retira os pendentes. Só abre para o papel "professor"; o
 * servidor confere a posse das turmas/alunos a cada chamada (api/graph_kt/manage_exercises).
 */
(function () {
    'use strict';
    const ROOT = 'app/index.php/';
    const ud = () => { try { return JSON.parse(localStorage.getItem('user_data') || '{}'); } catch (e) { return {}; } };
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const opt = (v, t, sel) => `<option value="${esc(v)}"${sel ? ' selected' : ''}>${esc(t)}</option>`;
    const TIPO = { reforco: 'Reforço', desafio: 'Desafio', progresso: 'Progresso', confirmacao: 'Confirmação', avanco: 'Avanço' };
    const STATUS = { pendente: 'Pendente', concluido: 'Concluído', dispensado: 'Retirado' };

    let el = null, data = { classes: [], years: [], students: [] }, rows = [], busy = false;

    function http(url, body) {
        const o = { credentials: 'include', headers: { 'Authorization': 'Bearer ' + (ud().session_token || '') } };
        if (body) { o.method = 'POST'; o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
        return fetch(ROOT + url, o).then(r => r.json().catch(() => ({ success: false, message: 'Resposta inválida do servidor' })));
    }

    const $ = id => el.querySelector('#' + id);
    const scope = () => ({
        school_year: $('pe-year').value, semester: $('pe-semester').value,
        class_id: $('pe-class').value, student_id: $('pe-student').value,
    });
    const scopeQuery = () => Object.entries(scope()).filter(([, v]) => v).map(([k, v]) => k + '=' + encodeURIComponent(v)).join('&');
    const scopeLabel = () => {
        const s = scope(), sel = i => { const o = $(i).options[$(i).selectedIndex]; return o && $(i).value ? o.textContent : ''; };
        if (s.student_id) return 'o aluno ' + sel('pe-student');
        if (s.class_id) return 'a turma ' + sel('pe-class');
        const extra = [s.school_year, s.semester ? s.semester + 'º semestre' : ''].filter(Boolean).join(' · ');
        return 'todas as turmas' + (extra ? ' (' + extra + ')' : '');
    };

    function say(msg, kind) {
        const m = $('pe-msg');
        m.className = 'pe-msg' + (kind ? ' pe-' + kind : '');
        m.textContent = msg || '';
    }

    function fillClasses(keep) {
        const y = $('pe-year').value, s = $('pe-semester').value;
        const list = data.classes.filter(c => (!y || String(c.school_year) === y) && (!s || String(c.semester) === s));
        $('pe-class').innerHTML = opt('', 'Todas as turmas') + list.map(c => opt(c.id, `${c.name} (${c.school_year}/${c.semester})`, String(c.id) === String(keep))).join('');
    }
    function fillStudents(list) {
        $('pe-student').innerHTML = opt('', 'Todos os alunos') + list.map(s => opt(s.id, s.full_name)).join('');
    }
    function loadStudents() {
        const c = $('pe-class').value;
        if (!c) {
            fillStudents(data.students); // sem turma: todos os alunos das turmas do professor
            return Promise.resolve();
        }
        return http('professor/students/list?class_id=' + encodeURIComponent(c))
            .then(r => fillStudents(r.success && Array.isArray(r.data) ? r.data.map(x => ({ id: x.id, full_name: x.full_name })) : []));
    }

    function render() {
        const status = $('pe-status').value;
        const list = rows.filter(r => !status || r.status === status);
        const pend = rows.filter(r => r.status === 'pendente').length;
        $('pe-summary').innerHTML = `<b>${esc(scopeLabel())}</b> · ${new Set(rows.map(r => r.student_id)).size} aluno(s) com exercícios · ` +
            `${pend} pendente(s) · ${rows.filter(r => r.status === 'concluido').length} concluído(s)`;
        if (!list.length) {
            $('pe-table').innerHTML = '<div class="pe-empty">Nenhum exercício neste filtro. Use <b>Gerar exercícios</b> para criar a partir do Graph KT.</div>';
            return;
        }
        let html = '<table class="pe-t"><thead><tr><th>Aluno</th><th>Turma</th><th>Ano</th><th>Jogo</th><th>Operação</th><th>Nível</th><th>Tipo</th><th>Origem</th><th>Conceito</th><th>Estado</th><th></th></tr></thead><tbody>';
        list.forEach(r => {
            html += `<tr class="pe-${esc(r.status)}"><td><b>${esc(r.aluno)}</b></td><td>${esc(r.turmas || '—')}</td><td>${esc(r.ano_letivo || '—')}</td>` +
                `<td>${esc(r.jogo)}</td><td>${esc(r.operacao)}</td><td>${r.difficulty}</td><td>${esc(TIPO[r.tipo] || r.tipo)}</td><td>${r.origem === 'professor' ? 'Professor' : 'Trilha'}</td>` +
                `<td title="${esc(r.motivo)}">${esc(r.conceito || '—')}</td>` +
                `<td><span class="pe-badge pe-b-${esc(r.status)}">${esc(STATUS[r.status] || r.status)}</span>${r.tentativas ? ` <small>${r.tentativas} tent.</small>` : ''}</td>` +
                `<td>${r.status === 'pendente' ? `<button class="pe-btn pe-btn-sm" data-dismiss="${r.id}" data-student="${r.student_id}">Retirar</button>` : ''}</td></tr>`;
        });
        $('pe-table').innerHTML = html + '</tbody></table>';
    }

    function load() {
        say('Carregando…');
        $('pe-table').innerHTML = '';
        return http('api/graph_kt/manage_exercises?' + scopeQuery()).then(r => {
            if (!r.success) { say(r.message || 'Não foi possível carregar os exercícios.', 'err'); return; }
            rows = r.data.exercicios || [];
            say('');
            render();
        }).catch(() => say('Falha de rede ao carregar os exercícios.', 'err'));
    }

    function act(body, confirmText) {
        if (busy) return;
        if (confirmText && !window.confirm(confirmText)) return;
        busy = true; say('Aguarde…');
        http('api/graph_kt/manage_exercises', Object.assign({}, scope(), body)).then(r => {
            busy = false;
            say(r.message || '', r.success ? 'ok' : 'err');
            if (r.success) load().then(() => say(r.message, 'ok'));
        }).catch(() => { busy = false; say('Falha de rede.', 'err'); });
    }

    function close() {
        if (el) { el.remove(); el = null; }
        if (location.hash === '#exercicios') history.replaceState(null, '', location.pathname + location.search);
    }

    function css() {
        if (document.getElementById('pe-css')) return;
        const s = document.createElement('style');
        s.id = 'pe-css';
        s.textContent = `
#prof-ex{position:fixed;inset:0;z-index:99999;background:#f5f7fa;overflow:auto;font-family:'Segoe UI',Roboto,Arial,sans-serif;color:#1b2437}
#prof-ex .pe-wrap{max-width:1200px;margin:0 auto;padding:22px 18px 40px}
#prof-ex .pe-top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:6px}
#prof-ex h1{margin:0;font-size:24px;font-weight:700}
#prof-ex .pe-sub{margin:0 0 16px;color:#6b778c}
#prof-ex .pe-bar{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;background:#fff;border:1px solid #e3e8ef;border-radius:12px;padding:14px;box-shadow:0 2px 8px rgba(16,24,40,.05)}
#prof-ex .pe-f{display:flex;flex-direction:column;gap:4px;min-width:140px}
#prof-ex .pe-f label{margin:0;font-size:12px;font-weight:600;color:#6b778c}
#prof-ex select{height:34px;border:1px solid #cfd6e0;border-radius:8px;padding:0 8px;background:#fff}
#prof-ex .pe-btn{height:34px;border:1px solid #cfd6e0;border-radius:8px;background:#fff;padding:0 14px;cursor:pointer;font-weight:600;color:#1b2437}
#prof-ex .pe-btn:hover{background:#eef2f7}
#prof-ex .pe-btn-p{background:#1565c0;border-color:#1565c0;color:#fff}
#prof-ex .pe-btn-p:hover{background:#0f4f9a}
#prof-ex .pe-btn-d{color:#b3261e;border-color:#e6b8b4}
#prof-ex .pe-btn-sm{height:26px;padding:0 10px;font-size:12px;color:#b3261e;border-color:#e6b8b4}
#prof-ex .pe-sum{margin:14px 2px 8px;color:#44506a}
#prof-ex .pe-msg{min-height:20px;margin:4px 2px;font-size:13px;color:#44506a}
#prof-ex .pe-ok{color:#1e7a3c}#prof-ex .pe-err{color:#b3261e}
#prof-ex .pe-card{background:#fff;border:1px solid #e3e8ef;border-radius:12px;box-shadow:0 2px 8px rgba(16,24,40,.05);overflow:auto}
#prof-ex .pe-t{width:100%;border-collapse:collapse;font-size:13px}
#prof-ex .pe-t th{position:sticky;top:0;background:#f0f3f8;text-align:left;padding:9px 10px;font-size:12px;color:#44506a;border-bottom:1px solid #e3e8ef}
#prof-ex .pe-t td{padding:8px 10px;border-bottom:1px solid #eef1f6;vertical-align:middle}
#prof-ex .pe-badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:700}
#prof-ex .pe-b-pendente{background:#fff3e0;color:#b45309}#prof-ex .pe-b-concluido{background:#e6f4ea;color:#1e7a3c}#prof-ex .pe-b-dispensado{background:#eceff3;color:#6b778c}
#prof-ex .pe-dispensado td{color:#8a94a6}
#prof-ex .pe-empty{padding:34px;text-align:center;color:#6b778c}`;
        document.head.appendChild(s);
    }

    function open() {
        if (el) return;
        css();
        el = document.createElement('div');
        el.id = 'prof-ex';
        el.innerHTML = `<div class="pe-wrap">
            <div class="pe-top"><h1>Gerir exercícios</h1>
                <div><button class="pe-btn" id="pe-menu">Menu do professor</button> <button class="pe-btn pe-btn-p" id="pe-close">Voltar ao jogo</button></div></div>
            <p class="pe-sub">Veja e gira os exercícios adaptativos de todas as turmas, por ano letivo, turma ou aluno.</p>
            <div class="pe-bar">
                <div class="pe-f"><label for="pe-year">Ano letivo</label><select id="pe-year"></select></div>
                <div class="pe-f"><label for="pe-semester">Semestre</label><select id="pe-semester"><option value="">Todos</option><option value="1">1º</option><option value="2">2º</option></select></div>
                <div class="pe-f"><label for="pe-class">Turma</label><select id="pe-class"></select></div>
                <div class="pe-f"><label for="pe-student">Aluno</label><select id="pe-student"></select></div>
                <div class="pe-f"><label for="pe-status">Estado</label><select id="pe-status"><option value="">Todos</option><option value="pendente">Pendentes</option><option value="concluido">Concluídos</option><option value="dispensado">Retirados</option></select></div>
                <button class="pe-btn" id="pe-filter">Filtrar</button>
                <button class="pe-btn pe-btn-p" id="pe-gen">Gerar exercícios</button>
                <button class="pe-btn pe-btn-d" id="pe-clear">Retirar pendentes</button>
            </div>
            <div class="pe-sum" id="pe-summary"></div>
            <div class="pe-msg" id="pe-msg"></div>
            <div class="pe-card" id="pe-table"></div></div>`;
        document.body.appendChild(el);

        $('pe-close').onclick = close;
        $('pe-menu').onclick = () => { location.href = ROOT + 'professor/dashboard'; };
        $('pe-filter').onclick = load;
        $('pe-status').onchange = render;
        $('pe-student').onchange = load;
        $('pe-year').onchange = () => { fillClasses(''); loadStudents().then(load); };
        $('pe-semester').onchange = () => { fillClasses(''); loadStudents().then(load); };
        $('pe-class').onchange = () => loadStudents().then(load);
        $('pe-gen').onclick = () => act({ acao: 'gerar', max: 3 }, `Gerar exercícios do Graph KT para ${scopeLabel()}?`);
        $('pe-clear').onclick = () => act({ acao: 'dispensar_pendentes' }, `Retirar todos os exercícios pendentes de ${scopeLabel()}?`);
        $('pe-table').addEventListener('click', e => {
            const b = e.target.closest('[data-dismiss]');
            if (b) act({ acao: 'dispensar', id: +b.dataset.dismiss, student_id: +b.dataset.student });
        });

        http('professor/analytics/filters').then(r => {
            if (!r.success) throw new Error(r.message || 'Não foi possível carregar os filtros');
            data = { classes: r.data.classes || [], years: r.data.school_years || [], students: r.data.students || [] };
            $('pe-year').innerHTML = opt('', 'Todos') + data.years.map(y => opt(y, y)).join('');
            fillClasses('');
            fillStudents(data.students);
            return load();
        }).catch(e => say('Erro: ' + e.message, 'err'));
    }

    function check() {
        if (ud().role !== 'professor') return;
        if (location.hash === '#exercicios' || location.hash === '#gerar') {
            if (location.hash === '#gerar') history.replaceState(null, '', location.pathname + location.search + '#exercicios');
            open();
        } else if (el) { el.remove(); el = null; }
    }
    document.addEventListener('DOMContentLoaded', check);
    window.addEventListener('hashchange', check);
})();
