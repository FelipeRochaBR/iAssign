/**
 * Dashboard do estudante — só o essencial:
 *   1. nível atual · 2. domínio dos conceitos · 3. exercícios realizados
 *   4. corretos e incorretos · 5. evolução da aprendizagem · 6. próxima atividade
 * Fontes: student/stats (contagens + evolução diária) e api/graph_kt/student
 * (domínio MEDIDO pelo BKT, nível e próxima atividade do Graph KT).
 * Gráficos em SVG próprio (a CSP do site não libera bibliotecas de gráficos).
 */
(function () {
    'use strict';

    const API = window.IFR_API || {};
    const SVGNS = 'http://www.w3.org/2000/svg';
    const pct = v => (v == null ? '—' : Math.round(v * 100) + '%');
    const $ = id => document.getElementById(id);

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }
    function getJson(url) {
        return fetch(url, { credentials: 'include' }).then(r => r.json().catch(() => ({ success: false, message: 'Resposta inválida (HTTP ' + r.status + ')' })));
    }
    function el(name, attrs, parent) {
        const n = document.createElementNS(SVGNS, name);
        Object.keys(attrs || {}).forEach(k => n.setAttribute(k, attrs[k]));
        if (parent) parent.appendChild(n);
        return n;
    }
    const masteryColor = v => (v >= 0.95 ? '#22a565' : v >= 0.6 ? '#2563eb' : v >= 0.4 ? '#f2a516' : '#e5484d');

    // ─── 3 + 4. Exercícios ──────────────────────────────────────────────────

    function renderExercises(s) {
        const total = s.total_attempts, hits = s.total_hits;
        const wrong = s.total_wrong != null ? s.total_wrong : s.total_errors;
        const rate = total ? Math.round(hits / total * 100) + '%' : '—';
        $('sd-rate').textContent = rate;
        $('sd-k-rate').textContent = rate;
        $('sd-k-ex').textContent = String(total || 0);
        $('sd-k-ex-s').textContent = `${hits || 0} acerto(s)`;
        if (window.IfrCharts) {
            IfrCharts.donut($('sd-qsum'), {
                items: [
                    { label: 'Corretas', value: hits, color: '#2563eb' },
                    { label: 'Erradas', value: wrong, color: '#93c5fd' },
                    { label: 'Tempo esgotado', value: s.total_timeouts || 0, color: '#dbe3ee' },
                ],
                centerValue: total, centerLabel: 'realizadas', ariaLabel: 'Resumo das questões',
            });
        }
    }

    /** Desempenho por conceito (tentativas × acertos), da Análise de erros. */
    function renderPerformance(a) {
        const cs = a.conceitos.slice().sort((x, y) => x.level - y.level || x.concept_id - y.concept_id);
        if (!window.IfrCharts) return;
        IfrCharts.columns($('sd-perf'), {
            mode: 'overlay', integerTicks: true, labels: cs.map(c => c.label), ariaLabel: 'Tentativas e acertos por conceito',
            format: v => String(Math.round(v)),
            series: [
                { name: 'Tentativas', color: '#3b6fe6', values: cs.map(c => c.respostas) },
                { name: 'Acertos', color: '#22c55e', values: cs.map(c => c.acertos) },
            ],
        });    }

    // ─── 5. Evolução ────────────────────────────────────────────────────────

    /** Curva suave (Catmull-Rom → Bézier), com o y limitado à área do gráfico. */
    function smooth(pts, yMin, yMax) {
        if (pts.length < 2) return '';
        const c = v => Math.max(yMin, Math.min(yMax, v));
        let d = 'M' + pts[0][0] + ',' + pts[0][1];
        for (let i = 0; i < pts.length - 1; i++) {
            const p0 = pts[i - 1] || pts[i], p1 = pts[i], p2 = pts[i + 1], p3 = pts[i + 2] || p2;
            const c1 = [p1[0] + (p2[0] - p0[0]) / 6, c(p1[1] + (p2[1] - p0[1]) / 6)];
            const c2 = [p2[0] - (p3[0] - p1[0]) / 6, c(p2[1] - (p3[1] - p1[1]) / 6)];
            d += ' C' + c1 + ' ' + c2 + ' ' + p2[0] + ',' + p2[1];
        }
        return d;
    }

    // ─── Evolução por período: Diário / Semanal / Mensal / Trimestral / Anual ──
    const PERIOD_UNIT = { diario: 'do dia', semanal: 'da semana', mensal: 'do mês', trimestral: 'do trimestre', anual: 'do ano' };
    const PERIOD_NAME = { diario: ['Últimos', 'dias'], semanal: ['Últimas', 'semanas'], mensal: ['Últimos', 'meses'],
                          trimestral: ['Últimos', 'trimestres'], anual: ['Últimos', 'anos'] };
    let evoData = null;
    let period = 'diario';
    try { period = localStorage.getItem('sd_evo_period') || 'diario'; } catch (e) {}
    const fmtDate = s => s.split('-').reverse().join('/');

    function showPeriod(p) {
        if (!evoData || !evoData[p]) p = 'diario';
        period = p;
        try { localStorage.setItem('sd_evo_period', p); } catch (e) {}
        document.querySelectorAll('.sd-periods button').forEach(b => {
            const on = b.dataset.period === p;
            b.classList.toggle('active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        $('sd-evo-unit').textContent = PERIOD_UNIT[p];
        const pts = evoData ? evoData[p] : [];
        renderEvolution(pts);
        renderEvoSummary(pts, p);
    }

    /** Resumo do intervalo mostrado: exercícios, taxas de acerto e erro e variação do domínio. */
    function renderEvoSummary(pts, p) {
        const box = $('sd-evo-summary');
        if (!pts || !pts.length) { box.innerHTML = ''; return; }
        const ex = pts.reduce((s, d) => s + d.exercicios, 0);
        const ok = pts.reduce((s, d) => s + d.acertos, 0);
        const doms = pts.map(d => d.dominio_medio).filter(v => v != null);
        let delta = '';
        if (doms.length >= 2) {
            const dv = Math.round((doms[doms.length - 1] - doms[0]) * 100);
            delta = `<span>Domínio: <b>${pct(doms[0])} → ${pct(doms[doms.length - 1])}</b> <b class="${dv >= 0 ? 'up' : 'down'}">${dv >= 0 ? '▲ +' : '▼ '}${dv} p.p.</b></span>`;
        } else if (doms.length) {
            delta = `<span>Domínio: <b>${pct(doms[0])}</b></span>`;
        }
        const one = { dias: 'dia', semanas: 'semana', meses: 'mês', trimestres: 'trimestre', anos: 'ano' };
        const head = pts.length === 1
            ? `${PERIOD_NAME[p][0] === 'Últimas' ? 'Última' : 'Último'} <b>1</b> ${one[PERIOD_NAME[p][1]]}`
            : `${PERIOD_NAME[p][0]} <b>${pts.length}</b> ${PERIOD_NAME[p][1]}`;
        box.innerHTML = `<span>${head} com atividade</span>
            <span>Exercícios: <b>${ex}</b></span>
            <span>Taxa de acerto: <b>${ex ? Math.round(ok / ex * 100) + '%' : '—'}</b></span>
            <span>Taxa de erros: <b>${ex ? Math.round((ex - ok) / ex * 100) + '%' : '—'}</b></span>${delta}`;
    }

    function renderEvolution(days) {
        const box = $('sd-evo-chart');
        if (!days || !days.length) {
            box.innerHTML = '<p class="sd-muted">' + (PRO() ? 'Ainda não há atividade neste filtro.' : 'Ainda não há atividade. Jogue algumas partidas para ver a sua evolução aqui.') + '</p>';
            return;
        }
        const W = 680, H = 300, L = 40, R = 30, T = 14, B = 30;
        const iw = W - L - R, ih = H - T - B;
        const x = i => L + (days.length === 1 ? iw / 2 : i * iw / (days.length - 1));
        const y = v => T + ih - v * ih;

        box.innerHTML = '';
        const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, role: 'img', 'aria-label': 'Evolução do domínio médio, da taxa de acerto e da taxa de erros por período' }, box);
        const defs = el('defs', {}, svg);
        [['sd-grad-blue', '#2563eb'], ['sd-grad-green', '#22a565']].forEach(([id, col]) => {
            const g = el('linearGradient', { id, x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
            el('stop', { offset: '0%', 'stop-color': col, 'stop-opacity': 0.28 }, g);
            el('stop', { offset: '100%', 'stop-color': col, 'stop-opacity': 0.02 }, g);
        });

        const grid = el('g', { class: 'grid' }, svg);
        const axis = el('g', { class: 'axis' }, svg);
        [0, 0.25, 0.5, 0.75, 1].forEach(v => {
            el('line', { x1: L, x2: W - R, y1: y(v), y2: y(v) }, grid);
            el('text', { x: L - 8, y: y(v) + 4, 'text-anchor': 'end' }, axis).textContent = Math.round(v * 100) + '%';
        });
        const step = Math.ceil(days.length / 7);
        days.forEach((d, i) => {
            if (i % step && i !== days.length - 1) return;
            el('text', { x: x(i), y: H - 8, 'text-anchor': 'middle' }, axis).textContent = d.rotulo || fmtDate(d.dia).slice(0, 5);
        });

        const series = [
            { key: 'dominio', color: '#2563eb', grad: 'sd-grad-blue', cls: 'pt-blue', label: 'Domínio médio',
              val: d => d.dominio_medio },
            { key: 'acerto', color: '#22a565', grad: 'sd-grad-green', cls: 'pt-green', label: 'Taxa de acerto',
              val: d => (d.exercicios ? d.acertos / d.exercicios : null) },
            { key: 'erros', color: '#e5484d', cls: 'pt-red', label: 'Taxa de erros',
              val: d => (d.exercicios ? (d.exercicios - d.acertos) / d.exercicios : null) },
        ];
        series.forEach(s => {
            const pts = days.map((d, i) => [x(i), s.val(d) == null ? null : y(s.val(d)), d]).filter(p => p[1] != null);
            if (!pts.length) return;
            const line = smooth(pts.map(p => [p[0], p[1]]), T, T + ih);
            if (line) {
                if (s.grad) el('path', { d: line + ` L${pts[pts.length - 1][0]},${T + ih} L${pts[0][0]},${T + ih} Z`, fill: `url(#${s.grad})` }, svg);
                el('path', { d: line, fill: 'none', stroke: s.color, 'stroke-width': 2.5, 'stroke-linecap': 'round' }, svg);
            }
            pts.forEach(p => {
                const c = el('circle', { cx: p[0], cy: p[1], r: 4, class: s.cls }, svg);
                const d = p[2];
                const when = d.inicio ? (d.inicio === d.fim ? fmtDate(d.inicio) : `${d.rotulo} (${fmtDate(d.inicio)} a ${fmtDate(d.fim)})`) : fmtDate(d.dia);
                el('title', {}, c).textContent = `${when} — ${s.label}: ${pct(s.val(d))}` +
                    ` (${d.acertos} de ${d.exercicios} exercício(s) corretos${d.dias_ativos > 1 ? `, ${d.dias_ativos} dias com atividade` : ''})`;
            });
        });
    }

    // ─── 1, 2 e 6. Nível, domínio e próxima atividade (Graph KT) ────────────

    const LEVEL = { sem_dados: 'Começando', 'iniciante': 'Iniciante', 'intermediário': 'Intermediário', 'avançado': 'Avançado' };
    const PRO = () => (window.IFR_DASH || {}).mode === 'professor'; // textos e botões do professor

    /** Botão «Modo voz» (só o ícone, sem texto) da próxima atividade: lê o conceito, o nível e o motivo. */
    function voiceButton() {
        if (!window.IfrSpeech || !IfrSpeech.supported) return '';
        return `<button type="button" class="sd-voice" id="sd-next-voice" aria-pressed="false" aria-label="Modo voz: ouvir esta atividade" title="Modo voz">
            <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0 0 14 8v8a4.5 4.5 0 0 0 2.5-4zM14 3.2v2.1a7 7 0 0 1 0 13.4v2.1a9 9 0 0 0 0-17.6z"/></svg></button>`;
    }
    function wireVoice(n) {
        const b = $('sd-next-voice');
        if (!b) return;
        const stop = () => { IfrSpeech.stop(); b.setAttribute('aria-pressed', 'false'); };
        b.addEventListener('click', () => {
            if (b.getAttribute('aria-pressed') === 'true') { stop(); return; }
            const txt = `${n.label}. ${n.operador_label}, nível ${n.dificuldade}.` + (n.p_acerto != null ? ` Chance de acerto estimada em ${Math.round(n.p_acerto * 100)} por cento.` : '') + ` ${n.motivo || ''}`;
            b.setAttribute('aria-pressed', 'true');
            if (!IfrSpeech.say(txt, { lang: 'pt-BR', onend: stop, onerror: stop })) stop();
        });
    }

    function renderState(st) {
        const r = st.resumo;
        $('sd-level').textContent = LEVEL[r.nivel] || r.nivel;
        $('sd-mastery').textContent = pct(r.dominio_medio);
        const C = 2 * Math.PI * 50;
        $('sd-ring-fg').setAttribute('stroke-dasharray', (r.dominio_medio || 0) * C + ' ' + C);
        const dominados = r.categorias ? r.categorias.dominado : r.dominados;
        const cov = r.cobertura;
        $('sd-hero-foot').textContent = r.conceitos_medidos
            ? (cov ? `${cov.medidos} de ${cov.mensuraveis} conceitos do jogo praticados` : `${r.conceitos_medidos} de ${r.total} conceitos praticados`) + ` · ${dominados} dominado(s)`
            : (PRO() ? 'Ainda não há respostas para medir o domínio neste filtro.' : 'Jogue para medir o seu domínio dos conceitos.');
        $('sd-level').title = (PRO() ? 'O nível considera o domínio e quantos conceitos já foram cobertos' : 'O nível considera o domínio e quantos conceitos você já cobriu') +
            (cov && cov.pontuacao != null ? ` (pontuação ${pct(cov.pontuacao)})` : '');

        // Cartões de indicadores
        const cats = r.categorias || {};
        $('sd-k-dom').textContent = String(cats.dominado != null ? cats.dominado : r.dominados).padStart(2, '0');
        $('sd-k-dev').textContent = String(cats.desenvolvimento || 0).padStart(2, '0');
        if (cats.dificuldade) $('sd-k-dev-s').textContent = `${cats.dificuldade} conceito(s) com dificuldade`;
        const weakest = st.conceitos.filter(c => c.dominio != null && c.dominio < 0.95).sort((a, b) => a.dominio - b.dominio)[0];
        if (weakest) $('sd-k-weak').textContent = 'Conceito mais fraco: ' + weakest.label;
        const totalC = r.total != null ? r.total : st.conceitos.length;
        const domC = cats.dominado != null ? cats.dominado : (r.dominados || 0);
        $('sd-k-prog').textContent = totalC ? Math.round(domC / totalC * 100) + '%' : '—';
        $('sd-k-prog-s').textContent = `${domC} de ${totalC} etapas da trilha`;
        $('sd-k-new').textContent = String(cats.nao_praticado != null ? cats.nao_praticado : Math.max(0, totalC - (r.conceitos_medidos || 0))).padStart(2, '0');

        // 2. Domínio por conceito — só o que foi MEDIDO nas respostas do aluno
        const measured = st.conceitos.filter(c => c.dominio != null).sort((a, b) => b.dominio - a.dominio);
        const untouched = st.conceitos.length - measured.length;
        renderComparison(measured, untouched);
        if (PRO()) renderDomAttGroup(st);

        // 6. Próxima atividade
        const n = st.proxima_atividade;
        $('sd-next').innerHTML = n
            ? `<div class="sd-next-title"><p class="sd-next-concept">${esc(n.label)}</p>${voiceButton()}</div>
               <div class="sd-chips">
                   <span class="sd-chip">${esc(n.operador_label)}</span>
                   <span class="sd-chip">Nível ${esc(n.dificuldade)}</span>
                   ${n.p_acerto != null ? `<span class="sd-chip sd-chip-green">${pct(n.p_acerto)} de chance de acerto</span>` : ''}
               </div>
               <p class="sd-next-why">${esc(n.motivo)}</p>
               ${PRO() ? '' : `<a class="sd-btn" href="${esc(API.game)}#exercicios">▶ Jogar agora</a>`}`
            : (PRO() ? '<p class="sd-next-why">Sem recomendação no momento para este filtro.</p>'
                     : `<p class="sd-next-why">Nenhuma atividade pendente agora. Continue praticando no jogo.</p>
                        <a class="sd-btn" href="${esc(API.game)}">▶ Ir para o jogo</a>`);
        if (n) wireVoice(n);
    }

    /** Sua trilha de aprendizagem: os conceitos na ordem da trilha, cada um com o seu estado (api/graph_kt/trail_overview). */
    const TRAIL_ST = { dominado: 'Dominado', aprendizagem: 'Em aprendizagem', recomendado: 'Recomendado', bloqueado: 'Bloqueado', nao_iniciado: 'Ainda não iniciado' };
    const TRAIL_SHORT = { aprendizagem: 'Aprendendo', nao_iniciado: 'Não iniciado' };
    let trailCards = [], trailSel = null;
    const SIT = { atendido: ['dominado', 'ok'], nao_atendido: ['a reforçar', 'gap'], nao_medido: ['não medido', 'none'] };

    function renderTrail(d) {
        if (!$('sd-trail')) return; // a trilha só aparece na página «Trilha das Conquistas»
        trailCards = d.mapa || [];
        trailSel = null;
        $('sd-trail').innerHTML = trailCards.length
            ? `<ol class="sd-trail" aria-label="Conceitos na ordem da trilha">` + trailCards.map((c, i) => {
                const st = c.estado, lbl = TRAIL_ST[st] || st;
                const txt = `${i + 1}. ${c.label}. ${lbl}.` + (c.dominio != null ? ` Domínio ${pct(c.dominio)}.` : '') + (c.proximo ? ' Próximo da trilha.' : '') + ' Clique para ver os detalhes e a atividade.';
                return `<li><button type="button" class="sd-trail-node st-${st}${c.proximo ? ' next' : ''}" data-cid="${c.concept_id}" aria-pressed="false" aria-label="${esc(txt)}" title="${esc(c.label)} · ${c.exercicios} exercício(s)">
                    <span class="sd-trail-top"><span class="sd-trail-n" aria-hidden="true">${i + 1}</span><span class="sd-trail-meta"><b>${c.dominio != null ? pct(c.dominio) : '—'}</b></span></span>
                    <span class="sd-trail-name">${esc(c.label)}</span>
                    <span class="sd-trail-bar" aria-hidden="true"><i style="width:${c.dominio != null ? Math.round(c.dominio * 100) : 0}%"></i></span>
                    <span class="sd-trail-pill">${c.proximo ? '★ Próximo' : esc(TRAIL_SHORT[st] || lbl)}</span>
                </button></li>`;
            }).join('') + `</ol><div id="sd-trail-detail" aria-live="polite"></div>`
            : '<p class="sd-muted">A trilha ainda não está disponível.</p>';
        document.querySelectorAll('#sd-trail .sd-trail-node').forEach(b => b.addEventListener('click', () => selectTrail(parseInt(b.dataset.cid, 10))));
    }

    /** «O que já domino» e «Precisa de atenção» do aluno (api/graph_kt/trail_overview): clicar num conceito abre o detalhe da trilha. */
    function renderDomAtt(d) {
        const dom = d.dominados || [], att = d.atencao || [];
        $('sd-dom-n').textContent = String(dom.length);
        $('sd-dom').innerHTML = dom.length
            ? `<ul class="sd-chips2">${dom.map(c => `<li><button type="button" class="sd-chip2 ok" data-cid="${c.concept_id}">✓ ${esc(c.label)} <small>${pct(c.dominio)}</small></button></li>`).join('')}</ul>`
            : '<p class="sd-muted">Ainda não há conceitos dominados: cada partida aproxima você do primeiro.</p>';
        $('sd-att-n').textContent = String(att.length);
        const game = API.game || './index.html', base = game.replace(/index\.html.*$/, '');
        $('sd-att').innerHTML = att.length
            ? `<ul class="sd-att-list">${att.slice(0, 3).map(a => `<li>
                    <button type="button" class="sd-att-name" data-cid="${a.concept_id}">${esc(a.label)}${a.dominio != null ? ` <small>${pct(a.dominio)}</small>` : ''}</button>
                    <p>${esc(a.mensagem)}</p>
                    <div class="sd-tr-actions">
                        ${a.tutor ? `<a class="sd-btn sd-btn-green sd-btn-xs" href="${esc(base)}tutor-ia.html?conceito=${a.concept_id}">💬 Tutor IA</a>` : ''}
                        ${a.jogo ? `<a class="sd-btn sd-btn-ghost sd-btn-xs" href="${esc(game)}#jogar=${a.jogo.game_name}:${a.jogo.operation}:${a.jogo.nivel}">▶ Jogo</a>` : ''}
                    </div></li>`).join('')}</ul>`
            : '<p class="sd-muted">Tudo em ordem por agora. Continue praticando!</p>';
        document.querySelectorAll('#sd-dom [data-cid], #sd-att [data-cid]').forEach(b => b.addEventListener('click', () => {
            const id = parseInt(b.dataset.cid, 10);
            if (!$('sd-trail-detail')) { const u = ($('sd-att') || {}).dataset && $('sd-att').dataset.trailUrl; if (u) window.location.href = u; return; }
            if (trailSel !== id) selectTrail(id); else $('sd-trail-detail').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }));
    }

    /** Critério do professor: a média do grupo. Domina = média ≥ 95%; atenção = média < 60% ou 1/3 dos alunos com dados abaixo de 60%. */
    function renderDomAttGroup(st) {
        const cs = (st.conceitos || []).filter(c => c.dominio != null);
        const dom = cs.filter(c => c.dominio >= 0.95).sort((a, b) => b.dominio - a.dominio);
        const att = cs.filter(c => c.dominio < 0.6 || (c.alunos > 0 && c.abaixo / c.alunos >= 1 / 3))
            .sort((a, b) => (b.abaixo / (b.alunos || 1)) - (a.abaixo / (a.alunos || 1)) || a.dominio - b.dominio);
        $('sd-dom-n').textContent = String(dom.length);
        $('sd-dom').innerHTML = dom.length
            ? `<ul class="sd-chips2">${dom.map(c => `<li><span class="sd-chip2 ok" title="${c.alunos} aluno(s) com dados">✓ ${esc(c.label)} <small>${pct(c.dominio)}</small></span></li>`).join('')}</ul>`
            : '<p class="sd-muted">Nenhum conceito com média de domínio ≥ 95% neste filtro.</p>';
        $('sd-att-n').textContent = String(att.length);
        const url = $('sd-att').dataset.errorsUrl;
        $('sd-att').innerHTML = att.length
            ? `<ul class="sd-att-list">${att.slice(0, 3).map(c => `<li>
                    <span class="sd-att-name">${esc(c.label)} <small>média ${pct(c.dominio)}</small></span>
                    <p>${c.abaixo} de ${c.alunos} aluno(s) abaixo de 60%. Vale retomar com o grupo.</p></li>`).join('')}</ul>`
              + (url ? `<a class="sd-link" href="${esc(url)}">ver a análise de erros ›</a>` : '')
            : '<p class="sd-muted">Nenhum conceito pede atenção especial neste filtro.</p>';
    }

    /** Detalhe do conceito (igual ao da Minha aprendizagem) com os botões que chamam a atividade. */
    function selectTrail(id) {
        trailSel = trailSel === id ? null : id;
        document.querySelectorAll('#sd-trail .sd-trail-node').forEach(b => b.setAttribute('aria-pressed', String(parseInt(b.dataset.cid, 10) === trailSel)));
        const box = $('sd-trail-detail');
        const c = trailCards.find(x => x.concept_id === trailSel);
        if (!c) { box.innerHTML = ''; return; }
        const game = API.game || './index.html';
        const base = game.replace(/index\.html.*$/, '');
        const tutor = base + 'tutor-ia.html';
        const hist = base + 'grafo-conhecimento.html#historico';
        const jogo = c.jogo ? `${game}#jogar=${c.jogo.game_name}:${c.jogo.operation}:${c.jogo.nivel}` : null;
        const lbl = TRAIL_ST[c.estado] || c.estado;
        const pre = (c.pre_requisitos || []).length
            ? `<ul class="sd-tr-list">${c.pre_requisitos.map(p => `<li><i class="sd-tr-dot ${SIT[p.situacao][1]}"></i>${esc(p.label)} <small>— ${p.situacao === 'nao_atendido' ? 'a reforçar (' + pct(p.dominio) + ')' : SIT[p.situacao][0]}</small></li>`).join('')}</ul>`
            : '<p class="sd-muted">Sem pré-requisitos: é um ponto de partida.</p>';
        const dep = (c.dependentes || []).length ? `<p class="sd-muted">Serve de base para: ${c.dependentes.map(esc).join(', ')}.</p>` : '';
        const exs = (c.exercicios_pendentes || []).length
            ? `<ul class="sd-tr-list">${c.exercicios_pendentes.map(x => `<li>${esc(x.jogo)} · ${esc(x.operacao)} · nível ${esc(x.nivel)}</li>`).join('')}</ul>`
            : '<p class="sd-muted">Nenhum exercício pendente.</p>';
        const dif = c.dificuldade
            ? `<p>${c.erros_pendentes ? c.erros_pendentes + ' erro(s) para entender melhor. ' : ''}${c.erros_30d ? c.erros_30d + ' erro(s) nos últimos 30 dias. ' : ''}Faz parte de aprender: vamos trabalhar nisso.</p>`
            : '<p class="sd-muted">Nenhuma dificuldade recorrente neste conceito.</p>';
        const acao = c.estado === 'dominado' ? 'Praticar de novo' : (c.exercicios ? 'Continuar aprendizagem' : 'Iniciar aprendizagem');
        box.innerHTML = `<div class="sd-tr-detail st-${c.estado}">
            <div class="sd-tr-head"><h3>${esc(c.label)} <span class="sd-trail-pill">${esc(lbl)}</span></h3>
                <button type="button" class="sd-tr-close" id="sd-tr-close" aria-label="Fechar detalhe">Fechar ✕</button></div>
            <div class="sd-tr-grid">
                <div><h4>O que é</h4><p>${esc(c.explicacao || c.objetivo)}</p>${c.objetivo && c.explicacao ? `<p class="sd-muted"><b>Objetivo:</b> ${esc(c.objetivo)}</p>` : ''}
                    <h4>Pré-requisitos</h4>${pre}${dep}</div>
                <div><h4>Desempenho</h4><ul class="sd-tr-list">
                        <li>Domínio medido: <b>${pct(c.dominio)}</b>${c.dominio == null ? ' (ainda não medido)' : ''}</li>
                        <li>Exercícios neste conceito: <b>${c.exercicios}</b></li>
                        ${c.p_acerto != null ? `<li>Chance de acerto estimada: <b>${pct(c.p_acerto)}</b></li>` : ''}
                        ${c.tendencia ? `<li>Tendência recente: <b>${c.tendencia > 0 ? '↑ a subir' : '↓ a descer'}</b></li>` : ''}</ul>
                    <h4>Dificuldades</h4>${dif}
                    <h4>Exercícios relacionados</h4>${exs}</div>
            </div>
            <div class="sd-tr-actions">
                ${jogo && c.estado !== 'bloqueado' ? `<a class="sd-btn" href="${esc(jogo)}">▶ ${acao}</a>` : ''}
                ${c.erros_pendentes > 0 ? `<a class="sd-btn sd-btn-green" href="${esc(tutor)}?conceito=${c.concept_id}">💬 Entender os erros com o Tutor IA</a>` : ''}
                ${c.estado === 'bloqueado' ? '<span class="sd-muted">Domine os pré-requisitos acima para liberar este conceito.</span>' : ''}
                <a class="sd-btn sd-btn-ghost" href="${esc(hist)}">📈 Ver histórico</a>
            </div></div>`;
        $('sd-tr-close').addEventListener('click', () => selectTrail(trailSel));
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    /** Comparação entre conceitos: ranking do domínio medido, com a média marcada e a diferença de cada conceito. */
    function renderComparison(measured, untouched) {
        const box = $('sd-cmp');
        const rest = untouched ? `<div class="sd-untouched">${untouched} conceito(s) ainda não praticado(s)</div>` : '';
        if (!measured.length) {
            box.innerHTML = '<p class="sd-muted">Nenhum conceito medido ainda.</p>' + rest;
            $('sd-cmp-note').textContent = '';
            return;
        }
        const avg = measured.reduce((s, c) => s + c.dominio, 0) / measured.length;
        const best = measured[0], worst = measured[measured.length - 1];
        $('sd-cmp-note').textContent = `Média ${pct(avg)} · mais forte: ${best.label} · mais fraco: ${worst.label}`;
        box.innerHTML = `<ol class="sd-cmp" aria-label="Domínio de cada conceito comparado com a média">` + measured.map((c, i) => {
            const diff = Math.round((c.dominio - avg) * 100);
            const dtxt = diff === 0 ? '= média' : (diff > 0 ? '+' + diff : String(diff)) + ' pts';
            return `<li class="sd-cmp-row">
                <span class="sd-cmp-rank">${i + 1}</span>
                <span class="sd-cmp-name">${esc(c.label)}</span>
                <span class="sd-cmp-track" role="img" aria-label="${esc(c.label)}: ${pct(c.dominio)}, ${dtxt}">
                    <i style="width:${Math.round(c.dominio * 100)}%;background:${masteryColor(c.dominio)}"></i>
                    <b style="left:${Math.round(avg * 100)}%" title="Média ${pct(avg)}"></b>
                </span>
                <span class="sd-cmp-val">${pct(c.dominio)}</span>
                <span class="sd-cmp-diff ${diff > 0 ? 'up' : diff < 0 ? 'down' : ''}">${dtxt}</span>
            </li>`;
        }).join('') + `</ol><div class="sd-cmp-legend"><span><i class="sd-cmp-avg"></i>média dos conceitos medidos</span></div>` + rest;
    }

    function fail(id, msg) { if (!$(id)) return; $(id).innerHTML = `<p class="sd-muted">${esc(msg)}</p>`; }

    // ─── Carregamento ───────────────────────────────────────────────────────

    function applyStats(d) {
        renderExercises(d);
        evoData = d.evolucao_periodos || { diario: d.evolucao };
        showPeriod(period);
        renderStreak(evoData.diario || []);
    }

    /** Dias seguidos com atividade (até hoje ou ontem), a partir da evolução diária. */
    function renderStreak(dias) {
        const set = new Set(dias.filter(d => d.exercicios > 0).map(d => d.chave));
        const iso = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        const day = new Date();
        if (!set.has(iso(day))) day.setDate(day.getDate() - 1); // hoje ainda sem jogar não quebra a sequência
        let n = 0;
        while (set.has(iso(day))) { n++; day.setDate(day.getDate() - 1); }
        $('sd-k-streak').textContent = String(n);
        $('sd-k-streak-s').textContent = n === 1 ? 'dia seguido' : 'dias seguidos';
    }

    /** Volta tudo ao estado "Carregando…" (o professor troca de filtro sem recarregar a página). */
    function resetLoading() {
        ['sd-level', 'sd-mastery', 'sd-k-rate', 'sd-k-dom', 'sd-k-dev', 'sd-rate', 'sd-k-prog', 'sd-k-new', 'sd-k-ex', 'sd-k-streak'].forEach(id => { $(id).textContent = '—'; });
        $('sd-k-weak').textContent = 'taxa de acerto nos exercícios';
        $('sd-k-dev-s').textContent = 'conceitos sendo aprendidos';
        $('sd-k-prog-s').textContent = 'etapas da trilha'; $('sd-k-ex-s').textContent = 'acerto(s)'; $('sd-k-streak-s').textContent = 'dias seguidos';
        $('sd-hero-foot').textContent = 'Carregando…';
        $('sd-ring-fg').setAttribute('stroke-dasharray', '0 314.16');
        ['sd-qsum', 'sd-evo-chart', 'sd-perf', 'sd-next', 'sd-cmp', 'sd-trail', 'sd-dom', 'sd-att'].forEach(id => { if ($(id)) $(id).innerHTML = '<p class="sd-muted">Carregando…</p>'; });
        $('sd-evo-summary').innerHTML = '';
    }

    /**
     * Dashboard do professor: o servidor (api/graph_kt/dashboard) devolve tudo de uma vez para o
     * filtro escolhido — {scope, stats, state, perf} no mesmo formato que o estudante recebe.
     */
    window.SdDashboard = {
        loading: resetLoading,
        apply: function (b) {
            if (b.scope) {
                $('sd-eyebrow').textContent = { aluno: 'Aluno', turma: 'Turma', todas: '' }[b.scope.tipo] || '';
                $('sd-dom-h').textContent = b.scope.tipo === 'aluno' ? 'O que o aluno já domina' : 'O que o grupo já domina';
                $('sd-name').textContent = b.scope.rotulo + (b.scope.tipo !== 'aluno' ? ` · ${b.scope.alunos} aluno(s)` : '');
            }
            applyStats(b.stats);
            renderPerformance(b.perf);
            renderState(b.state);
        },
        error: function (msg) {
            ['sd-qsum', 'sd-evo-chart', 'sd-perf', 'sd-next', 'sd-cmp'].forEach(id => fail(id, msg));
            $('sd-hero-foot').textContent = '';
        },
    };

    /** «Ouvir resumo» (voz do navegador): lê o que o painel mostra agora. Só no dashboard do aluno. */
    function setupListen() {
        const btn = $('sd-listen');
        if (!btn || PRO() || !window.IfrSpeech || !IfrSpeech.supported) return;
        btn.style.display = '';
        const say = id => ($(id) ? $(id).textContent.trim() : '');
        const num = id => String(parseInt(say(id), 10) || 0);
        function summary() {
            const parts = ['Resumo da sua aprendizagem.'];
            if (say('sd-level') && say('sd-level') !== '—') parts.push('Seu nível é ' + say('sd-level') + '.');
            if (say('sd-k-prog') !== '—') parts.push(`Progresso geral: ${say('sd-k-prog').replace('%', '')} por cento. ${num('sd-k-dom')} conceitos dominados, ${num('sd-k-dev')} em desenvolvimento e ${num('sd-k-new')} ainda não iniciados.`);
            if (say('sd-k-ex') !== '—') parts.push(`${num('sd-k-ex')} exercícios realizados, ${say('sd-k-ex-s')}.`);
            if (say('sd-k-rate') !== '—') parts.push(`Taxa de acertos: ${say('sd-k-rate').replace('%', '')} por cento.`);
            if (say('sd-k-streak') !== '—') parts.push(`Sequência de estudo: ${num('sd-k-streak')} ${say('sd-k-streak-s')}.`);
            const next = document.querySelector('#sd-next .sd-next-concept');
            if (next) parts.push('Sua próxima atividade é ' + next.textContent.trim() + '.');
            return parts.join(' ');
        }
        function stop() { IfrSpeech.stop(); btn.setAttribute('aria-pressed', 'false'); btn.querySelector('span').textContent = 'Ouvir resumo'; }
        btn.addEventListener('click', function () {
            if (btn.getAttribute('aria-pressed') === 'true') { stop(); return; }
            btn.setAttribute('aria-pressed', 'true'); btn.querySelector('span').textContent = 'Parar áudio';
            if (!IfrSpeech.say(summary(), { lang: 'pt-BR', onend: stop, onerror: stop })) stop();
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        setupListen();
        if (PRO()) { ['sd-trail-card'].forEach(id => { const tc = $(id); if (tc) tc.style.display = 'none'; }); } // a trilha é do próprio aluno
        document.querySelectorAll('.sd-periods button').forEach(b => b.addEventListener('click', () => showPeriod(b.dataset.period)));
        if (window.IFR_DASH && window.IFR_DASH.auto === false) return; // professor: a página chama SdDashboard.apply

        getJson(API.student + 'stats').then(r => {
            if (!r.success) throw new Error(r.message || 'Erro');
            applyStats(r.data);
        }).catch(e => { fail('sd-evo-chart', 'Não foi possível carregar a evolução: ' + e.message); });

        if (PRO()) { ['sd-trail-card'].forEach(id => { const tc = $(id); if (tc) tc.style.display = 'none'; }); }
        else getJson(API.graphKt + 'trail_overview').then(r => {
            if (!r.success) throw new Error(r.message || 'Erro');
            renderTrail(r.data);
            renderDomAtt(r.data);
        }).catch(e => { fail('sd-trail', 'Não foi possível carregar a trilha: ' + e.message); fail('sd-dom', 'Não foi possível carregar.'); fail('sd-att', 'Não foi possível carregar.'); });

        getJson(API.graphKt + 'error_analysis').then(r => {
            if (!r.success) throw new Error(r.message || 'Erro');
            renderPerformance(r.data);
        }).catch(e => fail('sd-perf', 'Não foi possível carregar o desempenho por conceito: ' + e.message));

        getJson(API.graphKt + 'student').then(r => {
            if (!r.success) throw new Error(r.message || 'Erro');
            renderState(r.data);
        }).catch(e => {
            fail('sd-cmp', 'Não foi possível carregar a comparação.');
            fail('sd-next', 'Não foi possível carregar a recomendação.');
            $('sd-hero-foot').textContent = '';
        });
    });

    window.logout = function () {
        fetch(API.auth + 'logout', { method: 'POST', credentials: 'include' })
            .finally(() => { try { localStorage.removeItem('user_data'); } catch (e) {} window.location.href = API.login; });
    };
})();
