/**
 * iFrações – Visualizador D3: Grafo de Conhecimento + Rede Bayesiana
 * LInE - Free Education, Private Data
 * Requer: D3.js v7  →  <script src="https://d3js.org/d3.v7.min.js"></script>
 */

// Caminho relativo (funciona só em páginas na raiz do site, como
// grafo-conhecimento.html) — nas views do CI3 (professor/admin dashboard,
// em .../app/index.php/<role>/dashboard), esse relativo resolvia errado e
// devolvia a página de 404 em HTML em vez de JSON. Prefere a URL absoluta já
// exposta por essas páginas (window.IFR_API.shared ou .api, cada uma usa o
// nome que a própria view define) quando disponível.
const BASE_API = window.IFR_API && window.IFR_API.shared
    ? window.IFR_API.shared + 'api/knowledge_graph'
    : window.IFR_API && window.IFR_API.api
        ? window.IFR_API.api + 'knowledge_graph'
        : './app/index.php/api/knowledge_graph';

// ─── helpers ─────────────────────────────────────────────────────────────────
// CI3 usa um segmento de rota por ação (ex.: .../student_stats) em vez de
// ?action=student-stats; aqui convertemos hífen->underscore e movemos
// "action" da querystring para o caminho, sem mudar os call-sites abaixo.
function apiFetch(params) {
    const p = Object.assign({}, params);
    const action = (p.action || 'graph').replace(/-/g, '_');
    delete p.action;
    const qs = new URLSearchParams(p).toString();
    const url = qs ? `${BASE_API}/${action}?${qs}` : `${BASE_API}/${action}`;
    return fetch(url, { credentials: 'include' }).then(r => r.json());
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
}

function showStatus(id, msg, type) {
    const el = document.getElementById(id);
    if (el) el.innerHTML = `<div class="alert alert-${type || 'info'}" style="margin:20px">${escapeHtml(msg)}</div>`;
}

// ─── Grafo de Conhecimento (força dirigida) ───────────────────────────────────
// masteryStats (opcional): array de bkt/student ou bkt/class[].concepts, cada
// item com concept_id + p_know (aluno) ou avg_p_know (turma/sistema). Quando
// presente, um toggle "Erros" / "Domínio (BKT)" aparece na legenda.
// errorNodes/errorEdges (opcionais): erros do aluno (nós Erro) ligados ao
// conceito de origem (ORIGEM_EM no Neo4j) — só populados no caminho Neo4j
// (js/neo4j-tutor.js); o caminho MySQL mais antigo continua chamando sem
// esses dois últimos parâmetros, então o default [] preserva o comportamento
// de sempre para ele.
// graphKt (opcional): regras do Graph KT por conceito, calculadas no servidor
// (GraphKt_service::concept_rules) — {validado, conceitos: {id: {nao_atendido,
// a_verificar, dominio, estimativa, ...}}}. Quando presente, o anel laranja de
// "pré-requisito não dominado" segue o Graph KT: só pré-requisito com lacuna
// COMPROVADA (domínio medido < 60%, ou estimativa validada < 40%); pré-requisito
// sem dados fica "a verificar" (sem anel). As cores do mapa não mudam.
window.renderKnowledgeGraph = function(containerId, nodes, edges, studentStats, masteryStats, errorNodes, errorEdges, graphKt) {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.innerHTML = '';
    errorNodes = errorNodes || [];
    errorEdges = errorEdges || [];
    const gktRules = (graphKt && graphKt.conceitos) ? graphKt.conceitos : null;
    const pctTxt = v => (v === null || v === undefined) ? '—' : Math.round(v * 100) + '%';
    const t = window.i18n ? window.i18n.t : (key => key);

    // tooltip customizado ao passar o mouse — mais confiável e visível que o
    // <title> nativo do SVG (que em muitos navegadores demora ~1s pra aparecer
    // e não é estilizável). Identifica explicitamente o tipo do nó (Conceito,
    // Pré-requisito ou Erro cometido), que é o que foi pedido.
    if (getComputedStyle(container).position === 'static') container.style.position = 'relative';
    const tooltip = document.createElement('div');
    tooltip.className = 'kg-hover-tooltip';
    tooltip.style.cssText = 'position:absolute;display:none;pointer-events:none;z-index:1000;' +
        'background:#212121;color:#fff;font-size:12px;padding:6px 10px;border-radius:4px;' +
        'box-shadow:0 2px 6px rgba(0,0,0,0.3);max-width:220px;white-space:normal';
    container.appendChild(tooltip);
    function showTooltip(evt, html) {
        tooltip.innerHTML = html;
        tooltip.style.display = 'block';
        moveTooltip(evt);
    }
    function moveTooltip(evt) {
        const rect = container.getBoundingClientRect();
        tooltip.style.left = (evt.clientX - rect.left + 14) + 'px';
        tooltip.style.top = (evt.clientY - rect.top + 14) + 'px';
    }
    function hideTooltip() { tooltip.style.display = 'none'; }

    const W = container.clientWidth  || 760;
    const H = container.clientHeight || 560;

    // mapa de stats por id
    const statMap = {};
    if (studentStats) studentStats.forEach(n => { statMap[n.id] = n; });

    const masteryMap = {};
    const masteredMap = {}; // só populado quando o dado vem do Neo4j (tem campo `mastered`)
    let hasMasteredFlag = false;
    if (masteryStats) masteryStats.forEach(n => {
        const pKnow = n.p_know !== undefined ? n.p_know : n.avg_p_know;
        if (pKnow !== null && pKnow !== undefined) masteryMap[n.concept_id ?? n.id] = parseFloat(pKnow);
        if (n.mastered !== undefined) {
            hasMasteredFlag = true;
            masteredMap[n.concept_id ?? n.id] = !!n.mastered;
        }
    });
    const hasMastery = Object.keys(masteryMap).length > 0;

    // conceitos que são pré-requisito de algum outro (alvo de uma aresta
    // DEPENDE_DE) e que este aluno ainda não domina — usado para destacar no
    // grafo e para popular o painel de detalhes ao clicar num nó.
    const prerequisiteOf = {}; // conceito pré-requisito -> [conceitos que dependem dele]
    edges.forEach(e => {
        const targetId = (e.target && e.target.id !== undefined) ? e.target.id : e.target;
        const sourceId = (e.source && e.source.id !== undefined) ? e.source.id : e.source;
        if (!prerequisiteOf[targetId]) prerequisiteOf[targetId] = [];
        prerequisiteOf[targetId].push(sourceId);
    });
    const unmetPrereqIds = new Set();
    const verifyPrereqIds = new Set(); // Graph KT: pré-requisito sem evidência — "a verificar", não lacuna
    if (gktRules) {
        Object.keys(prerequisiteOf).forEach(id => {
            const r = gktRules[String(id)];
            if (!r) return;
            if (r.nao_atendido) unmetPrereqIds.add(id);
            else if (r.a_verificar) verifyPrereqIds.add(id);
        });
    } else if (hasMasteredFlag) {
        // Sem as regras do Graph KT (servidor antigo): comportamento anterior.
        Object.keys(prerequisiteOf).forEach(id => {
            if (masteredMap[id] !== true) unmetPrereqIds.add(id);
        });
    }
    /** Linha de domínio para tooltip/painel, separando medido de indício (regra do Graph KT). */
    function gktLine(id) {
        const r = gktRules && gktRules[String(id)];
        if (!r) return '';
        if (r.dominio !== null && r.dominio !== undefined) return `${t('graph.gkt_measured')}: ${pctTxt(r.dominio)}`;
        if (r.estimativa !== null && r.estimativa !== undefined) return `${t('graph.gkt_estimate')}: ~${pctTxt(r.estimativa)}`;
        return t('graph.gkt_no_data');
    }

    let viewMode = 'errors'; // 'errors' | 'bkt'

    if (hasMastery) {
        const toolbar = document.createElement('div');
        toolbar.style.cssText = 'margin-bottom:6px';
        toolbar.innerHTML = `
            <button type="button" class="btn btn-xs btn-default kg-mode-btn" data-mode="errors" style="font-weight:bold">${t('graph.mode_errors')}</button>
            <button type="button" class="btn btn-xs btn-default kg-mode-btn" data-mode="bkt">${t('graph.mode_mastery')}</button>`;
        container.appendChild(toolbar);
        toolbar.querySelectorAll('.kg-mode-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                viewMode = btn.dataset.mode;
                toolbar.querySelectorAll('.kg-mode-btn').forEach(b => b.style.fontWeight = (b === btn ? 'bold' : 'normal'));
                redraw();
                updateLegend();
            });
        });
    }

    const typeColor = {
        'básico': '#4caf50', 'basico': '#4caf50',
        'intermediário': '#2196f3', 'intermediario': '#2196f3',
        'avançado': '#9c27b0', 'avancado': '#9c27b0',
    };
    function nodeColor(d) {
        if (viewMode === 'bkt' && masteryMap[d.id] !== undefined) {
            const p = masteryMap[d.id]; // 0 (nada dominado) -> 1 (dominado)
            return `rgb(${Math.round(220*(1-p))},${Math.round(170*p)},60)`;
        }
        const s = statMap[d.id];
        if (viewMode === 'errors' && s && s.error_rate !== null && s.total > 0) {
            const r = s.error_rate / 100;
            return `rgb(${Math.round(220*r)},${Math.round(170*(1-r))},60)`;
        }
        return typeColor[(d.concept_type||'').toLowerCase()] || '#607d8b';
    }
    function ringFraction(d) {
        if (viewMode === 'bkt') {
            const p = masteryMap[d.id];
            return (p !== undefined) ? p : null; // anel cheio = domínio alto
        }
        const s = statMap[d.id];
        return (s && s.total > 0 && s.error_rate > 0) ? s.error_rate / 100 : null;
    }

    const svg = d3.select(`#${containerId}`)
        .append('svg').attr('width', W).attr('height', H)
        .call(d3.zoom().scaleExtent([0.25, 3]).on('zoom', e => g.attr('transform', e.transform)));

    svg.append('defs').append('marker')
        .attr('id', 'arrow-kg').attr('viewBox', '0 -5 10 10')
        .attr('refX', 24).attr('refY', 0)
        .attr('markerWidth', 6).attr('markerHeight', 6).attr('orient', 'auto')
        .append('path').attr('d', 'M0,-5L10,0L0,5').attr('fill', '#aaa');

    const g = svg.append('g');

    // funde conceitos+erros numa simulação só, marcando o tipo de cada nó/
    // aresta para estilizar diferente sem duplicar a lógica de força/drag/zoom.
    const allNodes = nodes.concat(errorNodes.map(n => Object.assign({node_type: 'erro'}, n)));
    const allEdges = edges.map(e => Object.assign({edge_type: 'prerequisito'}, e))
        .concat(errorEdges.map(e => Object.assign({edge_type: 'origem_em'}, e)));

    const sim = d3.forceSimulation(allNodes)
        .force('link',      d3.forceLink(allEdges).id(d => d.id).distance(d => d.edge_type === 'origem_em' ? 70 : 120))
        .force('charge',    d3.forceManyBody().strength(-350))
        .force('center',    d3.forceCenter(W / 2, H / 2))
        .force('collision', d3.forceCollide(d => d.node_type === 'erro' ? 26 : 42));

    const idToLabel = {};
    allNodes.forEach(n => { idToLabel[n.id] = n.label; });

    const link = g.append('g').selectAll('line').data(allEdges).enter().append('line')
        .attr('stroke', d => d.edge_type === 'origem_em' ? '#e53935' : ((d.weight ?? 1) > 0.7 ? '#1565c0' : '#90a4ae'))
        .attr('stroke-width', d => d.edge_type === 'origem_em' ? 1.5 : Math.max(1, (d.weight ?? 0.5) * 3))
        .attr('stroke-dasharray', d => d.edge_type === 'origem_em' ? '4,3' : null)
        .attr('stroke-opacity', 0.65)
        .attr('marker-end', 'url(#arrow-kg)');
    // título (tooltip nativo do navegador ao passar o mouse) explicando cada
    // aresta em palavras — a cor/tracejado sozinhos não deixam claro o
    // significado, então isto reforça "conceito X é pré-requisito de Y" /
    // "erro Z tem origem no conceito W" sem poluir o desenho com texto fixo.
    link.append('title').text(d => {
        const sourceId = (d.source && d.source.id !== undefined) ? d.source.id : d.source;
        const targetId = (d.target && d.target.id !== undefined) ? d.target.id : d.target;
        return d.edge_type === 'origem_em'
            ? t('graph.tooltip_error_origin').replace('{concept}', idToLabel[targetId] || targetId)
            : t('graph.tooltip_prerequisite_of').replace('{a}', idToLabel[targetId] || targetId).replace('{b}', idToLabel[sourceId] || sourceId);
    });

    const nodeG = g.append('g').selectAll('g').data(allNodes).enter().append('g')
        .attr('class', d => d.node_type === 'erro' ? 'kg-node kg-node-erro' : 'kg-node')
        .call(d3.drag()
            .on('start', (e, d) => { if (!e.active) sim.alphaTarget(0.3).restart(); d.fx = d.x; d.fy = d.y; })
            .on('drag',  (e, d) => { d.fx = e.x; d.fy = e.y; })
            .on('end',   (e, d) => { if (!e.active) sim.alphaTarget(0); d.fx = null; d.fy = null; }))
        .on('click', (e, d) => {
            if (d.node_type === 'erro') { showErrorPanel(d); return; }
            e.stopPropagation();
            setFocus(focusId === String(d.id) ? null : d.id);
            showNodePanel(d, statMap[d.id], edges, allNodes, masteredMap, hasMasteredFlag, gktRules);
        })
        .on('mouseenter', (e, d) => {
            const tipo = d.node_type === 'erro'
                ? t('graph.type_error_committed')
                : (unmetPrereqIds.has(d.id) ? t('graph.type_prerequisite_not_mastered')
                   : (verifyPrereqIds.has(d.id) ? t('graph.type_prerequisite_to_verify') : t('graph.type_concept')));
            const extra = d.node_type === 'erro' ? '' : gktLine(d.id);
            showTooltip(e, `<b>${tipo}</b><br>${escapeHtml(d.label || '')}${extra ? '<br><span style="opacity:.85">' + escapeHtml(extra) + '</span>' : ''}`);
        })
        .on('mousemove', moveTooltip)
        .on('mouseleave', hideTooltip);

    const conceptNodeG = nodeG.filter(d => d.node_type !== 'erro');
    const erroNodeG = nodeG.filter(d => d.node_type === 'erro');

    // anel (taxa de erro ou domínio BKT, conforme viewMode)
    const ringCircum = 2 * Math.PI * 23;
    conceptNodeG.append('circle')
        .attr('class', 'kg-ring')
        .attr('r', 23).attr('fill', 'none').attr('stroke-width', 4)
        .attr('stroke-linecap', 'round').attr('transform', 'rotate(-90)');

    // anel tracejado extra: pré-requisito ainda não dominado por este aluno
    conceptNodeG.filter(d => unmetPrereqIds.has(d.id))
        .append('circle')
        .attr('r', 27).attr('fill', 'none')
        .attr('stroke', '#fb8c00').attr('stroke-width', 2).attr('stroke-dasharray', '3,3');

    // círculo principal
    conceptNodeG.append('circle').attr('class', 'kg-fill').attr('r', 18)
        .attr('fill', nodeColor).attr('stroke', '#fff').attr('stroke-width', 2);

    // nó de erro: losango vermelho, menor, tamanho conforme ocorrências
    erroNodeG.append('rect')
        .attr('width', d => 14 + Math.min(10, (d.ocorrencias || 1) * 2))
        .attr('height', d => 14 + Math.min(10, (d.ocorrencias || 1) * 2))
        .attr('x', d => -(14 + Math.min(10, (d.ocorrencias || 1) * 2)) / 2)
        .attr('y', d => -(14 + Math.min(10, (d.ocorrencias || 1) * 2)) / 2)
        .attr('transform', 'rotate(45)')
        .attr('fill', '#e53935').attr('stroke', '#fff').attr('stroke-width', 1.5);

    function redraw() {
        conceptNodeG.select('circle.kg-fill').attr('fill', nodeColor);
        conceptNodeG.select('circle.kg-ring').each(function(d) {
            const frac = ringFraction(d);
            const sel = d3.select(this);
            if (frac === null) { sel.attr('stroke', 'none'); return; }
            sel.attr('stroke', viewMode === 'bkt' ? '#2e7d32' : '#e53935')
               .attr('stroke-dasharray', `${ringCircum * frac} ${ringCircum}`);
        });
    }
    redraw();

    // nível (só conceitos)
    conceptNodeG.append('text').attr('text-anchor', 'middle').attr('dy', '0.35em')
        .attr('fill', '#fff').attr('font-size', '10px').attr('pointer-events', 'none')
        .text(d => d.level ?? '');

    // rótulo do TIPO do nó, sempre visível acima do nó — cor/forma sozinhas
    // exigem conhecer a legenda de cor; isto deixa "Conceito" / "Pré-requisito"
    // / "Erro" explícitos em cada nó, que é exatamente o que foi pedido.
    conceptNodeG.append('text')
        .attr('y', -32).attr('text-anchor', 'middle')
        .attr('fill', d => unmetPrereqIds.has(d.id) ? '#e65100' : '#607d8b')
        .attr('font-size', '9px').attr('font-weight', 'bold').attr('letter-spacing', '0.3px')
        .attr('pointer-events', 'none')
        .text(d => (unmetPrereqIds.has(d.id) ? t('graph.type_prerequisite') : t('graph.type_concept')).toUpperCase());

    erroNodeG.append('text')
        .attr('y', d => -(14 + Math.min(10, (d.ocorrencias || 1) * 2)) / 2 - 6)
        .attr('text-anchor', 'middle')
        .attr('fill', '#c62828').attr('font-size', '9px').attr('font-weight', 'bold')
        .attr('letter-spacing', '0.3px').attr('pointer-events', 'none')
        .text(t('graph.type_error').toUpperCase());

    // label com o nome (conceitos e erros)
    nodeG.append('text').attr('y', d => d.node_type === 'erro' ? 24 : 30).attr('text-anchor', 'middle')
        .attr('fill', d => d.node_type === 'erro' ? '#c62828' : '#333')
        .attr('font-size', d => d.node_type === 'erro' ? '10px' : '11px').attr('pointer-events', 'none')
        .each(function(d) {
            const el = d3.select(this);
            (d.label || '').split(' ').forEach((w, i) =>
                el.append('tspan').attr('x', 0).attr('dy', i === 0 ? 0 : '1.1em').text(w));
        });

    // ── Foco: conceito clicado + todos os pré-requisitos que vêm antes dele ──
    // aresta: source = pré-requisito (dependencyConceptId), target = conceito que depende dele. Ids como texto.
    const eid = v => String((v && v.id !== undefined) ? v.id : v);
    const preOf = {};
    edges.forEach(e => { const s = eid(e.source), tg = eid(e.target); (preOf[tg] = preOf[tg] || []).push(s); });
    const conceptById = {};
    nodes.forEach(n => { conceptById[String(n.id)] = n; });
    function chainOf(id) {
        id = String(id);
        const seen = new Set([id]), stack = [id];
        while (stack.length) { (preOf[stack.pop()] || []).forEach(p => { if (!seen.has(p)) { seen.add(p); stack.push(p); } }); }
        return seen;
    }
    let focusId = null;
    function setFocus(id) {
        focusId = (id === null || id === undefined) ? null : String(id);
        id = focusId;
        if (id === null) {
            nodeG.style('opacity', 1); link.style('opacity', null);
        } else {
            const keep = chainOf(id);
            const originOf = d => { const x = errorEdges.find(k => eid(k.source) === String(d.id)); return x ? eid(x.target) : null; };
            nodeG.style('opacity', d => (d.node_type === 'erro' ? originOf(d) === id : keep.has(String(d.id))) ? 1 : 0.07);
            link.style('opacity', d => d.edge_type === 'origem_em'
                ? (eid(d.target) === id ? 0.9 : 0.04)
                : (keep.has(eid(d.source)) && keep.has(eid(d.target)) ? 1 : 0.04));
        }
        renderOrder();
    }
    // Lista «Ordem de aprendizagem»: o que aprender antes, conceito a conceito (clicável)
    function renderOrder() {
        const box = document.getElementById('kg-learning-order');
        if (!box) return;
        const esc = s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
        const keep = focusId != null ? chainOf(focusId) : null;
        const list = nodes.slice().sort((a, b) => (a.level - b.level) || (Number(a.id) - Number(b.id)))
            .filter(n => !keep || keep.has(String(n.id)));
        const chipState = id => {
            const r = gktRules && gktRules[String(id)];
            if (r && r.nao_atendido) return 'gap';
            if (r && r.a_verificar) return 'check';
            if (r && r.dominio != null && r.dominio >= 0.6) return 'ok';
            return 'none';
        };
        box.innerHTML = `
            <div class="kg-order-head"><b>Ordem de aprendizagem</b>
                <span>${keep ? 'Mostrando «' + esc(conceptById[focusId].label) + '» e o que precisa aprender antes. ' : 'Clique num conceito ou pré-requisito para ver só o que se relaciona com ele. '}
                ${keep ? '<button type="button" class="btn btn-default btn-xs" data-kg-clear="1">Ver todos ✕</button>' : ''}</span></div>
            <ol class="kg-order-list">${list.map(n => {
                const pre = (preOf[String(n.id)] || []).map(p => conceptById[p]).filter(Boolean);
                return `<li class="${String(n.id) === focusId ? 'sel' : ''}">
                    <button type="button" class="kg-order-c" data-kg-id="${n.id}" aria-pressed="${String(n.id) === focusId}">
                        <i>${n.level ?? ''}</i>${esc(n.label)}</button>
                    <span class="kg-order-pre">${pre.length
                        ? 'antes: ' + pre.map(p => `<button type="button" class="kg-chip ${chipState(p.id)}" data-kg-id="${p.id}">${esc(p.label)}</button>`).join('')
                        : '<em>ponto de partida</em>'}</span></li>`;
            }).join('')}</ol>`;
        box.querySelectorAll('[data-kg-id]').forEach(b => b.addEventListener('click', () => {
            const id = b.getAttribute('data-kg-id');
            const n = conceptById[id];
            const was = focusId === id;
            setFocus(was ? null : id);
            if (n && !was) showNodePanel(n, statMap[id], edges, allNodes, masteredMap, hasMasteredFlag, gktRules);
        }));
        const clr = box.querySelector('[data-kg-clear]');
        if (clr) clr.addEventListener('click', () => setFocus(null));
    }
    svg.on('click', () => { if (focusId !== null) setFocus(null); });
    renderOrder();

    sim.on('tick', () => {
        link.attr('x1', d => d.source.x).attr('y1', d => d.source.y)
            .attr('x2', d => d.target.x).attr('y2', d => d.target.y);
        nodeG.attr('transform', d => `translate(${d.x},${d.y})`);
    });

    // legenda
    const leg = svg.append('g').attr('transform', 'translate(10,10)');
    function updateLegend() {
        leg.selectAll('*').remove();
        const items = viewMode === 'bkt'
            ? [{l:t('graph.legend_basic'), c:'#4caf50'}, {l:t('graph.legend_intermediate'), c:'#2196f3'}, {l:t('graph.legend_advanced'), c:'#9c27b0'}, {l:t('graph.legend_high_mastery'), c:'#2e7d32'}]
            : [{l:t('graph.legend_basic'), c:'#4caf50'}, {l:t('graph.legend_intermediate'), c:'#2196f3'}, {l:t('graph.legend_advanced'), c:'#9c27b0'}, {l:t('graph.legend_high_errors'), c:'#e53935'}];
        items.forEach(({l,c}, i) => {
            const r = leg.append('g').attr('transform', `translate(0,${i*20})`);
            r.append('circle').attr('r', 7).attr('cx', 7).attr('cy', 7).attr('fill', c);
            r.append('text').attr('x', 18).attr('y', 12).attr('font-size', '11px').attr('fill', '#444').text(l);
        });
        let nextY = items.length * 20;
        if (hasMasteredFlag || gktRules) {
            const r1 = leg.append('g').attr('transform', `translate(0,${nextY})`);
            r1.append('line').attr('x1', 0).attr('y1', 7).attr('x2', 14).attr('y2', 7)
                .attr('stroke', '#1565c0').attr('stroke-width', 2);
            r1.append('text').attr('x', 18).attr('y', 12).attr('font-size', '11px').attr('fill', '#444').text(t('graph.legend_prerequisite_edge'));
            nextY += 20;
            const r2 = leg.append('g').attr('transform', `translate(0,${nextY})`);
            r2.append('circle').attr('r', 8).attr('cx', 7).attr('cy', 7).attr('fill', 'none')
                .attr('stroke', '#fb8c00').attr('stroke-width', 2).attr('stroke-dasharray', '3,3');
            r2.append('text').attr('x', 18).attr('y', 12).attr('font-size', '11px').attr('fill', '#444')
                .text(t(gktRules ? 'graph.legend_unmet_prerequisite_ring_gkt' : 'graph.legend_unmet_prerequisite_ring'));
            nextY += 20;
        }
        if (errorNodes.length > 0) {
            const r3 = leg.append('g').attr('transform', `translate(0,${nextY})`);
            r3.append('rect').attr('width', 10).attr('height', 10).attr('x', 2).attr('y', 2)
                .attr('transform', 'rotate(45 7 7)').attr('fill', '#e53935');
            r3.append('text').attr('x', 18).attr('y', 12).attr('font-size', '11px').attr('fill', '#444').text(t('graph.legend_error_committed'));
            nextY += 20;
        }
        leg.append('text').attr('x', 0).attr('y', -4).attr('font-size', '10px').attr('fill', '#888')
           .text(t('graph.legend_click_hint'));
    }
    updateLegend();
};

// ─── painel de info do nó ─────────────────────────────────────────────────────
// edges/allNodes/masteredMap/hasMasteredFlag (opcionais): só presentes no
// caminho Neo4j — permitem listar os pré-requisitos DIRETOS deste conceito
// que o aluno ainda não domina (é isso que aluno/professor precisam ver).
function showNodePanel(node, stats, edges, allNodes, masteredMap, hasMasteredFlag, gktRules) {
    const panel = document.getElementById('node-info-panel');
    if (!panel) return;
    const t = window.i18n ? window.i18n.t : (key => key);
    const errRate = stats && stats.total > 0 ? `${stats.error_rate}%` : '—';
    const pctTxt = v => (v === null || v === undefined) ? '—' : Math.round(v * 100) + '%';

    let prereqHtml = '';
    if (gktRules && edges) {
        // Regras do Graph KT: separa lacuna comprovada de pré-requisito ainda sem dados.
        const labelById = {};
        (allNodes || []).forEach(n => { labelById[n.id] = n.label; });
        const pre = edges
            .filter(e => ((e.source && e.source.id !== undefined) ? e.source.id : e.source) === node.id)
            .map(e => (e.target && e.target.id !== undefined) ? e.target.id : e.target);
        const unmet = pre.filter(id => gktRules[String(id)] && gktRules[String(id)].nao_atendido);
        const verify = pre.filter(id => gktRules[String(id)] && gktRules[String(id)].a_verificar);
        const valTxt = id => {
            const r = gktRules[String(id)] || {};
            return r.dominio !== null && r.dominio !== undefined ? pctTxt(r.dominio)
                 : (r.estimativa !== null && r.estimativa !== undefined ? '~' + pctTxt(r.estimativa) + ' (' + t('graph.gkt_estimate_short') + ')' : t('graph.gkt_no_data'));
        };
        const list = ids => '<ul style="padding-left:18px;margin:4px 0">' +
            ids.map(id => `<li>${escapeHtml(labelById[id] || ('#' + id))} <small style="color:#78909c">${escapeHtml(valTxt(id))}</small></li>`).join('') + '</ul>';
        const own = gktRules[String(node.id)];
        prereqHtml = `
            <hr style="margin:8px 0">
            ${own ? `<p><b>${t('graph.gkt_mastery_label')}</b> ${escapeHtml(own.dominio !== null && own.dominio !== undefined
                ? t('graph.gkt_measured') + ': ' + pctTxt(own.dominio)
                : (own.estimativa !== null && own.estimativa !== undefined ? t('graph.gkt_estimate') + ': ~' + pctTxt(own.estimativa) : t('graph.gkt_no_data')))}</p>` : ''}
            <p><b>${t('graph.panel_unmet_prereqs_label')}</b></p>
            ${unmet.length === 0 ? `<p style="color:#2e7d32">${t('graph.gkt_no_proven_gap')}</p>` : list(unmet)}
            ${verify.length ? `<p style="margin-top:6px"><b>${t('graph.gkt_to_verify_label')}</b></p>${list(verify)}` : ''}`;
    } else if (hasMasteredFlag && edges) {
        const labelById = {};
        (allNodes || []).forEach(n => { labelById[n.id] = n.label; });
        const unmet = edges
            .filter(e => {
                const sourceId = (e.source && e.source.id !== undefined) ? e.source.id : e.source;
                return sourceId === node.id;
            })
            .map(e => (e.target && e.target.id !== undefined) ? e.target.id : e.target)
            .filter(preId => masteredMap[preId] !== true);
        prereqHtml = `
            <hr style="margin:8px 0">
            <p><b>${t('graph.panel_unmet_prereqs_label')}</b></p>
            ${unmet.length === 0
                ? `<p style="color:#2e7d32">${t('graph.panel_all_prereqs_mastered')}</p>`
                : '<ul style="padding-left:18px;margin:4px 0">' +
                  unmet.map(id => `<li>${escapeHtml(labelById[id] || ('#' + id))}</li>`).join('') + '</ul>'}`;
    }

    panel.style.display = 'block';
    panel.innerHTML = `
        <div class="panel panel-default" style="margin:0">
            <div class="panel-heading" style="background:#37474f;color:#fff">
                <strong>${escapeHtml(node.label)}</strong>
                <span class="badge" style="background:#90a4ae;float:right">${t('graph.panel_level_label')} ${node.level ?? '—'}</span>
            </div>
            <div class="panel-body" style="font-size:13px;padding:12px">
                <p><b>${t('graph.panel_type_label')}</b> ${escapeHtml(node.concept_type || '—')}</p>
                <p>${node.description ? escapeHtml(node.description) : `<em>${t('graph.panel_no_description')}</em>`}</p>
                <hr style="margin:8px 0">
                <p><b>${t('graph.panel_performance_label')}</b></p>
                <p>
                  <span class="badge" style="background:#43a047">&#10003; ${stats ? stats.hits : '—'} ${t('graph.panel_hits_suffix')}</span>
                  &nbsp;
                  <span class="badge" style="background:#e53935">&#10007; ${stats ? stats.errors : '—'} ${t('graph.panel_errors_suffix')}</span>
                  &nbsp; ${t('graph.panel_error_rate_label')} <b>${errRate}</b>
                </p>
                ${prereqHtml}
                <hr style="margin:8px 0">
                <p><b>Materiais que explicam este conceito</b></p>
                <div id="node-materials" style="font-size:12.5px"><em style="color:#78909c">carregando…</em></div>
            </div>
        </div>`;
    loadNodeMaterials(node.id);
}

// Camada "Materiais" do grafo: materiais didáticos/páginas ligados ao conceito pelo RAG (api/knowledge_graph/materials).
const MATERIAL_TYPE_LABEL = { definition: 'definição', worked_example: 'exemplo', exercise: 'exercício', rule: 'regra', figure: 'figura', text: 'texto' };
function loadNodeMaterials(conceptId) {
    fetch('./app/index.php/api/knowledge_graph/materials?concept_id=' + encodeURIComponent(conceptId), { credentials: 'include' })
        .then(r => r.json())
        .then(resp => {
            const box = document.getElementById('node-materials');
            if (!box) return;
            const list = (resp && resp.success && resp.data.materials) || [];
            if (!list.length) { box.innerHTML = '<em style="color:#78909c">Nenhum material indexado menciona este conceito ainda.</em>'; return; }
            box.innerHTML = list.map(m => '<div style="margin-bottom:6px"><a href="' + escapeHtml(m.url) + '" target="_blank" rel="noopener"><b>' + escapeHtml(m.title) + '</b></a>' +
                ' <small style="color:#78909c">(' + escapeHtml((m.language || '').toUpperCase()) + ', ' + m.chunks + ' trecho(s))</small><br>' +
                m.pages.map(p => '<a href="' + escapeHtml(p.url) + '" target="_blank" rel="noopener" class="label label-default" style="margin-right:4px;display:inline-block" title="' +
                    escapeHtml(MATERIAL_TYPE_LABEL[p.type] || p.type) + '">p. ' + p.n + ' · ' + escapeHtml(MATERIAL_TYPE_LABEL[p.type] || p.type) + '</a>').join('') + '</div>').join('');
        })
        .catch(() => { const box = document.getElementById('node-materials'); if (box) box.innerHTML = ''; });
}

// painel de um nó de Erro (categoria/descrição/ocorrências) — dados vêm
// prontos de Neo4jKnowledgeGraph_service::getGraphForVisualization().
function showErrorPanel(node) {
    const panel = document.getElementById('node-info-panel');
    if (!panel) return;
    const t = window.i18n ? window.i18n.t : (key => key);
    panel.style.display = 'block';
    panel.innerHTML = `
        <div class="panel panel-default" style="margin:0">
            <div class="panel-heading" style="background:#c62828;color:#fff">
                <strong>${escapeHtml(node.label || t('graph.type_error'))}</strong>
            </div>
            <div class="panel-body" style="font-size:13px;padding:12px">
                <p><b>${t('graph.panel_category_label')}</b> ${escapeHtml(node.categoria || '—')}</p>
                <p>${node.descricao ? escapeHtml(node.descricao) : `<em>${t('graph.panel_no_description')}</em>`}</p>
                <hr style="margin:8px 0">
                <p><span class="badge" style="background:#e53935">${node.ocorrencias || 1}x</span>
                   &nbsp; ${node.students_affected !== undefined
                        ? `${t('graph.panel_students_affected_label')} <b>${node.students_affected}</b>`
                        : `${t('graph.panel_last_occurrence_label')} <b>${node.ultima_vez ? escapeHtml(String(node.ultima_vez)) : '—'}</b>`}</p>
            </div>
        </div>`;
}

// ─── Gráfico de barras de erros do aluno ─────────────────────────────────────
window.renderErrorBars = function(containerId, nodes) {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.innerHTML = '';

    const withData = nodes.filter(n => n.total > 0);
    if (withData.length === 0) {
        container.innerHTML = '<div class="alert alert-success" style="margin:20px">Nenhum erro registrado ainda. Continue jogando!</div>';
        return;
    }
    withData.sort((a, b) => b.error_rate - a.error_rate);

    const margin = {top:10, right:20, bottom:50, left:160};
    const W = (container.clientWidth || 700) - margin.left - margin.right;
    const H = Math.max(180, withData.length * 38);

    const svg = d3.select(`#${containerId}`)
        .append('svg')
        .attr('width', W + margin.left + margin.right)
        .attr('height', H + margin.top + margin.bottom)
        .append('g')
        .attr('transform', `translate(${margin.left},${margin.top})`);

    const x = d3.scaleLinear().domain([0, 100]).range([0, W]);
    const y = d3.scaleBand().domain(withData.map(d => d.label)).range([0, H]).padding(0.25);

    svg.append('g').call(d3.axisLeft(y).tickSize(0)).select('.domain').remove();
    svg.append('g').attr('transform', `translate(0,${H})`)
       .call(d3.axisBottom(x).tickFormat(d => d + '%').ticks(5));

    // fundo: acertos
    svg.selectAll('.bar-hit').data(withData).enter().append('rect')
        .attr('x', 0).attr('y', d => y(d.label))
        .attr('width', d => x(100 - (d.error_rate || 0))).attr('height', y.bandwidth())
        .attr('fill', '#a5d6a7').attr('opacity', 0.75);

    // frente: erros
    svg.selectAll('.bar-err').data(withData).enter().append('rect')
        .attr('x', 0).attr('y', d => y(d.label))
        .attr('width', d => x(d.error_rate || 0)).attr('height', y.bandwidth())
        .attr('fill', '#ef9a9a').attr('opacity', 0.9);

    // valores
    svg.selectAll('.bar-lbl').data(withData).enter().append('text')
        .attr('x', d => x(d.error_rate || 0) + 5)
        .attr('y', d => y(d.label) + y.bandwidth() / 2 + 4)
        .attr('font-size', '11px').attr('fill', '#333')
        .text(d => `${d.error_rate}% (${d.errors}/${d.total})`);

    // título
    svg.append('text').attr('x', W / 2).attr('y', -2)
       .attr('text-anchor', 'middle').attr('font-size', '12px').attr('fill', '#555')
       .text('Taxa de erro por conceito (%)');
};

// ─── Rede Bayesiana (DAG dirigido) ───────────────────────────────────────────
window.renderBayesianNetwork = function(containerId, edges) {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.innerHTML = '';
    const t = window.i18n ? window.i18n.t : (key => key);

    if (!edges || edges.length === 0) {
        container.innerHTML = `<div class="alert alert-info" style="margin:20px">${t('graph.bayes_no_data')}</div>`;
        return;
    }

    // mesmo tooltip customizado de renderKnowledgeGraph — identifica o tipo
    // do nó (aqui, sempre Conceito) e explica a aresta de probabilidade
    // condicional ao passar o mouse.
    if (getComputedStyle(container).position === 'static') container.style.position = 'relative';
    const tooltip = document.createElement('div');
    tooltip.className = 'kg-hover-tooltip';
    tooltip.style.cssText = 'position:absolute;display:none;pointer-events:none;z-index:1000;' +
        'background:#212121;color:#fff;font-size:12px;padding:6px 10px;border-radius:4px;' +
        'box-shadow:0 2px 6px rgba(0,0,0,0.3);max-width:220px;white-space:normal';
    container.appendChild(tooltip);
    function showTooltip(evt, html) {
        tooltip.innerHTML = html;
        tooltip.style.display = 'block';
        moveTooltip(evt);
    }
    function moveTooltip(evt) {
        const rect = container.getBoundingClientRect();
        tooltip.style.left = (evt.clientX - rect.left + 14) + 'px';
        tooltip.style.top = (evt.clientY - rect.top + 14) + 'px';
    }
    function hideTooltip() { tooltip.style.display = 'none'; }

    const W = container.clientWidth  || 760;
    const H = container.clientHeight || 500;

    const nodeSet = {};
    edges.forEach(e => {
        if (e.concept_id != null && e.concept_label)
            nodeSet[e.concept_id] = {id: String(e.concept_id), label: e.concept_label};
        if (e.dependency_concept_id != null && e.dependency_label)
            nodeSet[e.dependency_concept_id] = {id: String(e.dependency_concept_id), label: e.dependency_label};
    });
    const nodes = Object.values(nodeSet);

    const links = edges
        .filter(e => e.dependency_concept_id != null)
        .map(e => ({
            source: String(e.dependency_concept_id),
            target: String(e.concept_id),
            prob:   parseFloat(e.conditional_probability) || 0,
            n:      parseInt(e.sample_size)               || 0,
        }));

    const colorScale = d3.scaleLinear().domain([0, 0.5, 1])
        .range(['#e53935', '#fbc02d', '#43a047']);

    const svg = d3.select(`#${containerId}`)
        .append('svg').attr('width', W).attr('height', H)
        .call(d3.zoom().scaleExtent([0.2, 3]).on('zoom', e => g.attr('transform', e.transform)));

    svg.append('defs').append('marker')
        .attr('id', 'arrow-bn').attr('viewBox', '0 -5 10 10')
        .attr('refX', 26).attr('refY', 0)
        .attr('markerWidth', 7).attr('markerHeight', 7).attr('orient', 'auto')
        .append('path').attr('d', 'M0,-5L10,0L0,5').attr('fill', '#777');

    const g = svg.append('g');

    const sim = d3.forceSimulation(nodes)
        .force('link',      d3.forceLink(links).id(d => d.id).distance(140))
        .force('charge',    d3.forceManyBody().strength(-420))
        .force('center',    d3.forceCenter(W / 2, H / 2))
        .force('collision', d3.forceCollide(46));

    const idToLabelBn = {};
    nodes.forEach(n => { idToLabelBn[n.id] = n.label; });

    const link = g.append('g').selectAll('line').data(links).enter().append('line')
        .attr('stroke', d => colorScale(d.prob))
        .attr('stroke-width', d => Math.max(1.5, d.prob * 6))
        .attr('stroke-opacity', 0.8)
        .attr('marker-end', 'url(#arrow-bn)')
        .on('mouseenter', (e, d) => showTooltip(e,
            `<b>${t('graph.bayes_dependency_title')}</b><br>` +
            t('graph.bayes_dependency_detail')
                .replace('{b}', escapeHtml(idToLabelBn[d.target.id ?? d.target] || ''))
                .replace('{a}', escapeHtml(idToLabelBn[d.source.id ?? d.source] || ''))
                .replace('{pct}', (d.prob * 100).toFixed(0))))
        .on('mousemove', moveTooltip)
        .on('mouseleave', hideTooltip);

    const linkLbl = g.append('g').selectAll('text').data(links).enter().append('text')
        .attr('font-size', '10px').attr('fill', '#555').attr('text-anchor', 'middle')
        .text(d => `${(d.prob * 100).toFixed(0)}%`);

    const nodeG = g.append('g').selectAll('g').data(nodes).enter().append('g')
        .call(d3.drag()
            .on('start', (e, d) => { if (!e.active) sim.alphaTarget(0.3).restart(); d.fx = d.x; d.fy = d.y; })
            .on('drag',  (e, d) => { d.fx = e.x; d.fy = e.y; })
            .on('end',   (e, d) => { if (!e.active) sim.alphaTarget(0); d.fx = null; d.fy = null; }))
        .on('mouseenter', (e, d) => showTooltip(e, `<b>${t('graph.type_concept')}</b><br>${escapeHtml(d.label || '')}`))
        .on('mousemove', moveTooltip)
        .on('mouseleave', hideTooltip);

    nodeG.append('circle').attr('r', 22)
        .attr('fill', '#5c6bc0').attr('stroke', '#fff').attr('stroke-width', 2);

    nodeG.append('text').attr('text-anchor', 'middle').attr('dy', '0.35em')
        .attr('fill', '#fff').attr('font-size', '9px').attr('pointer-events', 'none')
        .each(function(d) {
            const words = (d.label || '').split(' ');
            const el = d3.select(this);
            const start = `-${(Math.min(words.length, 3) - 1) * 0.55}em`;
            words.slice(0, 3).forEach((w, i) =>
                el.append('tspan').attr('x', 0).attr('dy', i === 0 ? start : '1.1em').text(w));
        });

    sim.on('tick', () => {
        link.attr('x1', d => d.source.x).attr('y1', d => d.source.y)
            .attr('x2', d => d.target.x).attr('y2', d => d.target.y);
        linkLbl.attr('x', d => (d.source.x + d.target.x) / 2)
               .attr('y', d => (d.source.y + d.target.y) / 2 - 6);
        nodeG.attr('transform', d => `translate(${d.x},${d.y})`);
    });

    // legenda gradiente
    const leg = svg.append('g').attr('transform', `translate(${W - 130}, 10)`);
    leg.append('text').attr('font-size', '11px').attr('fill', '#333').attr('font-weight', 'bold').text(t('graph.bayes_legend_title'));
    [[1,'#43a047',t('graph.bayes_legend_high')],[0.5,'#fbc02d',t('graph.bayes_legend_medium')],[0,'#e53935',t('graph.bayes_legend_low')]].forEach(([, c, label], i) => {
        const r = leg.append('g').attr('transform', `translate(0,${i * 20 + 14})`);
        r.append('rect').attr('width', 20).attr('height', 8).attr('fill', c).attr('rx', 2);
        r.append('text').attr('x', 26).attr('y', 8).attr('font-size', '10px').attr('fill', '#555').text(label);
    });
};

// ─── Comparação de erros entre alunos ────────────────────────────────────────
window.renderStudentComparisonChart = function(containerId, students) {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.innerHTML = '';

    const withData = (students || []).filter(s => s.total_attempts > 0);
    if (withData.length === 0) {
        container.innerHTML = '<div class="alert alert-info" style="margin:20px">Nenhum dado de desempenho no filtro selecionado.</div>';
        return;
    }
    withData.sort((a, b) => b.total_errors - a.total_errors);

    const margin = {top:10, right:20, bottom:50, left:160};
    const W = (container.clientWidth || 700) - margin.left - margin.right;
    const H = Math.max(180, withData.length * 38);

    const svg = d3.select(`#${containerId}`)
        .append('svg')
        .attr('width', W + margin.left + margin.right)
        .attr('height', H + margin.top + margin.bottom)
        .append('g')
        .attr('transform', `translate(${margin.left},${margin.top})`);

    const maxTotal = d3.max(withData, d => d.total_attempts) || 1;
    const x = d3.scaleLinear().domain([0, maxTotal]).range([0, W]);
    const y = d3.scaleBand().domain(withData.map(d => d.full_name)).range([0, H]).padding(0.25);

    svg.append('g').call(d3.axisLeft(y).tickSize(0)).select('.domain').remove();
    svg.append('g').attr('transform', `translate(0,${H})`).call(d3.axisBottom(x).ticks(5));

    svg.selectAll('.bar-total').data(withData).enter().append('rect')
        .attr('x', 0).attr('y', d => y(d.full_name))
        .attr('width', d => x(d.total_attempts)).attr('height', y.bandwidth())
        .attr('fill', '#a5d6a7').attr('opacity', 0.75);

    svg.selectAll('.bar-err').data(withData).enter().append('rect')
        .attr('x', 0).attr('y', d => y(d.full_name))
        .attr('width', d => x(d.total_errors)).attr('height', y.bandwidth())
        .attr('fill', '#ef9a9a').attr('opacity', 0.9);

    svg.selectAll('.bar-lbl').data(withData).enter().append('text')
        .attr('x', d => x(d.total_attempts) + 5)
        .attr('y', d => y(d.full_name) + y.bandwidth() / 2 + 4)
        .attr('font-size', '11px').attr('fill', '#333')
        .text(d => `${d.total_errors} erros / ${d.total_attempts} tentativas`);

    svg.append('text').attr('x', W / 2).attr('y', -2)
       .attr('text-anchor', 'middle').attr('font-size', '12px').attr('fill', '#555')
       .text('Erros por aluno (vermelho = erros, verde = acertos)');
};

// ─── Erros repetidos no mesmo tipo de exercício ──────────────────────────────
window.renderRepeatedErrorsChart = function(containerId, rows) {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.innerHTML = '';

    if (!rows || rows.length === 0) {
        container.innerHTML = '<div class="alert alert-success" style="margin:20px">Nenhum erro repetido no mesmo tipo de exercício.</div>';
        return;
    }

    const opLabels = {plus:'Soma', minus:'Subtração', equal:'Equivalência', mixed:'Misto'};
    const data = rows.slice(0, 15).map(r => ({
        label: `${r.full_name} — ${r.game_name} (${opLabels[r.operator] || r.operator}, nível ${r.game_difficulty})`,
        count: parseInt(r.error_count, 10)
    }));

    const margin = {top:10, right:40, bottom:20, left:260};
    const W = (container.clientWidth || 760) - margin.left - margin.right;
    const H = Math.max(180, data.length * 32);

    const svg = d3.select(`#${containerId}`)
        .append('svg')
        .attr('width', W + margin.left + margin.right)
        .attr('height', H + margin.top + margin.bottom)
        .append('g')
        .attr('transform', `translate(${margin.left},${margin.top})`);

    const x = d3.scaleLinear().domain([0, d3.max(data, d => d.count) || 1]).range([0, W]);
    const y = d3.scaleBand().domain(data.map(d => d.label)).range([0, H]).padding(0.25);

    const yAxis = svg.append('g').call(d3.axisLeft(y).tickSize(0));
    yAxis.select('.domain').remove();
    yAxis.selectAll('text').style('font-size', '10px');

    svg.selectAll('.bar').data(data).enter().append('rect')
        .attr('x', 0).attr('y', d => y(d.label))
        .attr('width', d => x(d.count)).attr('height', y.bandwidth())
        .attr('fill', '#e57373');

    svg.selectAll('.bar-lbl').data(data).enter().append('text')
        .attr('x', d => x(d.count) + 5)
        .attr('y', d => y(d.label) + y.bandwidth() / 2 + 4)
        .attr('font-size', '11px').attr('fill', '#333')
        .text(d => `${d.count}x`);

    svg.append('text').attr('x', W / 2).attr('y', -2)
       .attr('text-anchor', 'middle').attr('font-size', '12px').attr('fill', '#555')
       .text('Erros repetidos no mesmo tipo de exercício (top 15)');
};

// ─── Evolução do desempenho por ano (gráfico de linha) ───────────────────────
// rows: [{year, hits, errors, total, hit_rate, error_rate}, ...]. valueKey escolhe
// qual campo vira a linha ('errors' ou 'hits'); opts = {color, title, emptyMessage}.
window.renderPerformanceLineChart = function(containerId, rows, valueKey, opts) {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.innerHTML = '';

    opts = opts || {};
    const color = opts.color || '#1565c0';
    const title = opts.title || '';
    const emptyMessage = opts.emptyMessage || 'Sem dados suficientes para exibir a evolução por ano.';

    const data = (rows || [])
        .filter(r => r.year != null)
        .map(r => ({ year: String(r.year), value: r[valueKey] || 0 }));

    if (data.length === 0) {
        container.innerHTML = `<div class="alert alert-info" style="margin:20px">${emptyMessage}</div>`;
        return;
    }

    const margin = {top:30, right:30, bottom:40, left:50};
    const W = (container.clientWidth || 700) - margin.left - margin.right;
    const H = (container.clientHeight || 320) - margin.top - margin.bottom;

    const svg = d3.select(`#${containerId}`)
        .append('svg')
        .attr('width', W + margin.left + margin.right)
        .attr('height', H + margin.top + margin.bottom)
        .append('g')
        .attr('transform', `translate(${margin.left},${margin.top})`);

    const x = d3.scalePoint().domain(data.map(d => d.year)).range([0, W]).padding(0.5);
    const y = d3.scaleLinear().domain([0, d3.max(data, d => d.value) || 1]).nice().range([H, 0]);

    svg.append('g').attr('transform', `translate(0,${H})`).call(d3.axisBottom(x));
    svg.append('g').call(d3.axisLeft(y).ticks(5)).select('.domain').remove();

    const line = d3.line().x(d => x(d.year)).y(d => y(d.value));

    svg.append('path')
        .datum(data)
        .attr('fill', 'none')
        .attr('stroke', color)
        .attr('stroke-width', 2.5)
        .attr('d', line);

    svg.selectAll('.pt').data(data).enter().append('circle')
        .attr('cx', d => x(d.year)).attr('cy', d => y(d.value))
        .attr('r', 5).attr('fill', color);

    svg.selectAll('.pt-lbl').data(data).enter().append('text')
        .attr('x', d => x(d.year)).attr('y', d => y(d.value) - 10)
        .attr('text-anchor', 'middle').attr('font-size', '11px').attr('fill', '#333')
        .text(d => d.value);

    svg.append('text').attr('x', W / 2).attr('y', -12)
       .attr('text-anchor', 'middle').attr('font-size', '12px').attr('fill', '#555')
       .text(title);
};

// ─── Evolução do desempenho por ano (linha) ──────────────────────────────────
// rows: [{year, hits, errors, total, hit_rate, error_rate}, ...]. valueKey
// escolhe qual campo plotar ('errors' ou 'hits'); a mesma função desenha os
// dois gráficos (só muda valueKey/cor/título), evitando duplicar código D3.
window.renderPerformanceLineChart = function(containerId, rows, valueKey, opts) {
    const container = document.getElementById(containerId);
    if (!container) return;
    container.innerHTML = '';
    opts = opts || {};

    const data = (rows || []).filter(r => r.total > 0).sort((a, b) => a.year - b.year);
    if (data.length === 0) {
        container.innerHTML = '<div class="alert alert-info" style="margin:20px">Sem dados suficientes para mostrar a evolução por ano.</div>';
        return;
    }

    const color = opts.color || '#607d8b';
    const margin = {top:30, right:30, bottom:30, left:50};
    const W = (container.clientWidth || 700) - margin.left - margin.right;
    const H = (container.clientHeight || 320) - margin.top - margin.bottom;

    const svg = d3.select(`#${containerId}`)
        .append('svg')
        .attr('width', W + margin.left + margin.right)
        .attr('height', H + margin.top + margin.bottom)
        .append('g')
        .attr('transform', `translate(${margin.left},${margin.top})`);

    const x = d3.scalePoint().domain(data.map(d => d.year)).range([0, W]).padding(0.5);
    const y = d3.scaleLinear().domain([0, d3.max(data, d => d[valueKey]) || 1]).nice().range([H, 0]);

    svg.append('g').attr('transform', `translate(0,${H})`)
       .call(d3.axisBottom(x).tickFormat(d3.format('d')));
    svg.append('g').call(d3.axisLeft(y).ticks(5)).select('.domain').remove();

    const line = d3.line().x(d => x(d.year)).y(d => y(d[valueKey]));

    svg.append('path')
        .datum(data)
        .attr('fill', 'none')
        .attr('stroke', color)
        .attr('stroke-width', 2.5)
        .attr('d', line);

    svg.selectAll('.pt').data(data).enter().append('circle')
        .attr('cx', d => x(d.year)).attr('cy', d => y(d[valueKey]))
        .attr('r', 4).attr('fill', color);

    svg.selectAll('.pt-lbl').data(data).enter().append('text')
        .attr('x', d => x(d.year)).attr('y', d => y(d[valueKey]) - 10)
        .attr('text-anchor', 'middle').attr('font-size', '11px').attr('fill', '#333')
        .text(d => d[valueKey]);

    svg.append('text').attr('x', W / 2).attr('y', -14)
       .attr('text-anchor', 'middle').attr('font-size', '12px').attr('fill', '#555')
       .text(opts.title || '');
};

// ─── inicialização das abas ───────────────────────────────────────────────────
window.initKnowledgeGraphTab = async function(classId) {
    const t = window.i18n ? window.i18n.t : (key => key);
    showStatus('kg-container', t('graph.loading_concept_map'), 'info');
    try {
        const [gResp, sResp, bResp] = await Promise.all([
            apiFetch({action: 'graph'}),
            apiFetch({action: 'student-stats'}),
            apiFetch({action: 'bkt-student'}),
        ]);
        if (!gResp.success) { showStatus('kg-container', t('graph.error_prefix') + gResp.message, 'danger'); return; }
        document.getElementById('kg-container').innerHTML = '';
        renderKnowledgeGraph('kg-container',
            gResp.data.nodes || [], gResp.data.edges || [],
            sResp.success ? (sResp.data.nodes || []) : [],
            bResp.success ? (bResp.data || []) : []);
    } catch (e) { showStatus('kg-container', t('graph.network_error_prefix') + e.message, 'danger'); }
};

window.initErrorTab = async function() {
    const t = window.i18n ? window.i18n.t : (key => key);
    showStatus('error-container', t('graph.loading_errors'), 'info');
    try {
        const resp = await apiFetch({action: 'student-stats'});
        if (!resp.success) { showStatus('error-container', t('graph.error_prefix') + resp.message, 'danger'); return; }
        document.getElementById('error-container').innerHTML = '';
        renderErrorBars('error-container', resp.data.nodes || []);
    } catch (e) { showStatus('error-container', t('graph.network_error_prefix') + e.message, 'danger'); }
};

window.initBayesianTab = async function(classId) {
    const t = window.i18n ? window.i18n.t : (key => key);
    showStatus('bayesian-container', t('graph.loading_bayesian'), 'info');
    try {
        const params = classId ? {action: 'bayesian', class_id: classId} : {action: 'bayesian'};
        const resp   = await apiFetch(params);
        if (!resp.success) { showStatus('bayesian-container', t('graph.error_prefix') + resp.message, 'danger'); return; }
        document.getElementById('bayesian-container').innerHTML = '';
        renderBayesianNetwork('bayesian-container', resp.data || []);
    } catch (e) { showStatus('bayesian-container', t('graph.network_error_prefix') + e.message, 'danger'); }
};
