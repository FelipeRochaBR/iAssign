/**
 * Painel lateral do Tutor IA — tutor-ia.html (estudante)
 * LInE - Free Education, Private Data
 *
 * Dois separadores, com dados da Trilha das Conquistas (BKT + Graph KT, api/graph_kt/student):
 *   Perguntas orientadas  temas (erros recentes, conceitos não dominados) e perguntas
 *                         prontas para o tutor socrático.
 *   Revisão e erros       pré-requisitos a rever e a raiz provável dos erros recentes,
 *                         com ações "Rever com o tutor" e "Praticar no jogo".
 * Ambos vieram da Trilha (grafo-conhecimento.html#trilha). As perguntas são enviadas
 * ao chat por window.tutorIaAsk (js/tutor-ia-chat.js). Só o domínio MEDIDO conta
 * como domínio; o indício do grafo aparece sempre como indício.
 */
(function () {
    'use strict';

    // páginas fora da raiz do site (professor/tutor) definem os caminhos absolutos
    const API = window.IFR_GRAPH_KT_STUDENT_URL || './app/index.php/api/graph_kt/student';
    const GAME = window.IFR_GAME_URL || './index.html';
    // operador do conceito → partida do jogo (mesmo catálogo de GraphKt_service::GAME_CATALOG)
    const PLAY = {
        plus: 'squareOne:plus',
        minus: 'squareOne:minus',
        equal: 'squareTwo:minus',
        mixed: 'circleOne:mixed',
        times: 'squareThree:times',
        divide: 'squareFour:divide',
        plane: 'planeOne:first',
        fractions_mixed: 'mixedOne:mixed',
    };
    const VERDICT = {
        pre_requisito: ['Raiz num pré-requisito', 'tg-v-red'],
        indicio_pre_requisito: ['Indício num pré-requisito', 'tg-v-amber'],
        verificar_pre_requisito: ['Pré-requisito sem dados', 'tg-v-amber'],
        proprio_conceito: ['Dificuldade no próprio conceito', 'tg-v-blue'],
    };
    const pct = v => Math.round(v * 100) + '%';
    let state = null;
    let current = null;
    let tab = location.hash === '#revisao' ? 'revisao' : 'perguntas';

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    // ─── Dados ───────────────────────────────────────────────────────────────

    function feedbackQuestion(st) {
        const erros = st.diagnosticos.map(d => d.label);
        const raizes = [...new Set(st.diagnosticos.filter(d => d.raiz && d.raiz.evidencia === 'direta').map(d => d.raiz.label))];
        const naoDominados = st.conceitos.filter(c => c.dominio !== null && c.status !== 'dominado').map(c => `${c.label} (${pct(c.dominio)})`);
        const partes = ['Olá, tutor! Preciso de ajuda com frações.'];
        if (erros.length) partes.push(`Errei exercícios recentes de ${erros.join(' e ')}.`);
        if (naoDominados.length) partes.push(`Ainda não domino: ${naoDominados.join(', ')}.`);
        if (raizes.length) partes.push(`A minha trilha indica que a dificuldade pode vir de ${raizes.join(' e ')}.`);
        if (!erros.length && !naoDominados.length && st.proximos_passos.length) partes.push(`Quero começar a aprender ${st.proximos_passos[0].label}.`);
        partes.push('Pode me ajudar a entender com perguntas e pistas, sem me dar a resposta pronta?');
        return { texto: partes.join(' '), gameResultId: (st.diagnosticos.find(d => d.ultimo_erro_game_result_id) || {}).ultimo_erro_game_result_id || null };
    }

    function topics(st) {
        const byId = Object.fromEntries(st.conceitos.map(c => [c.concept_id, c]));
        const out = [];
        const add = (c, extra) => { if (c && !out.some(t => t.concept_id === c.concept_id)) out.push(Object.assign({ concept_id: c.concept_id, label: c.label, dominio: c.dominio }, extra)); };
        st.diagnosticos.forEach(d => add(byId[d.concept_id], { erros: d.erros_30d, diag: d }));
        st.conceitos.filter(c => c.dominio !== null && c.status !== 'dominado').forEach(c => add(c, {}));
        if (!out.length && st.proximos_passos.length) add(byId[st.proximos_passos[0].concept_id], { novo: true });
        return out;
    }

    function questionsFor(t) {
        const q = [];
        if (t.erros) q.push({ txt: `Errei ${t.erros} exercício(s) de ${t.label}. Pode me ajudar a descobrir onde estou errando, com perguntas e pistas?`, gr: t.diag && t.diag.ultimo_erro_game_result_id });
        if (t.diag && t.diag.raiz && t.diag.veredito !== 'proprio_conceito') q.push({ txt: `A minha trilha diz que a dificuldade em ${t.label} pode vir de ${t.diag.raiz.label}. Pode revisar ${t.diag.raiz.label} comigo primeiro?` });
        q.push({ txt: t.novo ? `Quero começar a aprender ${t.label}. Por onde começo? Pode me explicar com um exemplo e me fazer perguntas?`
                             : `Ainda não entendi bem ${t.label}. Pode me explicar com um exemplo do dia a dia e me fazer perguntas?` });
        q.push({ txt: `Pode me fazer uma pergunta curta para eu testar se já entendi ${t.label}?` });
        q.push({ txt: `Qual é o erro mais comum em ${t.label} e como posso evitá-lo?` });
        return q;
    }

    /** Pré-requisitos a rever: base não dominada de conceitos praticados + raiz provável dos erros. */
    function reviewItems(st) {
        const byLabel = Object.fromEntries(st.conceitos.map(c => [c.label, c]));
        const map = new Map();
        const add = (label, reason) => {
            const c = byLabel[label];
            if (!c) return;
            if (!map.has(label)) map.set(label, { c, motivos: [] });
            if (!map.get(label).motivos.includes(reason)) map.get(label).motivos.push(reason);
        };
        st.diagnosticos.forEach(d => {
            if (d.raiz && d.veredito !== 'proprio_conceito') add(d.raiz.label, `Raiz provável dos erros em ${d.label}.`);
        });
        st.conceitos.filter(c => c.prereq_nao_dominado).forEach(c => add(c.label, `Base de ${c.pre_requisito_de.join(', ')}, ainda não dominada.`));
        return [...map.values()];
    }

    // ─── Ações ───────────────────────────────────────────────────────────────

    function ask(text, opts) {
        if (!window.tutorIaAsk) return;
        const ok = window.tutorIaAsk(text, opts);
        const msg = document.getElementById('tg-msg');
        if (msg) msg.textContent = ok === false ? 'Aguarde o tutor terminar a resposta anterior e tente de novo.' : '';
        if (ok !== false && window.innerWidth < 860) document.getElementById('tutor-ia-page-container').scrollIntoView({ behavior: 'smooth' });
    }

    // ─── Separador 1: perguntas orientadas ───────────────────────────────────

    function questionsHtml() {
        const ts = topics(state);
        if (!current && ts.length) current = ts[0].concept_id;
        const t = ts.find(x => x.concept_id === current);
        return `
            <p class="tg-intro">Escolha um tema da sua trilha e uma pergunta — o tutor responde com pistas, sem dar a resposta pronta.</p>
            <button type="button" class="tg-feedback" id="tg-feedback">
                <span class="glyphicon glyphicon-comment"></span>
                <span><b>Receber feedback personalizado</b><small>conversa nova sobre os seus erros e o que ainda não domina</small></span>
            </button>
            <div class="tg-label">O tutor pode conversar com você sobre</div>
            ${ts.length ? `<div class="tg-topics">${ts.map(x => `<button type="button" class="tg-topic${x.concept_id === current ? ' active' : ''}" data-cid="${x.concept_id}">
                    ${esc(x.label)}${x.erros ? ` <span class="tg-err">${x.erros} erro(s)</span>` : ''}${x.dominio != null ? ` <span class="tg-dom">${pct(x.dominio)}</span>` : ''}</button>`).join('')}</div>`
                : '<p class="tg-muted">Você ainda não tem erros nem conceitos em aberto. Pergunte o que quiser no chat!</p>'}
            ${t ? `<div class="tg-label">Perguntas sobre ${esc(t.label)}</div>
                <ul class="tg-questions">${questionsFor(t).map((q, i) => `<li><button type="button" data-q="${i}">${esc(q.txt)}</button></li>`).join('')}</ul>` : ''}`;
    }

    function bindQuestions(box) {
        const fb = feedbackQuestion(state);
        box.querySelector('#tg-feedback').onclick = () => ask(fb.texto, {
            newSession: true, gameResultId: fb.gameResultId,
            notice: 'Conversa sobre os conceitos que você ainda não domina e os erros recentes, indicada pela sua Trilha das Conquistas.',
        });
        box.querySelectorAll('.tg-topic').forEach(b => b.onclick = () => { current = +b.dataset.cid; render(); });
        const t = topics(state).find(x => x.concept_id === current);
        if (t) {
            const qs = questionsFor(t);
            box.querySelectorAll('[data-q]').forEach(b => b.onclick = () => ask(qs[+b.dataset.q].txt, { gameResultId: qs[+b.dataset.q].gr || null }));
        }
    }

    // ─── Separador 2: revisão de pré-requisitos e raiz dos erros ─────────────

    function statusChip(c) {
        if (c.dominio != null) {
            const cls = c.dominio >= 0.95 ? 'tg-s-green' : c.dominio >= 0.6 ? 'tg-s-blue' : 'tg-s-red';
            return `<span class="tg-status ${cls}">domínio ${pct(c.dominio)}</span>`;
        }
        return `<span class="tg-status tg-s-gray">não medido${c.estimativa != null ? ` · indício ~${pct(c.estimativa)}` : ''}</span>`;
    }

    function reviewHtml() {
        const items = reviewItems(state);
        const diags = state.diagnosticos;
        return `
            <p class="tg-intro">O que vale rever antes de avançar, segundo as suas respostas. Só o domínio <b>medido</b> conta como domínio; "indício" é uma suspeita do grafo.</p>
            <div class="tg-section-h"><span class="glyphicon glyphicon-link"></span> Revisão de pré-requisitos <span class="tg-count">${items.length}</span></div>
            ${items.length ? items.map((it, i) => `
                <article class="tg-card">
                    <div class="tg-card-top"><b>${esc(it.c.label)}</b>${statusChip(it.c)}</div>
                    <ul class="tg-reasons">${it.motivos.map(m => `<li>${esc(m)}</li>`).join('')}</ul>
                    <div class="tg-actions">
                        <button type="button" class="tg-btn" data-rev="${i}"><span class="glyphicon glyphicon-comment"></span> Rever com o tutor</button>
                        ${it.c.jogavel && PLAY[it.c.jogavel] ? `<a class="tg-btn tg-btn-sec" href="${GAME}#jogar=${PLAY[it.c.jogavel]}:1"><span class="glyphicon glyphicon-play"></span> Praticar no jogo</a>` : ''}
                    </div>
                </article>`).join('')
            : '<p class="tg-empty">Nenhum pré-requisito precisa de revisão agora. 👍</p>'}

            <div class="tg-section-h"><span class="glyphicon glyphicon-search"></span> Raiz dos erros recentes <span class="tg-count">${diags.length}</span> <small>últimos 30 dias</small></div>
            ${diags.length ? diags.map((d, i) => {
                const v = VERDICT[d.veredito] || [d.veredito, ''];
                return `<article class="tg-card">
                    <div class="tg-card-top"><b>${esc(d.label)}</b><span class="tg-status tg-s-red">${d.erros_30d} erro(s)</span></div>
                    <span class="tg-verdict ${v[1]}">${esc(v[0])}</span>
                    ${d.caminho && d.caminho.length > 1 ? `<div class="tg-path">${d.caminho.map((c, k) => (k ? '<span class="tg-arr">›</span>' : '') + `<span class="tg-step${k === 0 ? ' root' : ''}">${esc(c)}</span>`).join('')}</div>` : ''}
                    <p class="tg-expl">${esc(d.explicacao)}</p>
                    <div class="tg-actions">
                        <button type="button" class="tg-btn" data-err="${i}"><span class="glyphicon glyphicon-comment"></span> Entender este erro com o tutor</button>
                    </div>
                </article>`;
            }).join('') : '<p class="tg-empty">Nenhum erro nos últimos 30 dias. 👍</p>'}`;
    }

    function bindReview(box) {
        const items = reviewItems(state);
        box.querySelectorAll('[data-rev]').forEach(b => b.onclick = () => {
            const it = items[+b.dataset.rev];
            ask(`Quero rever ${it.c.label}. ${it.motivos.join(' ')} Pode me fazer perguntas para ver se eu já entendo ${it.c.label}, com pistas e sem dar a resposta?`);
        });
        box.querySelectorAll('[data-err]').forEach(b => b.onclick = () => {
            const d = state.diagnosticos[+b.dataset.err];
            const raiz = d.raiz && d.veredito !== 'proprio_conceito' ? ` A minha trilha diz que a causa pode estar em ${d.raiz.label}.` : '';
            ask(`Errei ${d.erros_30d} exercício(s) de ${d.label}.${raiz} Pode me ajudar a entender onde estou errando, com perguntas e pistas?`,
                { gameResultId: d.ultimo_erro_game_result_id || null });
        });
    }

    // ─── Painel ──────────────────────────────────────────────────────────────

    function render() {
        const box = document.getElementById('tutor-guided');
        const nRev = reviewItems(state).length + state.diagnosticos.length;
        box.innerHTML = `
            <div class="tg-tabs" role="tablist" aria-label="Apoio do tutor">
                <button type="button" role="tab" class="tg-tab${tab === 'perguntas' ? ' active' : ''}" data-tab="perguntas" aria-selected="${tab === 'perguntas'}">
                    <span class="glyphicon glyphicon-question-sign"></span> Perguntas orientadas</button>
                <button type="button" role="tab" class="tg-tab${tab === 'revisao' ? ' active' : ''}" data-tab="revisao" aria-selected="${tab === 'revisao'}">
                    <span class="glyphicon glyphicon-link"></span> Revisão e erros${nRev ? ` <span class="tg-badge">${nRev}</span>` : ''}</button>
            </div>
            <div class="tg-body">${tab === 'perguntas' ? questionsHtml() : reviewHtml()}</div>
            <div class="tg-msg" id="tg-msg" role="status"></div>`;
        box.querySelectorAll('.tg-tab').forEach(b => b.onclick = () => { tab = b.dataset.tab; render(); });
        if (tab === 'perguntas') bindQuestions(box); else bindReview(box);
    }

    window.initTutorGuided = function () {
        const box = document.getElementById('tutor-guided');
        if (!box) return;
        box.innerHTML = '<p class="tg-muted"><span class="glyphicon glyphicon-refresh"></span> Carregando as suas dúvidas da trilha…</p>';
        fetch(API, { credentials: 'include' })
            .then(r => r.text().then(txt => {
                try { return JSON.parse(txt); }
                catch (e) { throw new Error('resposta inesperada do servidor (HTTP ' + r.status + ')'); }
            }))
            .then(d => { if (!d.success) throw new Error(d.message || 'Erro'); state = d.data; render(); })
            .catch(e => { box.innerHTML = `<p class="tg-muted">Não foi possível carregar o apoio da trilha: ${esc(e.message)}</p>`; });
    };
})();
