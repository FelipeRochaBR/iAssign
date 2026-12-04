/**
 * Análise de erros — grafo-conhecimento.html#erros
 * LInE - Free Education, Private Data
 *
 * Concentra, para o usuário logado:
 *   1. taxa de erros por conceito      2. taxa de acertos por conceito
 *   3. erros recorrentes               4. tipos de dificuldades
 *   5. relação entre erros e pré-requisitos
 *   6. diagnóstico pedagógico da IA    7. recomendações para superar as dificuldades
 * Clicar na barra de um conceito abre a análise dele (os mesmos 7 itens).
 *
 * Números: api/graph_kt/error_analysis (BKT + Graph KT, calculados no servidor).
 * IA: api/graph_kt/error_ai (Llama só interpreta os números) e o Diagnóstico IA geral.
 */
(function () {
    'use strict';

    // páginas fora da raiz do site (professor/...) definem window.IFR_GRAPH_KT_API com o caminho absoluto
    const API = window.IFR_GRAPH_KT_API || './app/index.php/api/graph_kt/';
    const VERDICT = {
        pre_requisito: ['Raiz num pré-requisito', 'gkt-alta'],
        indicio_pre_requisito: ['Indício num pré-requisito', 'gkt-warn'],
        verificar_pre_requisito: ['Pré-requisito sem dados', 'gkt-warn'],
        proprio_conceito: ['Dificuldade no próprio conceito', 'gkt-st-em_progresso'],
    };
    const TYPE_COLOR = {
        compreensao: '#e5484d', procedimento: '#f2a516', deslize: '#8e7cc3', pressa: '#0277bd',
        tempo: '#78909c', nivel: '#2563eb', pre_requisito: '#F79767',
    };
    const pct = v => (v == null ? '—' : Math.round(v * 100) + '%');
    let data = null;
    let selected = null;
    let forStudent = null; // professor vendo um aluno das suas turmas (api: student_id)

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }
    function lang() { return window.i18n && i18n.getLang ? i18n.getLang() : 'pt'; }
    function api(action, body) {
        const o = { credentials: 'include' };
        let url = API + action;
        if (body) { o.method = 'POST'; o.headers = { 'Content-Type': 'application/json' }; o.body = JSON.stringify(Object.assign({ language: lang() }, forStudent ? { student_id: forStudent } : {}, body)); }
        else if (forStudent) url += '?student_id=' + encodeURIComponent(forStudent);
        return fetch(url, o).then(async r => {
            let d; try { d = await r.json(); } catch (e) { throw new Error('Resposta inválida (HTTP ' + r.status + ')'); }
            if (!d.success) throw new Error(d.message || 'Erro');
            return d.data;
        });
    }

    // ─── Peças ───────────────────────────────────────────────────────────────

    const section = (n, title, body, extra) =>
        `<div class="gkt-card ea-sec"${extra || ''}><h4><span class="ea-num">${n}</span> ${title}</h4>${body}</div>`;

    function typesHtml(tipos, compact) {
        if (!tipos.length) return '<p class="gkt-muted">Nenhuma dificuldade registrada.</p>';
        const maxN = Math.max(...tipos.filter(t => t.escopo !== 'conceito').map(t => t.n), 1);
        return '<ul class="ea-types">' + tipos.map(t => {
            const unit = t.escopo === 'conceito' ? (compact ? 'neste conceito' : t.n + ' conceito(s)') : t.n + ' erro(s)';
            const w = t.escopo === 'conceito' ? 100 : Math.round(t.n / maxN * 100);
            return `<li title="${esc(t.descricao)}">
                <div class="ea-type-top"><b>${esc(t.label)}</b><span>${unit}</span></div>
                <div class="gkt-bar"><div style="width:${w}%;background:${TYPE_COLOR[t.tipo] || '#90a4ae'}"></div></div>
                <div class="gkt-muted ea-type-desc">${esc(t.descricao)}</div></li>`;
        }).join('') + '</ul>';
    }

    function recurrentHtml(list, withConcept) {
        if (!list.length) return '<p class="gkt-muted">Nenhum erro repetido no mesmo exercício (mesmo jogo, operação e nível).</p>';
        return '<ul class="gkt-list">' + list.map(r => `<li>
            <b>${esc(r.jogo)} · ${esc(r.operacao)} · nível ${r.nivel}</b>
            <span class="gkt-badge gkt-alta" style="margin-left:6px">${r.erros} erros</span>
            ${withConcept ? `<div class="gkt-muted">${esc(r.conceito)}</div>` : ''}</li>`).join('') + '</ul>';
    }

    function relationHtml(rel, prereqs) {
        if (!rel) return '<p class="gkt-muted">Sem erros neste conceito.</p>';
        const v = VERDICT[rel.veredito] || [rel.veredito, ''];
        const pre = (prereqs || []).length ? '<div class="ea-prereqs">' + prereqs.map(p => {
            const val = p.dominio != null ? pct(p.dominio) : (p.estimativa != null ? '~' + pct(p.estimativa) + ' indício' : 'sem dados');
            const bad = p.dominio != null && p.dominio < 0.6;
            return `<span class="ea-pre${bad ? ' bad' : ''}">${esc(p.label)} <b>${val}</b></span>`;
        }).join('') + '</div>' : '<p class="gkt-muted">Este conceito não tem pré-requisitos no grafo.</p>';
        return `<p><span class="gkt-badge ${v[1]}">${esc(v[0])}</span></p>
            <p style="font-size:13px">${esc(rel.explicacao)}</p>
            ${rel.caminho && rel.caminho.length > 1 ? `<div class="gkt-path">${rel.caminho.map((c, i) => (i ? '<span class="arr">›</span>' : '') + `<span class="step">${esc(c)}</span>`).join('')}</div>` : ''}
            <div class="gkt-muted" style="margin-top:8px">Pré-requisitos diretos (domínio medido):</div>${pre}`;
    }

    function recsHtml(recs, materiais) {
        return '<ol class="ea-recs">' + recs.map(r => `<li>${esc(r)}</li>`).join('') + '</ol>' +
            ((materiais || []).length ? '<div style="font-size:12px;margin-top:6px">📖 Material de apoio: ' +
                materiais.map(m => `<a href="${esc(m.url)}" target="_blank" rel="noopener noreferrer" style="margin-right:8px">${esc(m.titulo)}</a>`).join('') + '</div>' : '');
    }

    // ─── 1 + 2. Gráfico: taxa de erros e de acertos por conceito ─────────────

    function chartHtml(conceitos) {
        if (!conceitos.length) return '<p class="gkt-muted">Ainda não há respostas. Jogue algumas partidas para ver a análise.</p>';
        return '<div class="ea-chart" role="list">' + conceitos.map(c => {
            const e = Math.round(c.taxa_erro * 100), a = 100 - e;
            return `<button type="button" role="listitem" class="ea-row${selected === c.concept_id ? ' active' : ''}" data-cid="${c.concept_id}"
                    title="Clique para ver a análise de ${esc(c.label)}">
                <span class="ea-label">${esc(c.label)}</span>
                <span class="ea-bar">
                    ${e ? `<span class="ea-err" style="width:${e}%">${e >= 12 ? e + '%' : ''}</span>` : ''}
                    ${a ? `<span class="ea-ok" style="width:${a}%">${a >= 12 ? a + '%' : ''}</span>` : ''}
                </span>
                <span class="ea-count">${c.erros} erro(s) · ${c.acertos} acerto(s)</span>
            </button>`;
        }).join('') + '</div>';
    }

    // ─── Análise de um conceito (ao clicar na barra) ─────────────────────────

    function conceptHtml(c) {
        return `<div class="ea-detail" id="ea-detail">
            <div class="ea-detail-head">
                <h3>${esc(c.label)}</h3>
                <button type="button" class="btn btn-default btn-xs" id="ea-close">✕ fechar</button>
            </div>
            <div class="gkt-kpis">
                <div class="gkt-kpi"><div class="l">1. Taxa de erros</div><div class="v" style="color:#e5484d">${pct(c.taxa_erro)}</div><div class="s">${c.erros} de ${c.respostas} resposta(s)</div></div>
                <div class="gkt-kpi"><div class="l">2. Taxa de acertos</div><div class="v" style="color:#22a565">${pct(c.taxa_acerto)}</div><div class="s">${c.acertos} de ${c.respostas} resposta(s)</div></div>
                <div class="gkt-kpi"><div class="l">Domínio medido</div><div class="v">${pct(c.dominio)}</div><div class="s">maior sequência de erros: ${c.sequencia_max_erros}</div></div>
            </div>
            <div class="gkt-row">
                <div class="gkt-col">
                    ${section(3, 'Erros recorrentes', recurrentHtml(c.recorrentes, false))}
                    ${section(4, 'Tipos de dificuldades', typesHtml(c.tipos, true))}
                </div>
                <div class="gkt-col">
                    ${section(5, 'Relação entre erros e pré-requisitos', relationHtml(c.relacao_pre_requisitos, c.pre_requisitos))}
                    ${section(6, 'Diagnóstico pedagógico da IA', c.erros
                        ? `<div id="ea-ai"><button type="button" class="btn btn-primary btn-sm" id="ea-ai-btn">Gerar diagnóstico com IA</button>
                           <span class="gkt-muted" style="margin-left:6px">o Llama interpreta os números acima (pode levar 1–2 min)</span></div>`
                        : '<p class="gkt-muted">Sem erros neste conceito.</p>')}
                    ${section(7, 'Recomendações para superar as dificuldades', recsHtml(c.recomendacoes, c.materiais))}
                </div>
            </div>
        </div>`;
    }

    function runAi(c, force) {
        const box = document.getElementById('ea-ai');
        if (!box) return;
        box.innerHTML = '<p class="gkt-muted"><span class="glyphicon glyphicon-refresh gkt-spin"></span> O Llama está analisando os erros de ' + esc(c.label) + '…</p>';
        api('error_ai', { concept_id: c.concept_id, force: !!force }).then(r => {
            if (selected !== c.concept_id) return;
            box.innerHTML = `<div class="ea-ai-text">${esc(r.texto).replace(/\*\*/g, '')}</div>
                <div class="gkt-muted" style="margin-top:6px">${r.cached ? 'em cache, ' + esc(r.generated_at) : 'gerado agora'} · ${esc(r.model || '')}
                · <a href="#" id="ea-ai-again">gerar de novo</a></div>`;
            document.getElementById('ea-ai-again').onclick = ev => { ev.preventDefault(); runAi(c, true); };
        }).catch(e => {
            if (selected !== c.concept_id) return;
            box.innerHTML = `<div class="alert alert-warning" style="margin:0">${esc(e.message)}</div>`;
        });
    }

    // ─── Página ──────────────────────────────────────────────────────────────

    function render() {
        const root = document.getElementById('ea-root');
        const r = data.resumo;
        const top = data.conceitos.filter(c => c.erros > 0).slice(0, 3);
        const recs = [...new Set(top.flatMap(c => c.recomendacoes.slice(0, 2)))].slice(0, 6);
        const cur = data.conceitos.find(c => c.concept_id === selected);

        root.innerHTML = `
            <div class="gkt-kpis">
                <div class="gkt-kpi"><div class="l">Respostas analisadas</div><div class="v">${r.respostas}</div><div class="s">${r.conceitos_com_erro} conceito(s) com erro</div></div>
                <div class="gkt-kpi"><div class="l">Taxa de erros</div><div class="v" style="color:#e5484d">${pct(r.taxa_erro)}</div><div class="s">${r.erros} erro(s)</div></div>
                <div class="gkt-kpi"><div class="l">Taxa de acertos</div><div class="v" style="color:#22a565">${pct(r.taxa_acerto)}</div><div class="s">${r.acertos} acerto(s)</div></div>
                <div class="gkt-kpi"><div class="l">Erros recorrentes</div><div class="v">${data.recorrentes.length}</div><div class="s">exercício(s) errado(s) 2+ vezes</div></div>
            </div>
            <div class="ifc-grid4">
                <div class="ifc-card"><h5>Taxa de erros por conceito <span class="ifc-sub">clique numa coluna</span></h5><div id="ea-c1"></div></div>
                <div class="ifc-card"><h5>Conceitos mais desafiadores <span class="ifc-sub">erros × acertos</span></h5><div id="ea-c2"></div></div>
                <div class="ifc-card"><h5>Tipos de dificuldades <span class="ifc-sub">nº de erros</span></h5><div id="ea-c3"></div></div>
                <div class="ifc-card"><h5>Tempo médio por resposta <span class="ifc-sub">segundos</span></h5><div id="ea-c4"></div></div>
            </div>
            ${section('1–2', 'Taxa de erros e de acertos por conceito',
                `<div class="ea-legend"><span><i style="background:#e5484d"></i>Erros</span><span><i style="background:#22a565"></i>Acertos</span>
                 <span class="gkt-muted">clique na barra de um conceito para ver a análise dele</span></div>` + chartHtml(data.conceitos))}
            ${cur ? conceptHtml(cur) : ''}
            <div class="gkt-row">
                <div class="gkt-col">
                    ${section(3, 'Erros recorrentes', recurrentHtml(data.recorrentes, true))}
                    ${section(4, 'Tipos de dificuldades', typesHtml(data.tipos, false))}
                </div>
                <div class="gkt-col">
                    ${section(5, 'Relação entre erros e pré-requisitos', data.relacoes.length
                        ? '<ul class="gkt-list">' + data.relacoes.map(x => {
                            const v = VERDICT[x.veredito] || [x.veredito, ''];
                            return `<li><b>${esc(x.label)}</b> <span class="gkt-muted">· ${x.erros} erro(s)</span>
                                <span class="gkt-badge ${v[1]}" style="margin-left:6px">${esc(v[0])}</span>
                                ${x.raiz ? `<div style="font-size:12px;margin-top:3px">raiz provável: <b>${esc(x.raiz)}</b></div>` : ''}</li>`;
                          }).join('') + '</ul>'
                        : '<p class="gkt-muted">Sem erros para relacionar.</p>')}
                    ${section(7, 'Recomendações para superar as dificuldades', recs.length ? recsHtml(recs, []) : '<p class="gkt-muted">Nenhuma dificuldade registrada — continue praticando!</p>')}
                </div>
            </div>`;

        drawCharts();
        root.querySelectorAll('.ea-row').forEach(b => b.addEventListener('click', () => select(+b.dataset.cid)));
        const close = document.getElementById('ea-close');
        if (close) close.onclick = () => select(null);
        const btn = document.getElementById('ea-ai-btn');
        if (btn && cur) btn.onclick = () => runAi(cur, false);
    }

    /** Grade de gráficos (estilo "Analytics Dashboard"): colunas, colunas agrupadas, rosca e tempo. */
    function drawCharts() {
        if (!window.IfrCharts) return;
        const cs = data.conceitos;
        const labels = cs.map(c => c.label);
        const sel = cs.findIndex(c => c.concept_id === selected);
        const onClick = i => select(cs[i].concept_id);
        const pctFmt = v => Math.round(v) + '%';

        IfrCharts.columns(document.getElementById('ea-c1'), {
            labels, selected: sel, onClick, max: 100, format: pctFmt, ariaLabel: 'Taxa de erros por conceito',
            series: [{ name: 'Taxa de erros (%)', color: '#8b80e0', values: cs.map(c => c.taxa_erro * 100) }],
        });
        IfrCharts.columns(document.getElementById('ea-c2'), {
            labels, selected: sel, onClick, max: 100, format: pctFmt, ariaLabel: 'Erros e acertos por conceito',
            series: [
                { name: 'Taxa de erros (%)', color: '#f97b4f', values: cs.map(c => c.taxa_erro * 100) },
                { name: 'Taxa de acertos (%)', color: '#1f8ef1', values: cs.map(c => c.taxa_acerto * 100) },
            ],
        });
        const perError = data.tipos.filter(t => t.escopo !== 'conceito');
        IfrCharts.donut(document.getElementById('ea-c3'), {
            items: perError.map(t => ({ label: t.label, value: t.n, color: TYPE_COLOR[t.tipo] || '#90a4ae' })),
            centerValue: perError.reduce((s, t) => s + t.n, 0), centerLabel: 'erros', callouts: true, legend: 'right',
            ariaLabel: 'Tipos de dificuldades',
        });
        const withTime = cs.filter(c => c.tempo_medio_acerto_s != null || c.tempo_medio_erro_s != null);
        IfrCharts.columns(document.getElementById('ea-c4'), {
            labels: withTime.map(c => c.label), selected: withTime.findIndex(c => c.concept_id === selected),
            onClick: i => select(withTime[i].concept_id), format: v => Math.round(v) + ' s', yTitle: 'segundos',
            ariaLabel: 'Tempo médio por resposta',
            series: [
                { name: 'Acertos', color: '#12c28f', values: withTime.map(c => c.tempo_medio_acerto_s || 0) },
                { name: 'Erros', color: '#e5484d', values: withTime.map(c => c.tempo_medio_erro_s || 0) },
            ],
        });
    }

    function select(cid) {
        selected = selected === cid ? null : cid;
        render();
        const d = document.getElementById('ea-detail');
        if (d) d.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    /** initErrorAnalysis()                  o próprio usuário (estudante)
     *  initErrorAnalysis({ studentId })     professor: um aluno das suas turmas */
    window.initErrorAnalysis = function (opts) {
        forStudent = opts && opts.studentId ? parseInt(opts.studentId, 10) : null;
        selected = null;
        data = null;
        const root = document.getElementById('ea-root');
        root.innerHTML = '<p class="gkt-muted"><span class="glyphicon glyphicon-refresh gkt-spin"></span> Carregando a análise de erros…</p>';
        api('error_analysis').then(d => { data = d; render(); })
            .catch(e => { root.innerHTML = `<div class="alert alert-danger">Não foi possível carregar a análise de erros: ${esc(e.message)}</div>`; });
    };
})();
