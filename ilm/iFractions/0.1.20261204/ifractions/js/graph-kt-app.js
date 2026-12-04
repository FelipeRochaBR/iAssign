/**
 * Graph KT — painéis React do Sistema Tutor Inteligente Adaptativo
 * LInE - Free Education, Private Data
 *
 * React 18 (UMD) + htm: sem etapa de build, funciona direto no XAMPP.
 * Dados: app/index.php/api/graph_kt/* (BKT + Graph KT + Llama).
 *
 *   GraphKT.mountStudent(el, { apiBase, gameUrl, studentId?, audience: 'student'|'professor' })
 *   GraphKT.mountClass(el,   { apiBase, gameUrl })
 *   GraphKT.mountStudentMap(el, { apiBase, studentId?, audience })  — mapa do percurso (Histórico)
 *
 * Regra visual central: "domínio medido" (BKT, respostas do aluno) e "indício
 * do grafo" (inferência, nunca é domínio) aparecem sempre distintos.
 */
(function () {
    'use strict';
    if (!window.React || !window.ReactDOM || !window.htm) {
        console.error('Graph KT: React, ReactDOM e htm são necessários.');
        return;
    }
    const { useState, useEffect, useMemo, useCallback, useRef } = React;
    const html = htm.bind(React.createElement);

    const STATUS = {
        dominado:     { label: 'Dominado',      color: '#2e7d32', fill: '#e8f5e9' },
        em_progresso: { label: 'Em progresso',  color: '#1565c0', fill: '#e3f2fd' },
        a_verificar:  { label: 'Provável — confirmar', color: '#00897b', fill: '#ffffff' },
        pronto:       { label: 'Pronto para aprender', color: '#90a4ae', fill: '#ffffff' },
        bloqueado:    { label: 'Bloqueado',     color: '#c62828', fill: '#ffebee' },
    };
    const VERDICT = {
        pre_requisito: 'Raiz num pré-requisito (domínio medido)',
        indicio_pre_requisito: 'Indício num pré-requisito (confirmar)',
        verificar_pre_requisito: 'Pré-requisito sem dados (verificar)',
        proprio_conceito: 'Dificuldade no próprio conceito',
    };
    const ALERT = { queda_continua: 'Queda contínua', erros_repetidos: 'Erros repetidos', lacuna_estrutural: 'Lacuna estrutural', indicio_lacuna: 'Indício de lacuna' };

    const pct = v => (v == null ? '—' : Math.round(v * 100) + '%');
    const lang = () => (window.i18n && typeof i18n.getLang === 'function' ? i18n.getLang() : 'pt');

    function useApi(apiBase) {
        return useCallback((action, opts) => {
            const o = Object.assign({ credentials: 'include' }, opts || {});
            if (o.json) { o.method = 'POST'; o.headers = { 'Content-Type': 'application/json' }; o.body = JSON.stringify(Object.assign({ language: lang() }, o.json)); delete o.json; }
            return fetch(apiBase.replace(/\/$/, '') + '/' + action, o).then(async r => {
                let d; try { d = await r.json(); } catch (e) { throw new Error('Resposta inválida (HTTP ' + r.status + ')'); }
                if (!d.success) throw new Error(d.message || 'Erro');
                return d.data;
            });
        }, [apiBase]);
    }

    // ─── Peças pequenas ─────────────────────────────────────────────────────

    const Badge = ({ status }) => html`<span className=${'gkt-badge gkt-st-' + status}>${(STATUS[status] || {}).label || status}</span>`;

    function Bar({ value, color }) {
        if (value == null) return html`<span className="gkt-muted">—</span>`;
        const c = color || (value >= 0.95 ? '#2e7d32' : value >= 0.6 ? '#1565c0' : value >= 0.4 ? '#ef6c00' : '#c62828');
        return html`<div style=${{ display: 'flex', alignItems: 'center', gap: 6 }}>
            <div className="gkt-bar" style=${{ flex: 1 }}><div style=${{ width: Math.min(100, value * 100) + '%', background: c }}></div></div>
            <span style=${{ width: 38, textAlign: 'right', fontWeight: 600, fontSize: 12 }}>${pct(value)}</span></div>`;
    }

    function Spark({ serie }) {
        if (!serie || serie.length < 2) return null;
        const W = 90, H = 24;
        const pts = serie.map((s, i) => [i * W / (serie.length - 1), H - s.p * H]);
        return html`<svg className="gkt-spark" width=${W} height=${H} viewBox=${`0 0 ${W} ${H}`} aria-label="Evolução do domínio">
            <line x1="0" x2=${W} y1=${H - 0.95 * H} y2=${H - 0.95 * H} stroke="#c8e6c9" strokeDasharray="2 2" />
            <polyline points=${pts.map(p => p.join(',')).join(' ')} fill="none" stroke="#1565c0" strokeWidth="1.8" />
            ${pts.map((p, i) => html`<circle key=${i} cx=${p[0]} cy=${p[1]} r="2" fill=${serie[i].result === 'hit' ? '#2e7d32' : '#c62828'} />`)}
        </svg>`;
    }

    function Loading({ text }) {
        return html`<p className="gkt-muted"><span className="glyphicon glyphicon-refresh gkt-spin"></span> ${text || 'Carregando…'}</p>`;
    }

    // ─── Grafo de conhecimento no estilo Neo4j (D3 force) ───────────────────

    // Paleta do Neo4j Browser: [preenchimento, borda]
    const NEO_COLORS = {
        dominado: ['#8DCC93', '#5DB665'], em_progresso: ['#4C8EDA', '#2870C2'], a_verificar: ['#57C7E3', '#23B3D7'],
        pronto: ['#D9C8AE', '#C0A378'], bloqueado: ['#F16667', '#EB2728'], atencao: ['#FFC454', '#D7A013'],
        aluno: ['#C990C0', '#B261A5'], sem: ['#ECEFF1', '#B0BEC5'],
    };
    // Rastreamento individual (Trilha): categorias calculadas no servidor (GraphKt_service::_categorize)
    Object.assign(NEO_COLORS, {
        cat_dominado: ['#8DCC93', '#5DB665'], cat_desenvolvimento: ['#4C8EDA', '#2870C2'],
        cat_dificuldade: ['#F16667', '#EB2728'], cat_nao_praticado: ['#ECEFF1', '#B0BEC5'],
    });
    const PREREQ_RING = '#F79767';
    const CATEGORIAS = {
        todos:               { label: 'Todos os conceitos', icon: 'th' },
        dominado:            { label: 'Dominados', icon: 'ok-circle', desc: 'domínio medido ≥ 95%' },
        desenvolvimento:     { label: 'Em desenvolvimento', icon: 'signal', desc: 'domínio medido entre 60% e 95%' },
        dificuldade:         { label: 'Com dificuldades', icon: 'warning-sign', desc: 'domínio medido < 60%, ou erros repetidos com o domínio caindo' },
        prereq_nao_dominado: { label: 'Pré-requisitos para revisar', icon: 'link', desc: 'base de um conceito que você já pratica e que ainda não está dominada' },
    };
    const inCategory = (n, cat) => !cat || cat === 'todos' || (cat === 'prereq_nao_dominado' ? !!n.prereq_nao_dominado : n.categoria === cat);
    const ERRO_CAT = { conceptual: 'Erro conceitual', procedural: 'Erro de procedimento', careless: 'Descuido' };
    const CAT_LABEL = { dominado: 'Dominado', desenvolvimento: 'Em desenvolvimento', dificuldade: 'Com dificuldade', nao_praticado: 'Ainda não praticado' };
    const neoStatusFromMedia = v => v == null ? 'sem' : v >= 0.95 ? 'dominado' : v >= 0.6 ? 'em_progresso' : v >= 0.4 ? 'atencao' : 'bloqueado';

    /** Quebra o rótulo em até 2 linhas curtas para caber no círculo. */
    function wrapLabel(text, max) {
        const words = String(text).split(/\s+/); const lines = [''];
        words.forEach(w => {
            const cur = lines[lines.length - 1];
            if ((cur + ' ' + w).trim().length <= max) lines[lines.length - 1] = (cur + ' ' + w).trim();
            else if (lines.length < 2) lines.push(w);
            else lines[1] = (lines[1] + ' ' + w).slice(0, max - 1) + '…';
        });
        return lines.map(l => l.length > max ? l.slice(0, max - 1) + '…' : l);
    }

    /**
     * Mesmo modelo gravado no Neo4j:
     *   (:Aluno)-[:DOMINA {p_know}]->(:Conceito)   só domínio MEDIDO (BKT)
     *   (:Conceito)-[:DEPENDE_DE]->(:Conceito)     dependente → pré-requisito
     * Indício do grafo = círculo com borda tracejada (nunca vira DOMINA).
     */
    function Neo4jGraph({ nodes, edges, selected, onSelect, highlight, collective, studentLabel, category, errors }) {
        const ref = useRef(null);
        const selectRef = useRef(onSelect);
        selectRef.current = onSelect;
        const api = useRef({});
        const categoryRef = useRef(category);
        categoryRef.current = category;
        const byCategory = !collective && nodes.some(n => n.categoria);

        useEffect(() => {
            const d3 = window.d3, el = ref.current;
            if (!d3 || !el) return;
            el.innerHTML = '';
            const W = Math.max(320, el.clientWidth || 860), H = 540, R = 31;

            const ns = nodes.map(n => Object.assign({}, n, { id: n.concept_id, kind: 'conceito',
                neo: collective ? neoStatusFromMedia(n.media) : (byCategory ? 'cat_' + n.categoria : (n.status || 'pronto')) }));
            const ids = new Set(ns.map(n => n.id));
            const ls = edges.filter(e => ids.has(e.source) && ids.has(e.target))
                .map(e => ({ source: e.target, target: e.source, type: 'DEPENDE_DE', key: e.source + '>' + e.target }));
            if (!collective && studentLabel) {
                ns.push({ id: 'aluno', kind: 'aluno', label: studentLabel, neo: 'aluno' });
                nodes.filter(n => n.dominio != null).forEach(n =>
                    ls.push({ source: 'aluno', target: n.concept_id, type: 'DOMINA', caption: 'DOMINA ' + pct(n.dominio), key: 'aluno>' + n.concept_id }));
            }
            // Erros cometidos: losango vermelho ligado ao conceito de origem (como no mapa de conceitos)
            if (!collective && byCategory) (errors || []).filter(e => ids.has(e.concept_id)).forEach(e => {
                const id = 'erro:' + e.concept_id + ':' + e.categoria;
                ns.push({ id, kind: 'erro', concept_id: e.concept_id, ocorrencias: e.ocorrencias, pendentes: e.pendentes, label: (ERRO_CAT[e.categoria] || 'Erro') + ' ×' + e.ocorrencias, neo: 'erro' });
                ls.push({ source: id, target: e.concept_id, type: 'ORIGEM_EM', key: id + '>' + e.concept_id });
            });

            const svg = d3.select(el).append('svg').attr('viewBox', [0, 0, W, H]).attr('class', 'gkt-neo-svg')
                .attr('role', 'img').attr('aria-label', 'Grafo de conhecimento: conceitos, pré-requisitos e domínio');
            const defs = svg.append('defs');
            [['gkt-neo-arr', '#A5ABB6'], ['gkt-neo-arr-hl', '#F79767'], ['gkt-neo-arr-dom', '#B261A5'], ['gkt-neo-arr-err', '#e53935']].forEach(([id, c]) =>
                defs.append('marker').attr('id', id).attr('viewBox', '0 -5 10 10').attr('refX', 10).attr('refY', 0)
                    .attr('markerWidth', 7).attr('markerHeight', 7).attr('orient', 'auto')
                    .append('path').attr('d', 'M0,-5L10,0L0,5').attr('fill', c));
            const g = svg.append('g');
            svg.call(d3.zoom().scaleExtent([0.3, 3]).on('zoom', ev => g.attr('transform', ev.transform)));

            const link = g.append('g').selectAll('g').data(ls).join('g').attr('class', d => 'rel rel-' + d.type);
            link.append('line').attr('marker-end', d => d.type === 'DOMINA' ? 'url(#gkt-neo-arr-dom)' : d.type === 'ORIGEM_EM' ? 'url(#gkt-neo-arr-err)' : 'url(#gkt-neo-arr)');
            link.append('text').attr('class', 'cap').attr('text-anchor', 'middle').attr('dy', -4).text(d => d.caption || d.type);

            const node = g.append('g').selectAll('g').data(ns).join('g')
                .attr('class', d => 'node node-' + d.kind).attr('tabindex', 0)
                .on('click', (ev, d) => { if (d.kind === 'conceito' && selectRef.current) selectRef.current(d.id); })
                .on('keydown', (ev, d) => { if (ev.key === 'Enter' && d.kind === 'conceito' && selectRef.current) selectRef.current(d.id); })
                .on('mouseenter', (ev, d) => {
                    const near = new Set([d.id]);
                    ls.forEach(l => { if (l.source.id === d.id) near.add(l.target.id); if (l.target.id === d.id) near.add(l.source.id); });
                    node.classed('dim', n => !near.has(n.id));
                    link.classed('dim', l => l.source.id !== d.id && l.target.id !== d.id);
                })
                .on('mouseleave', () => { node.classed('dim', false); link.classed('dim', false); })
                .call(d3.drag()
                    .on('start', (ev, d) => { if (!ev.active) sim.alphaTarget(0.3).restart(); d.fx = d.x; d.fy = d.y; })
                    .on('drag', (ev, d) => { d.fx = ev.x; d.fy = ev.y; })
                    .on('end', (ev, d) => { if (!ev.active) sim.alphaTarget(0); d.fx = null; d.fy = null; }));

            // Anel laranja tracejado: pré-requisito não dominado de um conceito já praticado
            node.filter(d => byCategory && d.prereq_nao_dominado).append('circle').attr('class', 'prereq-ring')
                .attr('r', R + 6).attr('fill', 'none').attr('stroke', PREREQ_RING).attr('stroke-width', 3).attr('stroke-dasharray', '6 4');
            const ES = d => 18 + Math.min(10, d.ocorrencias * 2);
            node.filter(d => d.kind === 'erro').append('rect').attr('class', 'err-diamond').attr('transform', 'rotate(45)')
                .attr('width', ES).attr('height', ES).attr('x', d => -ES(d) / 2).attr('y', d => -ES(d) / 2)
                .attr('fill', '#e53935').attr('stroke', '#fff').attr('stroke-width', 1.5);
            node.filter(d => d.kind !== 'erro').append('circle')
                .attr('r', d => d.kind === 'aluno' ? R + 6 : R)
                .attr('fill', d => NEO_COLORS[d.neo][0]).attr('stroke', d => NEO_COLORS[d.neo][1])
                .attr('stroke-dasharray', d => (!collective && d.kind === 'conceito' && d.dominio == null) ? (d.estimativa != null ? '5 3' : '2 3') : null);
            const DARK_FILL = { em_progresso: 1, bloqueado: 1, aluno: 1, cat_desenvolvimento: 1, cat_dificuldade: 1 }; // texto branco, como no Neo4j Browser
            node.filter(d => d.kind === 'erro').each(function (d) {
                d3.select(this).append('text').attr('class', 'lbl').attr('text-anchor', 'middle').attr('y', -ES(d) / 2 - 12).style('fill', '#c62828').style('font-weight', 700).text('ERRO');
                d3.select(this).append('text').attr('class', 'lbl').attr('text-anchor', 'middle').attr('y', ES(d) / 2 + 14).style('fill', '#7f1d1d').text(d.label);
                d3.select(this).append('title').text('Erro cometido: ' + d.label + (d.pendentes ? ' — ' + d.pendentes + ' ainda a entender no Tutor IA' : ' — já superado'));
            });
            node.filter(d => d.kind !== 'erro').each(function (d) {
                const ink = DARK_FILL[d.neo] ? '#ffffff' : '#1f2328';
                const t = d3.select(this).append('text').attr('class', 'lbl').attr('text-anchor', 'middle').style('fill', ink);
                const lines = wrapLabel(d.label, 12);
                const val = d.kind === 'aluno' ? null : (collective ? d.media : (d.dominio != null ? d.dominio : d.estimativa));
                const y0 = (val == null ? 0 : -6) - (lines.length - 1) * 5.5;
                lines.forEach((l, i) => t.append('tspan').attr('x', 0).attr('y', y0 + i * 11 + 3.5).text(l));
                if (val != null) {
                    d3.select(this).append('text').attr('class', 'val').attr('text-anchor', 'middle').attr('y', y0 + lines.length * 11 + 4).style('fill', ink)
                        .text(pct(val) + (!collective && d.dominio == null ? '?' : ''));
                }
                d3.select(this).append('title').text(d.kind === 'aluno' ? `(:Aluno) ${d.label}` :
                    `(:Conceito) ${d.label}\n` + (collective ? `Média da turma: ${pct(d.media)} (${d.alunos} aluno(s) com dados)` :
                    (byCategory ? `${CAT_LABEL[d.categoria] || ''}${d.prereq_nao_dominado ? '\nPré-requisito para revisar, base de: ' + d.pre_requisito_de.join(', ') : ''}\n`
                                : `${(STATUS[d.status] || {}).label || ''}\n`) + (d.dominio != null ? `Domínio medido: ${pct(d.dominio)}` :
                    d.estimativa != null ? `Indício do grafo: ${pct(d.estimativa)} — não é domínio` : 'Sem evidências')));
            });

            const sim = d3.forceSimulation(ns)
                .force('link', d3.forceLink(ls).id(d => d.id).distance(l => l.type === 'DOMINA' ? 175 : 115).strength(l => l.type === 'DOMINA' ? 0.15 : 0.6))
                .force('charge', d3.forceManyBody().strength(-650))
                .force('collide', d3.forceCollide(R + 14))
                .force('x', d3.forceX(W / 2).strength(0.05)).force('y', d3.forceY(H / 2).strength(0.07))
                .on('tick', () => {
                    ns.forEach(d => { d.x = Math.max(R, Math.min(W - R, d.x)); d.y = Math.max(R, Math.min(H - R, d.y)); });
                    link.each(function (l) {
                        const s = l.source, t = l.target, dx = t.x - s.x, dy = t.y - s.y, dist = Math.hypot(dx, dy) || 1;
                        const rad = x => x.kind === 'aluno' ? R + 6 : x.kind === 'erro' ? 16 : R, rs = rad(s), rt = rad(t);
                        const x1 = s.x + dx / dist * rs, y1 = s.y + dy / dist * rs, x2 = t.x - dx / dist * (rt + 2), y2 = t.y - dy / dist * (rt + 2);
                        const sel = d3.select(this);
                        sel.select('line').attr('x1', x1).attr('y1', y1).attr('x2', x2).attr('y2', y2);
                        let ang = Math.atan2(dy, dx) * 180 / Math.PI;
                        if (ang > 90 || ang < -90) ang += 180; // texto sempre legível
                        sel.select('text').attr('transform', `translate(${(x1 + x2) / 2},${(y1 + y2) / 2}) rotate(${ang})`);
                    });
                    node.attr('transform', d => `translate(${d.x},${d.y})`);
                });

            api.current = {
                // Filtro de categoria: os conceitos fora dela ficam apagados (o aluno continua visível)
                setCategory: cat => {
                    const cById = {}; ns.forEach(n => { if (n.kind === 'conceito') cById[n.id] = n; });
                    node.style('opacity', d => d.kind === 'aluno' ? 1 : d.kind === 'erro' ? (inCategory(cById[d.concept_id], cat) ? 1 : 0.15) : inCategory(d, cat) ? 1 : 0.15);
                    link.style('opacity', l => !cat || cat === 'todos' ? 1
                        : ((l.source.kind === 'aluno' || l.source.kind === 'erro' || inCategory(l.source, cat)) && inCategory(l.target, cat) ? 1 : 0.1));
                },
                setSelected: id => {
                    node.classed('sel', d => d.id === id);
                    // Foco: o conceito escolhido + todos os pré-requisitos que vêm antes dele
                    if (id == null) { node.style('opacity', null); link.style('opacity', null); api.current.setCategory(categoryRef.current); return; }
                    const keep = new Set([id]), stack = [id];
                    while (stack.length) { const c = stack.pop(); ls.forEach(l => { if (l.type === 'DEPENDE_DE' && l.source.id === c && !keep.has(l.target.id)) { keep.add(l.target.id); stack.push(l.target.id); } }); }
                    node.style('opacity', d => d.kind === 'aluno' || keep.has(d.id) || (d.kind === 'erro' && keep.has(d.concept_id)) ? 1 : 0.07);
                    link.style('opacity', l => l.type === 'DOMINA' || l.type === 'ORIGEM_EM' ? (keep.has(l.target.id) ? 0.9 : 0.04) : (keep.has(l.source.id) && keep.has(l.target.id) ? 1 : 0.04));
                },
                setHighlight: path => {
                    const keys = new Set();
                    (path || []).forEach((id, i, arr) => { if (i < arr.length - 1) keys.add(arr[i] + '>' + arr[i + 1]); });
                    link.classed('hl', l => keys.has(l.key));
                    link.select('line').attr('marker-end', l => keys.has(l.key) ? 'url(#gkt-neo-arr-hl)' : (l.type === 'DOMINA' ? 'url(#gkt-neo-arr-dom)' : 'url(#gkt-neo-arr)'));
                },
            };
            api.current.setHighlight(highlight);
            api.current.setCategory(category);
            api.current.setSelected(selected);
            return () => sim.stop();
        }, [nodes, edges, collective, studentLabel, errors]);

        useEffect(() => { if (api.current.setCategory) { api.current.setCategory(category); if (selected != null) api.current.setSelected(selected); } }, [category]);
        useEffect(() => { api.current.setSelected && api.current.setSelected(selected); }, [selected]);
        useEffect(() => { api.current.setHighlight && api.current.setHighlight(highlight); }, [highlight]);

        const counts = {};
        nodes.forEach(n => { const k = collective ? neoStatusFromMedia(n.media) : (byCategory ? 'cat_' + n.categoria : (n.status || 'pronto')); counts[k] = (counts[k] || 0) + 1; });
        const LEG = collective
            ? { dominado: '≥ 95%', em_progresso: '60–95%', atencao: '40–60%', bloqueado: '< 40%', sem: 'sem dados' }
            : byCategory
                ? { cat_dominado: 'Dominado', cat_desenvolvimento: 'Em desenvolvimento', cat_dificuldade: 'Com dificuldade', cat_nao_praticado: 'Ainda não praticado' }
                : Object.fromEntries(Object.keys(STATUS).map(k => [k, STATUS[k].label]));
        return html`<div className="gkt-neo">
            <div className="gkt-neo-bar">
                <span className="gkt-neo-pill" style=${{ background: '#C990C0' }}>${collective ? 'Turma' : 'Aluno'}</span>
                <span className="gkt-neo-pill" style=${{ background: '#A5ABB6' }}>Conceito (${nodes.length})</span>
                ${!collective ? html`<span className="gkt-neo-rel">DOMINA</span>` : null}
                <span className="gkt-neo-rel">DEPENDE_DE</span>
                ${errors && errors.length ? html`<span className="gkt-neo-rel" style=${{ color: '#c62828' }}>ORIGEM_EM</span>` : null}
                <span className="gkt-muted">arraste os nós · role para zoom · clique num conceito</span>
            </div>
            <div ref=${ref} className="gkt-neo-canvas"></div>
            <div className="gkt-legend">
                ${Object.keys(LEG).map(k => html`<span key=${k}><i style=${{ background: NEO_COLORS[k][0], borderColor: NEO_COLORS[k][1] }}></i>${LEG[k]}${counts[k] ? ' (' + counts[k] + ')' : ''}</span>`)}
                ${byCategory && errors && errors.length ? html`<span><i style=${{ background: '#e53935', borderColor: '#fff', transform: 'rotate(45deg)', borderRadius: 2 }}></i>Erro cometido (${errors.reduce((s, e) => s + e.ocorrencias, 0)})</span>` : null}
                ${byCategory ? html`<span><i style=${{ background: '#fff', borderColor: PREREQ_RING, borderStyle: 'dashed', borderWidth: 2 }}></i>Pré-requisito para revisar (${nodes.filter(n => n.prereq_nao_dominado).length})</span>` : null}
                ${!collective ? html`<span>Borda tracejada fina = indício do grafo (não é domínio)</span>` : null}
                ${highlight && highlight.length ? html`<span style=${{ color: '#F79767' }}>━ caminho da raiz do erro</span>` : null}
            </div>
        </div>`;
    }

    /** Usa o grafo estilo Neo4j quando o D3 está disponível; senão o mapa em camadas. */
    function KnowledgeMap(props) {
        return window.d3 ? html`<${Neo4jGraph} ...${props} />` : html`<${LayeredMap} ...${props} />`;
    }

    // ─── Mapa em camadas (reserva, sem D3) ──────────────────────────────────

    /**
     * nodes: [{concept_id, label, level, status?, dominio?, estimativa?, media?}]
     * Medido = preenchido e borda sólida; indício = borda tracejada; sem dados = cinza.
     */
    function LayeredMap({ nodes, edges, selected, onSelect, highlight, collective }) {
        const layout = useMemo(() => {
            const levels = [...new Set(nodes.map(n => n.level))].sort((a, b) => a - b);
            const colW = 170, nodeW = 148, nodeH = 40, gapY = 14, top = 26;
            const byLevel = {};
            nodes.forEach(n => { (byLevel[n.level] = byLevel[n.level] || []).push(n); });
            const pos = {};
            let maxRows = 1;
            levels.forEach((lv, i) => {
                const list = byLevel[lv].slice().sort((a, b) => a.concept_id - b.concept_id);
                maxRows = Math.max(maxRows, list.length);
                list.forEach((n, j) => { pos[n.concept_id] = { x: 12 + i * colW, y: top + j * (nodeH + gapY) }; });
            });
            return { levels, pos, colW, nodeW, nodeH, W: 24 + levels.length * colW, H: top + maxRows * (nodeH + gapY) + 6 };
        }, [nodes]);

        const hl = new Set();
        (highlight || []).forEach((id, i, arr) => { if (i < arr.length - 1) hl.add(arr[i] + '>' + arr[i + 1]); });

        const style = n => {
            if (collective) {
                const v = n.media;
                const c = v == null ? '#cfd8dc' : v >= 0.95 ? '#2e7d32' : v >= 0.6 ? '#1565c0' : v >= 0.4 ? '#ef6c00' : '#c62828';
                return { stroke: c, fill: v == null ? '#fafafa' : '#fff', dash: v == null ? '4 3' : null };
            }
            const st = STATUS[n.status] || STATUS.pronto;
            const measured = n.dominio != null;
            return { stroke: st.color, fill: measured ? st.fill : '#fff', dash: measured ? null : (n.estimativa != null ? '5 3' : '2 3') };
        };

        const { pos, nodeW, nodeH } = layout;
        return html`<div className="gkt-map">
            <svg viewBox=${`0 0 ${layout.W} ${layout.H}`} role="img" aria-label="Mapa de conceitos e pré-requisitos">
                <defs><marker id="gkt-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                    <path d="M0,0 L10,5 L0,10 z" fill="#b0bec5" /></marker></defs>
                ${layout.levels.map((lv, i) => html`<text key=${'l' + lv} className="lvl" x=${12 + i * layout.colW + nodeW / 2} y="14">Nível ${lv}</text>`)}
                ${edges.map((e, i) => {
                    const a = pos[e.source], b = pos[e.target];
                    if (!a || !b) return null;
                    const x1 = a.x + nodeW, y1 = a.y + nodeH / 2, x2 = b.x, y2 = b.y + nodeH / 2;
                    const same = a.x === b.x;
                    const d = same ? `M${a.x + nodeW},${y1} C${a.x + nodeW + 26},${y1} ${b.x + nodeW + 26},${y2} ${b.x + nodeW},${y2}`
                                   : `M${x1},${y1} C${(x1 + x2) / 2},${y1} ${(x1 + x2) / 2},${y2} ${x2},${y2}`;
                    return html`<path key=${'e' + i} d=${d} className=${'edge' + (hl.has(e.source + '>' + e.target) ? ' hl' : '')} markerEnd="url(#gkt-arrow)" />`;
                })}
                ${nodes.map(n => {
                    const p = pos[n.concept_id]; const s = style(n);
                    const val = collective ? n.media : (n.dominio != null ? n.dominio : n.estimativa);
                    const label = n.label.length > 22 ? n.label.slice(0, 21) + '…' : n.label;
                    const tip = collective ? `${n.label}: média ${pct(n.media)} (${n.alunos} aluno(s) com dados)`
                        : `${n.label} — ${(STATUS[n.status] || {}).label}\n` + (n.dominio != null ? `Domínio medido: ${pct(n.dominio)}` : n.estimativa != null ? `Indício do grafo: ${pct(n.estimativa)} (não é domínio)` : 'Sem evidências');
                    return html`<g key=${n.concept_id} className=${'node' + (selected === n.concept_id ? ' sel' : '')}
                            transform=${`translate(${p.x},${p.y})`} onClick=${() => onSelect && onSelect(n.concept_id)}
                            tabIndex="0" onKeyDown=${ev => { if (ev.key === 'Enter' && onSelect) onSelect(n.concept_id); }}>
                        <title>${tip}</title>
                        <rect width=${nodeW} height=${nodeH} rx="8" fill=${s.fill} stroke=${s.stroke} strokeDasharray=${s.dash || undefined} />
                        <text x="8" y="16" fill="#263238">${label}</text>
                        <text x="8" y="31" fill=${s.stroke} style=${{ fontWeight: 600 }}>${val == null ? '—' : pct(val)}${!collective && n.dominio == null && n.estimativa != null ? ' (indício)' : ''}</text>
                    </g>`;
                })}
            </svg>
            <div className="gkt-legend">
                ${collective ? html`<span>Média da turma: <b style=${{ color: '#2e7d32' }}>≥ 95%</b> · <b style=${{ color: '#1565c0' }}>60–95%</b> · <b style=${{ color: '#ef6c00' }}>40–60%</b> · <b style=${{ color: '#c62828' }}>&lt;40%</b></span>`
                : html`${Object.keys(STATUS).map(k => html`<span key=${k}><i style=${{ borderColor: STATUS[k].color, background: STATUS[k].fill }}></i>${STATUS[k].label}</span>`)}
                       <span>Borda sólida = domínio medido · tracejada = indício do grafo</span>`}
                ${highlight && highlight.length ? html`<span style=${{ color: '#ef6c00' }}>━ caminho da raiz do erro</span>` : null}
            </div>
        </div>`;
    }

    // ─── Llama: feedback, explicação do erro e exercícios ───────────────────

    function LlamaFeedback({ api, studentId, audience }) {
        const [st, setSt] = useState({});
        const run = force => {
            setSt({ loading: true });
            api('recommendation', { json: { student_id: studentId, force } })
                .then(d => setSt({ data: d })).catch(e => setSt({ error: e.message }));
        };
        return html`<div className="gkt-card">
            <h4><span className="glyphicon glyphicon-education"></span> ${audience === 'student' ? 'Conversa com o tutor' : 'Recomendações pedagógicas'} <small>Llama · interpreta os números do BKT e do grafo</small></h4>
            <div className="gkt-btn-row">
                <button className="btn btn-primary btn-sm" disabled=${st.loading} onClick=${() => run(false)}>
                    ${audience === 'student' ? 'Receber feedback personalizado' : 'Gerar recomendações para este aluno'}</button>
                ${st.data ? html`<button className="btn btn-default btn-sm" disabled=${st.loading} onClick=${() => run(true)}>Gerar de novo</button>` : null}
            </div>
            ${st.loading ? html`<${Loading} text="O modelo local está a pensar (pode levar até 2 minutos sem GPU)…" />` : null}
            ${st.error ? html`<div className="alert alert-warning" style=${{ marginTop: 8 }}>${st.error}</div>` : null}
            ${st.data ? html`<div className="gkt-llm">${st.data.texto}</div>
                <div className="gkt-muted">${st.data.cached ? 'Do cache · ' : ''}${st.data.model} · ${st.data.generated_at}</div>` : null}
        </div>`;
    }

    function ExerciseGenerator({ api, studentId, concepts, defaultConcept }) {
        const [cid, setCid] = useState(defaultConcept || '');
        const [st, setSt] = useState({});
        const [shown, setShown] = useState(0);
        useEffect(() => { if (defaultConcept && !cid) setCid(defaultConcept); }, [defaultConcept]);
        const gen = () => {
            setSt({ loading: true }); setShown(0);
            api('exercise', { json: { student_id: studentId, concept_id: cid || null } })
                .then(d => setSt({ data: d })).catch(e => setSt({ error: e.message }));
        };
        const ex = st.data;
        return html`<div className="gkt-card">
            <h4><span className="glyphicon glyphicon-pencil"></span> Exercício adaptativo <small>gerado pelo Llama no nível certo</small></h4>
            <div style=${{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
                <select className="form-control input-sm" style=${{ maxWidth: 260 }} value=${cid} onChange=${e => setCid(e.target.value)} aria-label="Conceito do exercício">
                    <option value="">Sugerido pelo sistema</option>
                    ${concepts.map(c => html`<option key=${c.concept_id} value=${c.concept_id}>${c.label}</option>`)}
                </select>
                <button className="btn btn-success btn-sm" disabled=${st.loading} onClick=${gen}>Gerar exercício</button>
            </div>
            ${st.loading ? html`<${Loading} text="Criando um exercício para você…" />` : null}
            ${st.error ? html`<div className="alert alert-warning" style=${{ marginTop: 8 }}>${st.error}</div>` : null}
            ${ex ? html`<div className="gkt-ex">
                <div className="gkt-muted">${ex.conceito} · nível ${ex.nivel}</div>
                <div className="q">${ex.enunciado}</div>
                ${ex.pistas.slice(0, shown).map((p, i) => html`<p key=${i} style=${{ margin: '4px 0' }}><b>Pista ${i + 1}:</b> ${p}</p>`)}
                ${shown === ex.pistas.length + 1 && ex.resposta ? html`<p style=${{ marginTop: 6 }}><b>Resposta:</b> ${ex.resposta}</p>` : null}
                <div className="gkt-btn-row">
                    ${shown < ex.pistas.length ? html`<button className="btn btn-default btn-xs" onClick=${() => setShown(shown + 1)}>Mostrar pista ${shown + 1}</button>` : null}
                    ${ex.resposta && shown <= ex.pistas.length ? html`<button className="btn btn-default btn-xs" onClick=${() => setShown(ex.pistas.length + 1)}>Ver resposta</button>` : null}
                </div>
                <div className="gkt-muted">Tente resolver antes de abrir as pistas — pense em voz alta!${ex.aviso ? ' · ' + ex.aviso : ''}</div>
            </div>` : null}
        </div>`;
    }

    // ─── Estudante: exercícios no jogo ──────────────────────────────────────
    // (As perguntas ao tutor ficam no tutor-ia.html: js/tutor-guided.js.)

    const EX_TIPO = { reforco: 'Reforço', desafio: 'Desafio', progresso: 'Prática', confirmacao: 'Confirmação', avanco: 'Avanço' };

    function GameExercisesCard({ api, studentId, gameUrl }) {
        const [st, setSt] = useState({});
        useEffect(() => {
            api('game_exercises' + (studentId ? '?student_id=' + studentId : '')).then(d => setSt({ list: d.exercicios })).catch(() => {});
        }, [studentId]);
        const gen = () => {
            setSt(s => Object.assign({}, s, { loading: true, msg: null, error: null }));
            api('game_exercises', { json: { student_id: studentId, max: 3 } })
                .then(d => setSt({ list: d.exercicios, msg: d.criados > 0 ? `${d.criados} exercício(s) novo(s) adicionados ao jogo.` : (d.limite_atingido ? 'Você já tem exercícios pendentes — resolva-os primeiro.' : 'Nenhum exercício novo para agora.') }))
                .catch(e => setSt(s => Object.assign({}, s, { loading: false, error: e.message })));
        };
        const pend = (st.list || []).filter(e => e.status === 'pendente');
        return html`<div className="gkt-card">
            <h4><span className="glyphicon glyphicon-screenshot"></span> Exercícios no jogo <small>escolhidos para você pelo BKT e pelo grafo</small></h4>
            <div className="gkt-btn-row" style=${{ marginTop: 0 }}>
                <button className="btn btn-success btn-sm" disabled=${st.loading} onClick=${gen}>
                    <span className="glyphicon glyphicon-plus"></span> Gerar exercício</button>
                ${pend.length ? html`<a className="btn btn-primary btn-sm" href=${(gameUrl || './index.html') + '#exercicios'}>
                    <span className="glyphicon glyphicon-play"></span> Ir para o jogo e resolver (${pend.length})</a>` : null}
            </div>
            ${st.msg ? html`<div className="alert alert-success" style=${{ margin: '8px 0 0', padding: '6px 10px' }}>${st.msg}</div>` : null}
            ${st.error ? html`<div className="alert alert-warning" style=${{ margin: '8px 0 0', padding: '6px 10px' }}>${st.error}</div>` : null}
            ${pend.length ? html`<ul className="gkt-list" style=${{ marginTop: 8 }}>${pend.map(e => html`<li key=${e.id}>
                <b>${e.jogo} · ${e.operacao} · nível ${e.difficulty}</b> <span className="gkt-badge gkt-st-em_progresso">${EX_TIPO[e.tipo] || e.tipo}</span>
                <div className="gkt-muted">${e.motivo}</div></li>`)}</ul>`
              : html`<p className="gkt-muted" style=${{ marginTop: 8 }}>Clique em "Gerar exercício": os exercícios aparecem no jogo, em "Exercícios para você resolver".</p>`}
        </div>`;
    }

    function ErrorExplain({ api, studentId, conceptId }) {
        const [st, setSt] = useState({});
        const go = () => {
            setSt({ loading: true });
            api('explain_error', { json: { student_id: studentId, concept_id: conceptId } })
                .then(d => setSt({ data: d })).catch(e => setSt({ error: e.message }));
        };
        return html`<div>
            <button className="btn btn-info btn-xs" disabled=${st.loading} onClick=${go}><span className="glyphicon glyphicon-comment"></span> Explicar com o tutor</button>
            ${st.loading ? html`<${Loading} text="O tutor está a preparar perguntas para você pensar…" />` : null}
            ${st.error ? html`<div className="text-warning" style=${{ fontSize: 12 }}>${st.error}</div>` : null}
            ${st.data ? html`<div className="gkt-llm">${st.data.texto}</div>` : null}
        </div>`;
    }

    // ─── Painel do estudante ────────────────────────────────────────────────

    /** Botões das 5 visões do rastreamento individual, com a contagem de cada uma. */
    function CategoryFilter({ state, value, onChange }) {
        const n = (state.resumo && state.resumo.categorias) || {};
        return html`<div className="gkt-cat-filter" role="tablist" aria-label="Categorias de conceitos">
            ${Object.keys(CATEGORIAS).map(k => html`<button key=${k} type="button" role="tab" aria-selected=${value === k}
                className=${'gkt-cat gkt-cat-' + k + (value === k ? ' active' : '')} title=${CATEGORIAS[k].desc || 'Todos os conceitos do grafo'}
                onClick=${() => onChange(k)}>
                <span className=${'glyphicon glyphicon-' + CATEGORIAS[k].icon}></span> ${CATEGORIAS[k].label}
                <span className="gkt-cat-n">${n[k] != null ? n[k] : 0}</span>
            </button>`)}
        </div>`;
    }

    /** Lista dos conceitos da categoria escolhida, com o motivo de cada um. */
    function CategoryList({ state, value, you, onSelect }) {
        const list = state.conceitos.filter(c => inCategory(c, value))
            .sort((a, b) => (a.level - b.level) || (a.concept_id - b.concept_id));
        const info = CATEGORIAS[value] || CATEGORIAS.todos;
        const why = c => {
            if (value === 'prereq_nao_dominado') {
                return `base de ${c.pre_requisito_de.join(', ')} — ${c.dominio != null ? 'domínio medido ' + pct(c.dominio) : 'ainda não praticado'}`;
            }
            const parts = [c.dominio != null ? 'domínio medido ' + pct(c.dominio) : 'ainda não praticado'];
            if (c.erros_30d) parts.push(c.erros_30d + ' erro(s) nos últimos 30 dias');
            if (c.categoria === 'dificuldade' && c.dominio != null && c.dominio >= 0.6) parts.push('domínio caindo');
            return parts.join(' · ');
        };
        const empty = {
            dominado: 'Nenhum conceito dominado ainda — o domínio só conta quando é medido nas suas respostas (≥ 95%).',
            desenvolvimento: 'Nenhum conceito em desenvolvimento.',
            dificuldade: 'Nenhum conceito com dificuldade medida. 👍',
            prereq_nao_dominado: 'Nenhum pré-requisito pendente nos conceitos que ' + (you ? 'você já praticou' : 'o aluno já praticou') + '.',
        };
        return html`<div className="gkt-cat-list">
            <div className="gkt-muted" style=${{ marginBottom: 4 }}><b>${info.label}</b>${info.desc ? ' — ' + info.desc : ''}</div>
            ${list.length ? html`<div className="gkt-cat-items">${list.map(c => html`<button key=${c.concept_id} type="button"
                    className=${'gkt-cat-item gkt-cat-item-' + c.categoria + (c.prereq_nao_dominado ? ' prereq' : '')} onClick=${() => onSelect(c.concept_id)}>
                    <b>${c.label}</b> <span className="gkt-muted">${value === 'todos' && c.dominio != null ? (CAT_LABEL[c.categoria] + ' · ') : ''}${why(c)}</span>
                </button>`)}</div>`
                : html`<p className="gkt-muted" style=${{ margin: 0 }}>${empty[value] || 'Nenhum conceito.'}</p>`}
        </div>`;
    }

    // ─── Trilha adaptativa do aluno: 6 componentes ──────────────────────────

    const TRAIL_SECTIONS = [
        { k: 'etapas', t: 'Conceitos e etapas', s: 'Pré-requisitos e progressão', icon: 'th-list' },
        { k: 'estado', t: 'Estado da aprendizagem', s: 'Resumo do percurso individual', icon: 'dashboard' },
        { k: 'percurso', t: 'Percurso personalizado', s: 'Sequência de conteúdos', icon: 'road' },
        { k: 'proxima', t: 'Próxima aprendizagem', s: 'Recomendação do KT', icon: 'flag' },
        { k: 'atividade', t: 'Atividade recomendada', s: 'Ação pedagógica', icon: 'play-circle' },
        { k: 'seguintes', t: 'Etapas seguintes', s: 'Planejamento da aprendizagem', icon: 'calendar' },
        { k: 'ajuste', t: 'Ajuste da trilha', s: 'Personalização contínua', icon: 'refresh' },
    ];
    const STEP = {
        concluida: { label: 'Concluída', color: '#22a565', bg: '#e8f6ee' },
        atual: { label: 'Etapa atual', color: '#2563eb', bg: '#e6efff' },
        em_desenvolvimento: { label: 'Em desenvolvimento', color: '#0277bd', bg: '#e3f2fd' },
        recomendada: { label: 'Recomendada', color: '#f08a24', bg: '#fff1e3' },
        proxima: { label: 'Próxima', color: '#78909c', bg: '#f1f4f7' },
    };
    const LEVEL_NAME = { sem_dados: 'Começando', 'iniciante': 'Iniciante', 'intermediário': 'Intermediário', 'avançado': 'Avançado' };
    const PRE_SIT = { atendido: ['Atendido', 'gkt-st-dominado'], nao_atendido: ['Não atendido', 'gkt-alta'], nao_medido: ['Ainda não medido', 'gkt-warn'] };

    const Sec = ({ icon, title, sub, children }) => html`<div className="gkt-card trl-sec">
        <h4><span className=${'glyphicon glyphicon-' + icon}></span> ${title} ${sub ? html`<small>${sub}</small>` : null}</h4>${children}</div>`;
    const StepChip = ({ e }) => html`<span className="trl-chip" style=${{ borderColor: STEP[e.estado].color, background: STEP[e.estado].bg }}
        title=${STEP[e.estado].label + (e.dominio != null ? ' · domínio ' + pct(e.dominio) : '')}>${e.label}</span>`;
    const LevelDots = ({ n, max }) => html`<span className="trl-dots" aria-label=${'nível ' + n + ' de ' + (max || 3)}>
        ${Array.from({ length: max || 3 }, (_, i) => html`<i key=${i} className=${i < n ? 'on' : ''}></i>`)}</span>`;

    /** 1. Estado da aprendizagem */
    function TrailState({ trail, state, you }) {
        const e = trail.estado, r = state.resumo;
        const done = trail.percurso.filter(x => x.estado === 'concluida');
        const todo = trail.percurso.filter(x => x.estado !== 'concluida');
        return html`<div>
            <div className="trl-kpis">
                <div className="trl-kpi trl-kpi-hero">
                    <div className="l">Nível atual de aprendizagem</div>
                    <div className="v">${LEVEL_NAME[e.nivel] || e.nivel}</div>
                    <div className="s">${e.cobertura ? `${e.cobertura.medidos} de ${e.cobertura.mensuraveis} conceitos do jogo praticados` : ''} · domínio médio ${pct(e.dominio_medio)}</div>
                </div>
                <div className="trl-kpi">
                    <div className="l">Progresso da trilha</div>
                    <div className="v">${pct(e.progresso)}</div>
                    <div className="trl-progress"><div style=${{ width: Math.round(e.progresso * 100) + '%' }}></div></div>
                    <div className="s">${e.concluidas} de ${e.total} etapas concluídas</div>
                </div>
                <div className="trl-kpi">
                    <div className="l">Etapa atual</div>
                    <div className="v trl-v-sm">${e.atual ? e.atual.label : '—'}</div>
                    <div className="s">${e.atual ? (e.atual.dominio != null ? 'domínio medido ' + pct(e.atual.dominio) : 'ainda não medido') : 'trilha concluída'}</div>
                </div>
                <div className="trl-kpi">
                    <div className="l">Desempenho previsto</div>
                    <div className="v">${pct(r.desempenho_previsto)}</div>
                    <div className="s">chance média de acerto nos conceitos trabalhados</div>
                </div>
            </div>
            <div className="gkt-row">
                <div className="gkt-col">
                    <${Sec} icon="ok-circle" title=${'Etapas concluídas (' + done.length + ')'} sub="domínio medido ≥ 95%">
                        ${done.length ? html`<div className="trl-chips">${done.map(x => html`<${StepChip} key=${x.concept_id} e=${x} />`)}</div>`
                            : html`<p className="gkt-muted">Nenhuma etapa concluída ainda — só conta como concluída quando o domínio é medido ${you ? 'nas suas respostas' : 'nas respostas do aluno'}.</p>`}
                    </${Sec}>
                </div>
                <div className="gkt-col">
                    <${Sec} icon="hourglass" title=${'Etapas ainda não concluídas (' + todo.length + ')'} sub="na ordem da trilha">
                        <div className="trl-chips">${todo.map(x => html`<${StepChip} key=${x.concept_id} e=${x} />`)}</div>
                    </${Sec}>
                </div>
            </div>
            <div className="trl-legend">${Object.keys(STEP).map(k => html`<span key=${k}><i style=${{ background: STEP[k].color }}></i>${STEP[k].label}</span>`)}</div>
        </div>`;
    }

    /** 2. Percurso personalizado — sequência adaptativa (o mapa do percurso fica no Histórico de Aprendizagem) */
    function TrailPath({ trail, histUrl }) {
        const groups = [
            ['Conceitos já estudados', x => x.estado === 'concluida'],
            ['Conceitos em desenvolvimento', x => x.estado === 'atual' || x.estado === 'em_desenvolvimento'],
            ['Conceitos recomendados', x => x.estado === 'recomendada'],
            ['Próximos conteúdos', x => x.estado === 'proxima'],
        ];
        return html`<div>
            <div className="trl-groups">${groups.map(([t, f]) => {
                const list = trail.percurso.filter(f);
                return html`<div className="trl-group" key=${t}><div className="trl-group-h">${t} <b>${list.length}</b></div>
                    ${list.length ? html`<div className="trl-chips">${list.map(x => html`<${StepChip} key=${x.concept_id} e=${x} />`)}</div>` : html`<span className="gkt-muted">—</span>`}</div>`;
            })}</div>
            <${Sec} icon="sort-by-order" title="Ordem adaptativa de aprendizagem" sub="pré-requisitos primeiro; recalculada a cada resposta">
                <ol className="trl-timeline">${trail.percurso.map(x => html`<li key=${x.concept_id} className=${'st-' + x.estado}>
                    <span className="trl-dot" style=${{ background: STEP[x.estado].color }}>${x.ordem}</span>
                    <div className="trl-tl-body">
                        <div className="trl-tl-top"><b>${x.label}</b>
                            <span className="trl-badge" style=${{ color: STEP[x.estado].color, background: STEP[x.estado].bg }}>${STEP[x.estado].label}</span></div>
                        <div className="gkt-muted">${x.objetivo}</div>
                        ${x.dominio != null ? html`<div style=${{ maxWidth: 260, marginTop: 4 }}><${Bar} value=${x.dominio} /></div>` : null}
                    </div></li>`)}</ol>
            </${Sec}>
            ${histUrl ? html`<p className="gkt-muted"><span className="glyphicon glyphicon-map-marker"></span> O grafo de conhecimento do percurso está em
                <a href=${histUrl}>Histórico de Aprendizagem › Mapa do percurso</a>.</p>` : null}
        </div>`;
    }

    /**
     * Mapa do percurso (rastreamento individual, BKT + Graph KT): o grafo de conhecimento
     * do aluno com as 5 visões. Mostrado em grafo-conhecimento.html#historico.
     */
    function StudentMap({ api, studentId, audience }) {
        const [state, setState] = useState(null);
        const [error, setError] = useState(null);
        const [sel, setSel] = useState(null);
        const [cat, setCat] = useState('todos');
        useEffect(() => {
            setState(null); setError(null); setSel(null); setCat('todos');
            api('student' + (studentId ? '?student_id=' + studentId : '')).then(setState).catch(e => setError(e.message));
        }, [studentId]);
        if (error) return html`<div className="alert alert-danger">Erro ao carregar o mapa do percurso: ${error}</div>`;
        if (!state) return html`<${Loading} text="Carregando o mapa do percurso…" />`;
        const you = audience !== 'professor';
        const selC = sel ? state.conceitos.find(c => c.concept_id === sel) : null;
        return html`<div className="gkt">
            <div className="gkt-card">
                <h4><span className="glyphicon glyphicon-map-marker"></span> ${you ? 'Mapa do meu percurso' : 'Mapa do percurso'}
                    </h4>
                <${CategoryFilter} state=${state} value=${cat} onChange=${c => { setCat(c); setSel(null); }} />
                <${KnowledgeMap} nodes=${state.conceitos} edges=${state.arestas} errors=${state.erros_cometidos} selected=${sel} highlight=${null}
                    studentLabel=${you ? 'Você' : 'Aluno'} category=${cat} onSelect=${id => setSel(id === sel ? null : id)} />
                <${PrereqOrder} state=${state} sel=${sel} onSelect=${setSel} />
                <${CategoryList} state=${state} value=${cat} you=${you} onSelect=${setSel} />
                ${selC ? html`<div className="gkt-card gkt-detail" style=${{ marginTop: 10, marginBottom: 0 }}>
                    <h4>${selC.label} <${Badge} status=${selC.status} /> <${Spark} serie=${selC.serie} /></h4>
                    <p style=${{ margin: '0 0 6px' }}>${selC.explicacao}</p>
                    ${selC.pre_requisitos.length ? html`<div className="gkt-muted">Pré-requisitos: ${selC.pre_requisitos.map(p =>
                        `${p.label} ${p.dominio != null ? pct(p.dominio) : p.estimativa != null ? '~' + pct(p.estimativa) + ' (indício)' : '(sem dados)'}`).join(' · ')}</div>` : null}
                </div>` : html`<p className="gkt-muted" style=${{ marginTop: 6 }}>Clique num conceito para ver a explicação, os pré-requisitos e a evolução.</p>`}
            </div>
        </div>`;
    }

    /**
     * Ordem de aprendizagem: cada conceito com os pré-requisitos que o aluno precisa aprender antes.
     * Clicar num conceito ou pré-requisito seleciona só ele e a sua cadeia de pré-requisitos.
     */
    function PrereqOrder({ state, sel, onSelect }) {
        const byId = {}; state.conceitos.forEach(c => { byId[c.concept_id] = c; });
        const pre = {}; (state.arestas || []).forEach(e => { (pre[e.target] = pre[e.target] || []).push(e.source); });
        const keep = new Set();
        if (sel != null) { keep.add(sel); const st = [sel]; while (st.length) (pre[st.pop()] || []).forEach(p => { if (!keep.has(p)) { keep.add(p); st.push(p); } }); }
        const list = state.conceitos.slice().sort((a, b) => (a.level - b.level) || (a.concept_id - b.concept_id)).filter(c => sel == null || keep.has(c.concept_id));
        const chip = id => { const c = byId[id]; return c.status === 'dominado' ? 'ok' : c.dominio != null && c.dominio < 0.4 ? 'gap' : c.dominio != null ? 'check' : 'none'; };
        return html`<div className="kg-order" aria-live="polite">
            <div className="kg-order-head"><b>Ordem de aprendizagem</b>
                <span>${sel != null && byId[sel] ? html`Mostrando «${byId[sel].label}» e o que precisa aprender antes. <button type="button" className="btn btn-default btn-xs" onClick=${() => onSelect(null)}>Ver todos ✕</button>`
                    : 'Clique num conceito ou pré-requisito para ver só o que se relaciona com ele.'}</span></div>
            <ol className="kg-order-list">${list.map(c => html`<li key=${c.concept_id} className=${c.concept_id === sel ? 'sel' : ''}>
                <button type="button" className="kg-order-c" aria-pressed=${c.concept_id === sel} onClick=${() => onSelect(c.concept_id === sel ? null : c.concept_id)}><i>${c.level}</i>${c.label}</button>
                <span className="kg-order-pre">${(pre[c.concept_id] || []).length ? html`antes: ${pre[c.concept_id].filter(p => byId[p]).map(p => html`<button type="button" key=${p} className=${'kg-chip ' + chip(p)} onClick=${() => onSelect(p === sel ? null : p)}>${byId[p].label}</button>`)}` : html`<em>ponto de partida</em>`}</span></li>`)}</ol>
        </div>`;
    }

    /** 3. Próxima aprendizagem */
    function TrailNext({ trail, state, you, tutorUrl }) {
        const p = trail.proxima;
        if (!p) return html`<${Sec} icon="flag" title="Próxima aprendizagem"><p className="gkt-muted">Trilha concluída — todos os conceitos estão dominados. 🎉</p></${Sec}>`;
        return html`<div className="gkt-row">
            <div className="gkt-col-2">
                <div className="gkt-card trl-focus">
                    <div className="trl-eyebrow">Próximo conceito recomendado</div>
                    <h3>${p.label}</h3>
                    <div className="trl-meta">
                        <span>Domínio medido: <b>${p.dominio != null ? pct(p.dominio) : 'ainda não medido'}</b></span>
                        <span>Chance de acerto: <b>${pct(p.p_acerto)}</b></span>
                    </div>
                    <div className="trl-block"><div className="trl-block-h"><span className="glyphicon glyphicon-screenshot"></span> Objetivo de aprendizagem</div><p>${p.objetivo}</p></div>
                    <div className="trl-block"><div className="trl-block-h"><span className="glyphicon glyphicon-info-sign"></span> Justificativa da recomendação</div>
                        <ul className="trl-why">${p.justificativa.map((j, i) => html`<li key=${i}>${j}</li>`)}</ul></div>
                </div>
            </div>
            <div className="gkt-col">
                <${Sec} icon="link" title="Pré-requisitos necessários">
                    ${p.pre_requisitos.length ? html`<ul className="gkt-list">${p.pre_requisitos.map(x => html`<li key=${x.concept_id}>
                        <div className="trl-tl-top"><b>${x.label}</b> <span className=${'gkt-badge ' + PRE_SIT[x.situacao][1]}>${PRE_SIT[x.situacao][0]}</span></div>
                        <div className="gkt-muted">${x.dominio != null ? 'domínio medido ' + pct(x.dominio) : x.estimativa != null ? 'indício do grafo ~' + pct(x.estimativa) + ' (não é domínio)' : 'sem dados'} · mínimo 60%</div>
                    </li>`)}</ul>` : html`<p className="gkt-muted">Este conceito não tem pré-requisitos.</p>`}
                </${Sec}>
            </div>
        </div>`;
    }

    /**
     * O aluno que quer continuar a praticar pede mais exercícios, ou de nível mais avançado.
     * É o que faz o botão "Gerar novos exercícios" voltar ao jogo depois de concluir tudo
     * (o botão não reaparece sozinho — ver GraphKt_service::generate_button_state).
     */
    function PracticeRequest({ api, gameUrl }) {
        const [st, setSt] = useState({});
        const ask = tipo => {
            setSt({ loading: true });
            api('exercise_request', { json: { tipo } })
                .then(() => setSt({ ok: tipo }))
                .catch(e => setSt({ error: e.message }));
        };
        return html`<div className="gkt-card">
            <h4><span className="glyphicon glyphicon-repeat"></span> Continuar a praticar <small>o botão "Gerar novos exercícios" aparece no jogo depois do seu pedido</small></h4>
            <div className="gkt-btn-row" style=${{ marginTop: 0 }}>
                <button className="btn btn-success btn-sm" disabled=${st.loading} onClick=${() => ask('mais')}><span className="glyphicon glyphicon-plus"></span> Quero mais exercícios</button>
                <button className="btn btn-default btn-sm" disabled=${st.loading} onClick=${() => ask('avancado')}><span className="glyphicon glyphicon-arrow-up"></span> Quero exercícios mais avançados</button>
            </div>
            ${st.ok ? html`<div className="alert alert-success" style=${{ margin: '8px 0 0', padding: '6px 10px' }}>
                Pedido registrado${st.ok === 'avancado' ? ' (nível mais avançado)' : ''}. Abra o jogo e clique em "Gerar novos exercícios".
                ${gameUrl ? html` <a href=${gameUrl}>Ir para o jogo</a>` : null}</div>` : null}
            ${st.error ? html`<div className="alert alert-warning" style=${{ margin: '8px 0 0', padding: '6px 10px' }}>${st.error}</div>` : null}
        </div>`;
    }

    /** 4. Atividade recomendada */
    function TrailActivity({ trail, state, you, gameUrl, api, audience }) {
        const a = trail.atividade;
        if (!a) return html`<${Sec} icon="play-circle" title="Atividade recomendada"><p className="gkt-muted">Nenhuma atividade pendente.</p></${Sec}>`;
        const startUrl = a.jogavel && gameUrl ? `${gameUrl}#jogar=${a.game_name}:${a.game_operation}:${a.nivel}` : null;
        return html`<div>
            <div className="gkt-card trl-activity">
                <div className="trl-act-main">
                    <div className="trl-eyebrow">Exercício recomendado</div>
                    <h3>${a.jogavel ? `${a.jogo} · ${a.operacao}` : 'Estudo orientado'} <small>${a.label}</small></h3>
                    <div className="trl-act-grid">
                        <div><div className="l">Nível de dificuldade</div><div className="v">${a.nivel ? html`Nível ${a.nivel} <${LevelDots} n=${a.nivel} max=${3} />` : '—'}</div></div>
                        <div><div className="l">Tipo de atividade</div><div className="v">${a.tipo_label}</div><div className="gkt-muted">${a.tipo_descricao}</div></div>
                    </div>
                    <div className="trl-block"><div className="trl-block-h"><span className="glyphicon glyphicon-screenshot"></span> Objetivo da atividade</div><p>${a.objetivo}</p></div>
                    ${a.materiais && a.materiais.length ? html`<div style=${{ fontSize: 12 }}>📖 ${a.materiais.map((m, i) => html`<a key=${i} href=${m.url} target="_blank" rel="noopener noreferrer" style=${{ marginRight: 8 }}>${m.titulo}</a>`)}</div>` : null}
                </div>
                <div className="trl-act-cta">
                    ${startUrl ? html`<a className="trl-btn" href=${startUrl}><span className="glyphicon glyphicon-play"></span> Iniciar atividade</a>`
                        : html`<span className="gkt-muted">Este conceito ainda não tem jogo — use o material e o Tutor IA.</span>`}
                </div>
            </div>
            ${you ? html`<${PracticeRequest} api=${api} gameUrl=${gameUrl} />` : null}
            ${!you ? html`<div className="gkt-row"><div className="gkt-col"><${LlamaFeedback} api=${api} studentId=${state.student_id} audience=${audience} /></div>
                <div className="gkt-col"><${ExerciseGenerator} api=${api} studentId=${state.student_id}
                    concepts=${state.conceitos.filter(c => c.status !== 'dominado')} defaultConcept=${String(a.concept_id)} /></div></div>` : null}
        </div>`;
    }

    /** 5. Etapas seguintes */
    function TrailNextSteps({ trail }) {
        if (!trail.seguintes.length) return html`<${Sec} icon="calendar" title="Etapas seguintes"><p className="gkt-muted">Não há mais etapas depois da atual.</p></${Sec}>`;
        return html`<div>
            <div className="gkt-row">${trail.seguintes.map(s => html`<div className="gkt-col" key=${s.concept_id}>
                <div className="gkt-card trl-next">
                    <div className="trl-eyebrow">${s.posicao === 'seguinte' ? 'Conteúdo seguinte' : 'Conteúdo posterior'}</div>
                    <h3>${s.label}</h3>
                    <div className="trl-block"><div className="trl-block-h"><span className="glyphicon glyphicon-screenshot"></span> Objetivo a alcançar</div><p>${s.objetivo}</p></div>
                    <div className="trl-block"><div className="trl-block-h"><span className="glyphicon glyphicon-check"></span> Condições para avançar</div>
                        <ul className="trl-cond">${s.condicoes.map((c, i) => html`<li key=${i}>${c}</li>`)}</ul></div>
                </div></div>`)}</div>
            <${Sec} icon="sort-by-order" title="Planejamento" sub="ordem completa a partir da etapa atual">
                <div className="gkt-path">${trail.percurso.filter(x => x.estado !== 'concluida').map((x, i) => html`<${React.Fragment} key=${x.concept_id}>
                    ${i ? html`<span className="arr">›</span>` : null}<${StepChip} e=${x} /></${React.Fragment}>`)}</div>
            </${Sec}>
        </div>`;
    }

    /** 7. Ajuste da trilha */
    function TrailAdjust({ trail, state, api, you, tutorUrl }) {
        const a = trail.ajustes;
        const arrow = (rec, last) => last == null ? '' : rec > last ? '↑ subir' : rec < last ? '↓ descer' : '= manter';
        return html`<div className="gkt-row">
            <div className="gkt-col">
                <${Sec} icon="flash" title="Atualização após cada exercício" sub="as últimas respostas">
                    ${a.atualizacoes.length ? html`<table className="trl-table"><thead><tr><th>Conceito</th><th>Resposta</th><th>Domínio</th><th>Nível</th></tr></thead>
                        <tbody>${a.atualizacoes.map((u, i) => html`<tr key=${i}>
                            <td>${u.label}${u.mudanca ? html`<div className="trl-change">${u.mudanca}</div>` : null}</td>
                            <td>${u.resultado === 'hit' ? html`<span className="trl-ok">✓ acerto</span>` : html`<span className="trl-err">✗ ${u.resultado === 'timeout' ? 'tempo' : 'erro'}</span>`}</td>
                            <td className="trl-num">${pct(u.antes)} → <b>${pct(u.depois)}</b> <span className=${u.variacao >= 0 ? 'trl-ok' : 'trl-err'}>${u.variacao >= 0 ? '+' : ''}${Math.round(u.variacao * 100)}</span></td>
                            <td className="trl-num">${u.nivel || '—'}</td></tr>`)}</tbody></table>`
                        : html`<p className="gkt-muted">Ainda sem respostas — jogue para a trilha começar a se ajustar.</p>`}
                </${Sec}>
                <${Sec} icon="random" title="Reorganização da sequência">
                    <p className="gkt-muted" style=${{ marginTop: 0 }}>A cada resposta, a ordem é recalculada: pré-requisitos primeiro, depois o nível do conceito e a chance de acerto.</p>
                    ${a.mudancas_de_estado.length ? html`<ul className="trl-why">${a.mudancas_de_estado.map((m, i) => html`<li key=${i}>${m}</li>`)}</ul>`
                        : html`<p className="gkt-muted">Nenhum conceito mudou de estado nas últimas respostas.</p>`}
                    <div className="gkt-muted" style=${{ marginTop: 6 }}>Ordem atual:</div>
                    <div className="gkt-path">${a.ordem_atual.map((l, i) => html`<${React.Fragment} key=${l}>${i ? html`<span className="arr">›</span>` : null}<span className="step">${l}</span></${React.Fragment}>`)}</div>
                </${Sec}>
            </div>
            <div className="gkt-col">
                ${you
                    // Estudante: a revisão de pré-requisitos e a raiz dos erros ficam só no Tutor IA (js/tutor-guided.js)
                    ? null
                    // Professor vendo um aluno: continua aqui (o Tutor IA do professor não mostra os dados do aluno)
                    : html`<${Sec} icon="link" title="Revisão de pré-requisitos">
                        ${a.revisao_pre_requisitos.length ? html`<ul className="gkt-list">${a.revisao_pre_requisitos.map(r => html`<li key=${r.label}>
                            <b>${r.label}</b> <span className="gkt-muted">· ${r.dominio != null ? 'domínio ' + pct(r.dominio) : 'não medido'}</span><div className="gkt-muted">${r.motivo}</div></li>`)}</ul>`
                            : html`<p className="gkt-muted">Nenhum pré-requisito precisa de revisão agora.</p>`}
                        ${state.diagnosticos.length ? html`<div className="trl-sub-h">Raiz dos erros recentes</div>
                            <ul className="gkt-list">${state.diagnosticos.map(d => html`<li key=${d.concept_id}><b>${d.label}</b> <span className="gkt-muted">· ${d.erros_30d} erro(s)</span>
                                <p style=${{ fontSize: 13, margin: '4px 0' }}>${d.explicacao}</p><${ErrorExplain} api=${api} studentId=${state.student_id} conceptId=${d.concept_id} /></li>`)}</ul>` : null}
                      </${Sec}>`}
                <${Sec} icon="tasks" title="Adaptação da dificuldade">
                    <table className="trl-table"><thead><tr><th>Conceito</th><th>Domínio</th><th>Último nível</th><th>Recomendado</th></tr></thead>
                        <tbody>${a.dificuldade.map(d => html`<tr key=${d.label}><td>${d.label}</td><td className="trl-num">${pct(d.dominio)}</td>
                            <td className="trl-num">${d.ultimo_nivel || '—'}</td>
                            <td><b>Nível ${d.nivel_recomendado}</b> <span className="gkt-muted">${arrow(d.nivel_recomendado, d.ultimo_nivel)}</span></td></tr>`)}</tbody></table>
                    <p className="gkt-muted" style=${{ marginBottom: 0 }}>${a.regra_dificuldade}</p>
                </${Sec}>
            </div>
        </div>`;
    }

    function StudentPanel({ api, studentId, audience, gameUrl, tutorUrl, histUrl, externalMenu }) {
        const [state, setState] = useState(null);
        const [trail, setTrail] = useState(null);
        const [error, setError] = useState(null);
        const dflt = window.GktStages ? 'etapas' : 'estado';
        // externalMenu: as abas ficam no submenu da Trilha adaptativa (navbar) e o endereço é #trilha/<aba>
        const fromHash = () => { const m = /^#trilha\/(\w+)/.exec(window.location.hash); return m && TRAIL_SECTIONS.some(s => s.k === m[1]) ? m[1] : dflt; };
        const [tab, setTab] = useState(externalMenu ? fromHash() : dflt);
        useEffect(() => {
            if (!externalMenu) return undefined;
            const on = () => setTab(fromHash());
            window.addEventListener('hashchange', on);
            return () => window.removeEventListener('hashchange', on);
        }, [externalMenu]);
        const go = k => { if (externalMenu) { window.location.hash = '#trilha/' + k; window.scrollTo(0, 0); } else setTab(k); };

        useEffect(() => {
            setState(null); setTrail(null); setError(null);
            const q = studentId ? '?student_id=' + studentId : '';
            Promise.all([api('student' + q), api('trail' + q)])
                .then(([s, t]) => { setState(s); setTrail(t); }).catch(e => setError(e.message));
        }, [studentId]);

        if (error) return html`<div className="alert alert-danger">Erro ao carregar a Trilha das Conquistas: ${error}</div>`;
        if (!state || !trail) return html`<${Loading} text="Calculando a sua Trilha das Conquistas (BKT + Graph KT)…" />`;

        const you = audience === 'student';
        // o link para o mapa só faz sentido no próprio percurso (o Histórico mostra o usuário logado)
        const props = { trail, state, you, api, audience, gameUrl, tutorUrl, histUrl: studentId ? null : histUrl };
        const idx = TRAIL_SECTIONS.findIndex(s => s.k === tab);
        return html`<div className="gkt trl">
            ${externalMenu ? null : html`<nav className="trl-nav" role="tablist" aria-label="Componentes da Trilha das Conquistas">
                ${TRAIL_SECTIONS.map((s, i) => html`<button key=${s.k} type="button" role="tab" aria-selected=${tab === s.k}
                    className=${'trl-tab' + (tab === s.k ? ' active' : '')} onClick=${() => setTab(s.k)}>
                    <span className="trl-tab-n">${i + 1}</span>
                    <span className="trl-tab-txt"><b>${s.t}</b><small>${s.s}</small></span>
                </button>`)}
            </nav>`}
            <div className="trl-head">
                <h3><span className=${'glyphicon glyphicon-' + TRAIL_SECTIONS[idx].icon}></span> ${idx + 1}. ${TRAIL_SECTIONS[idx].t}</h3>
                <span className="gkt-muted">${TRAIL_SECTIONS[idx].s}</span>
            </div>
            ${tab === 'etapas' && window.GktStages ? html`<${window.GktStages} api=${api} studentId=${studentId} you=${you} gameUrl=${gameUrl} tutorUrl=${tutorUrl} />` : null}
            ${tab === 'estado' ? html`<${TrailState} ...${props} />` : null}
            ${tab === 'percurso' ? html`<${TrailPath} ...${props} />` : null}
            ${tab === 'proxima' ? html`<${TrailNext} ...${props} />` : null}
            ${tab === 'atividade' ? html`<${TrailActivity} ...${props} />` : null}
            ${tab === 'seguintes' ? html`<${TrailNextSteps} ...${props} />` : null}
            ${tab === 'ajuste' ? html`<${TrailAdjust} ...${props} />` : null}
            <div className="trl-pager">
                ${idx > 0 ? html`<button type="button" className="btn btn-default btn-sm" onClick=${() => go(TRAIL_SECTIONS[idx - 1].k)}>‹ ${TRAIL_SECTIONS[idx - 1].t}</button>` : html`<span></span>`}
                ${idx < TRAIL_SECTIONS.length - 1 ? html`<button type="button" className="btn btn-primary btn-sm" onClick=${() => go(TRAIL_SECTIONS[idx + 1].k)}>${TRAIL_SECTIONS[idx + 1].t} ›</button>` : null}
            </div>
        </div>`;
    }

    // ─── Painel do professor (turma) ────────────────────────────────────────

    // cfg.filtered: o filtro da página (Turma/Ano/Semestre) manda; o seletor próprio some.
    function ClassPanel({ api, gameUrl, filtered, classId: classIdProp, schoolYear, semester }) {
        const [classIdOwn, setClassId] = useState('');
        const classId = filtered ? (classIdProp || '') : classIdOwn;
        const qs = () => {
            const p = [];
            if (classId) p.push('class_id=' + encodeURIComponent(classId));
            if (filtered && !classId && schoolYear) p.push('school_year=' + encodeURIComponent(schoolYear));
            if (filtered && !classId && semester) p.push('semester=' + encodeURIComponent(semester));
            return p.length ? '?' + p.join('&') : '';
        };
        const [state, setState] = useState(null);
        const [error, setError] = useState(null);
        const [student, setStudent] = useState(null);
        const [rec, setRec] = useState({});
        const [turmas, setTurmas] = useState([]);

        useEffect(() => {
            setState(null); setError(null); setStudent(null); setRec({});
            api('turma' + qs()).then(d => { setState(d); if (d.turmas) setTurmas(d.turmas); }).catch(e => setError(e.message));
        }, [classId, schoolYear, semester]);

        const genRec = force => {
            setRec({ loading: true });
            api('recommendation', { json: { class_id: classId || null, scope_class: true, force } }).then(d => setRec({ data: d })).catch(e => setRec({ error: e.message }));
        };

        return html`<div className="gkt">
            <div className="gkt-card" style=${{ display: 'flex', flexWrap: 'wrap', gap: 10, alignItems: 'center' }}>
                ${filtered ? null : html`<label style=${{ margin: 0 }}>Turma</label>
                <select className="form-control input-sm" style=${{ maxWidth: 320 }} value=${classId} onChange=${e => setClassId(e.target.value)}>
                    <option value="">Todas as minhas turmas</option>
                    ${turmas.map(t => html`<option key=${t.id} value=${t.id}>${t.name}${t.school_year ? ` (${t.school_year}${t.semester ? '/' + t.semester : ''})` : ''}</option>`)}
                </select>`}
                ${state ? html`<span className="gkt-muted">${filtered ? 'Visão coletiva · ' : ''}${state.total_alunos} aluno(s)</span>` : null}
            </div>

            ${error ? html`<div className="alert alert-danger">${error}</div>` : null}
            ${!state && !error ? html`<${Loading} />` : null}
            ${state ? html`<${React.Fragment}>
                <div className="gkt-card">
                    <h4><span className="glyphicon glyphicon-map-marker"></span> Mapa coletivo de conhecimento
                        <small>média da turma por conceito</small></h4>
                    <${KnowledgeMap} nodes=${state.mapa} edges=${state.arestas} collective=${true} />
                </div>

                <div className="gkt-row">
                    <div className="gkt-col">
                        <div className="gkt-card">
                            <h4><span className="glyphicon glyphicon-warning-sign"></span> Alertas precoces <small>${state.alertas.length}</small></h4>
                            ${state.alertas.length ? html`<ul className="gkt-list">${state.alertas.slice(0, 20).map((a, i) => html`<li key=${i}>
                                <span className=${'gkt-badge gkt-' + a.gravidade}>${a.gravidade === 'alta' ? 'Alta' : 'Média'}</span>
                                <b style=${{ marginLeft: 6 }}>${a.full_name}</b> <span className="gkt-muted">· ${ALERT[a.tipo] || a.tipo}</span>
                                <div style=${{ fontSize: 13 }}>${a.texto}</div></li>`)}</ul>`
                            : html`<p className="gkt-muted">Nenhum alerta — sem quedas contínuas, erros repetidos ou lacunas estruturais medidas.</p>`}
                        </div>
                    </div>
                    <div className="gkt-col">
                        <div className="gkt-card">
                            <h4><span className="glyphicon glyphicon-filter"></span> Gargalos do currículo</h4>
                            ${state.gargalos.length ? html`<ul className="gkt-list">${state.gargalos.map(g => html`<li key=${g.concept_id}>
                                <div><b>${g.label}</b> <span className="gkt-muted">· nível ${g.level}</span></div>
                                <${Bar} value=${g.media} />
                                <div className="gkt-muted">${g.explicacao}</div></li>`)}</ul>`
                            : html`<p className="gkt-muted">Nenhum conceito com alunos abaixo de 60% (entre os que têm dados).</p>`}
                        </div>
                        <div className="gkt-card">
                            <h4><span className="glyphicon glyphicon-education"></span> Recomendações para a turma <small>Llama</small></h4>
                            <div className="gkt-btn-row"><button className="btn btn-primary btn-sm" disabled=${rec.loading} onClick=${() => genRec(false)}>Gerar recomendações</button>
                                ${rec.data ? html`<button className="btn btn-default btn-sm" onClick=${() => genRec(true)}>Gerar de novo</button>` : null}</div>
                            ${rec.loading ? html`<${Loading} text="O modelo local está a analisar a turma (até 2 minutos)…" />` : null}
                            ${rec.error ? html`<div className="alert alert-warning" style=${{ marginTop: 8 }}>${rec.error}</div>` : null}
                            ${rec.data ? html`<div className="gkt-llm">${rec.data.texto}</div>` : null}
                        </div>
                    </div>
                </div>

                <div className="gkt-card">
                    <h4><span className="glyphicon glyphicon-user"></span> Desempenho individual <small>clique num aluno para ver o mapa dele</small></h4>
                    <div style=${{ overflowX: 'auto' }}><table className="gkt-table">
                        <thead><tr><th>Aluno</th><th>Domínio medido</th><th className="gkt-num">Conceitos medidos</th><th className="gkt-num">Dominados</th><th>Desempenho previsto</th><th className="gkt-num">Respostas</th><th>Alertas</th></tr></thead>
                        <tbody>${state.alunos.map(a => html`<tr key=${a.student_id} className=${'click' + (student === a.student_id ? ' sel' : '')} onClick=${() => setStudent(student === a.student_id ? null : a.student_id)}>
                            <td><b>${a.full_name}</b></td><td style=${{ minWidth: 130 }}><${Bar} value=${a.dominio_medio} /></td>
                            <td className="gkt-num">${a.conceitos_medidos}</td><td className="gkt-num">${a.dominados}</td>
                            <td style=${{ minWidth: 130 }}><${Bar} value=${a.desempenho_previsto} /></td><td className="gkt-num">${a.respostas}</td>
                            <td>${a.alertas ? html`<span className=${'gkt-badge gkt-' + a.gravidade}>${a.alertas}</span>` : html`<span className="gkt-muted">—</span>`}</td>
                        </tr>`)}</tbody></table></div>
                    ${!state.alunos.length ? html`<p className="gkt-muted">Nenhum aluno matriculado.</p>` : null}
                </div>
                ${student ? html`<div className="gkt-card gkt-detail"><h4>Aluno: ${(state.alunos.find(a => a.student_id === student) || {}).full_name}
                    <button className="btn btn-default btn-xs" onClick=${() => setStudent(null)}>Fechar</button></h4>
                    <${StudentPanel} api=${api} studentId=${student} audience="professor" gameUrl=${gameUrl} /></div>` : null}
            </${React.Fragment}>` : null}
        </div>`;
    }

    // ─── API pública ────────────────────────────────────────────────────────

    function Root({ kind, cfg }) {
        const api = useApi(cfg.apiBase);
        if (kind === 'map') return html`<${StudentMap} api=${api} studentId=${cfg.studentId || null} audience=${cfg.audience || 'student'} />`;
        return kind === 'class'
            ? html`<${ClassPanel} api=${api} gameUrl=${cfg.gameUrl} filtered=${!!cfg.filtered} classId=${cfg.classId || ''} schoolYear=${cfg.schoolYear || ''} semester=${cfg.semester || ''} />`
            : html`<${StudentPanel} api=${api} studentId=${cfg.studentId || null} audience=${cfg.audience || 'student'} gameUrl=${cfg.gameUrl} tutorUrl=${cfg.tutorUrl} histUrl=${cfg.histUrl} externalMenu=${!!cfg.externalMenu} />`;
    }

    function mount(el, kind, cfg) {
        const node = typeof el === 'string' ? document.getElementById(el) : el;
        if (!node) return null;
        const root = ReactDOM.createRoot(node);
        root.render(html`<${Root} kind=${kind} cfg=${cfg || {}} />`);
        return root;
    }

    window.GraphKT = {
        mountStudent: (el, cfg) => mount(el, 'student', cfg),
        mountClass: (el, cfg) => mount(el, 'class', cfg),
        /** Mapa do percurso (grafo de rastreamento individual) — grafo-conhecimento.html#historico */
        mountStudentMap: (el, cfg) => mount(el, 'map', cfg),
    };
})();
