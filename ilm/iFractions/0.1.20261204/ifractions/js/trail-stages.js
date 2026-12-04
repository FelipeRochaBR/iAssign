/**
 * Conceitos e etapas — progressão por etapas de cada conceito de frações (React + htm)
 * LInE - Free Education, Private Data
 *
 * Dados: api/graph_kt/trail_stages (GraphKt_service::stage_plan) — game_results, error_patterns e adaptive_exercises.
 * Regras (aplicadas no servidor; aqui só são mostradas):
 *   • 3 etapas por conceito (níveis 1–3 do jogo); a etapa 1 está sempre disponível
 *   • errou na etapa 1: só faz a etapa 2 depois de concluir a 1; a 3 só depois de concluir a 2
 *   • concluiu a etapa 1 sem erros: escolhe entre a etapa 2 e ir direto à 3
 *   • terminou uma etapa sem erros: pode pedir exercícios mais avançados → etapa 4
 *   • teve erros: entende no Tutor IA, e depois pede exercícios personalizados → resolve com o tutor ou sozinho
 * window.GktStages = componente; props: {api, studentId, you, gameUrl, tutorUrl}
 */
(function () {
    'use strict';
    if (!window.React || !window.htm) return;
    const { useState, useEffect, useCallback } = React;
    const html = htm.bind(React.createElement);

    const pct = v => (v == null ? '—' : Math.round(v * 100) + '%');
    const ST = {
        bloqueada:           { rotulo: 'Bloqueada',          cor: '#78909c', fundo: '#eceff1', icone: '🔒' },
        disponivel:          { rotulo: 'Disponível',         cor: '#1565c0', fundo: '#e3f2fd', icone: '▶' },
        em_andamento:        { rotulo: 'Em andamento',       cor: '#1565c0', fundo: '#e3f2fd', icone: '⏳' },
        concluida:           { rotulo: 'Concluída',          cor: '#2e7d32', fundo: '#e8f5e9', icone: '✓' },
        concluida_sem_erros: { rotulo: 'Concluída sem erros', cor: '#2e7d32', fundo: '#e8f5e9', icone: '★' },
        solicitavel:         { rotulo: 'Pode pedir',         cor: '#6a1b9a', fundo: '#f3e5f5', icone: '✦' },
        gerada:              { rotulo: 'Gerada para você',   cor: '#6a1b9a', fundo: '#f3e5f5', icone: '✦' },
        concluida4:          { rotulo: 'Concluída',          cor: '#2e7d32', fundo: '#e8f5e9', icone: '✓' },
    };
    const SIT = { atendido: ['dominado', 'ok'], nao_atendido: ['a reforçar', 'gap'], nao_medido: ['não medido', 'none'] };

    const jogoUrl = (gameUrl, g, nivel, modo) => (g && gameUrl ? `${gameUrl}#jogar=${g.game_name}:${g.operation}:${nivel}` : null);
    const curto = key => ({ plus: 'Adição', minus: 'Subtração', equal: 'Equivalência', divide: 'Divisão', times: 'Multiplicação', plane: 'Plano / reta', fractions_mixed: 'Frações mistas' }[key] || key);
    const icone = key => ({ plus: '➕', minus: '➖', equal: '⚖️', divide: '➗', times: '✖️', plane: '📍', fractions_mixed: '🍫' }[key] || '🥧');

    /* Ícone do jogo de cada conceito, o mesmo do menu do index.html:
       adição/subtração/equivalência usam os PNG de assets/img/icons_menu; multiplicação, divisão, plano e frações mistas
       são desenhados em canvas no jogo (js/menus/menu_newgames.js) e aqui são redesenhados igual (130×119). */
    const GAME_PNG = { plus: 'squareOne', minus: 'squareOne', equal: 'squareTwo' };
    const GAME_DRAW = { times: 'squareThree', divide: 'squareFour', plane: 'planeOne', fractions_mixed: 'mixedOne' };
    const P = { line: '#385D8A', a: '#2f6fb5', b: '#2e9e5b', c: '#e09800', ink: '#1a2b4a', soft: '#9fb3d1' };
    const cvBox = (c, x, y, w, h, fill, line, lw) => { if (fill) { c.fillStyle = fill; c.fillRect(x, y, w, h); } if (line) { c.lineWidth = lw || 1.5; c.strokeStyle = line; c.strokeRect(x, y, w, h); } };
    const DRAW = {
        squareThree: (c, cx, cy) => {
            const n = 4, s = 15, x0 = cx - (n * s) / 2, y0 = cy - (n * s) / 2;
            for (let i = 0; i < n; i++) for (let j = 0; j < n; j++) {
                const col = i < 3, row = j >= 2; c.globalAlpha = col && row ? 1 : col || row ? 0.4 : 1;
                cvBox(c, x0 + i * s, y0 + j * s, s, s, col && row ? P.c : col ? P.a : row ? P.b : '#ffffff', P.soft, 1);
            }
            c.globalAlpha = 1; cvBox(c, x0, y0, n * s, n * s, null, P.ink, 2);
        },
        squareFour: (c, cx, cy) => {
            const w = 60, h = 15, x0 = cx - w / 2;
            for (let i = 0; i < 6; i++) cvBox(c, x0 + (i * w) / 6, cy - 24, w / 6, h, i < 5 ? P.a : '#ffffff', P.ink, 1.5);
            c.font = 'bold 20px Arial'; c.fillStyle = P.c; c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillText('÷', cx, cy + 2);
            for (let i = 0; i < 3; i++) cvBox(c, x0 + i * 20, cy + 14, 20, h, P.b, P.ink, 1.5);
        },
        planeOne: (c, cx, cy) => {
            const s = 12, n = 5, x0 = cx - (n * s) / 2, y0 = cy - (n * s) / 2;
            c.strokeStyle = P.soft; c.lineWidth = 1;
            for (let i = 0; i <= n; i++) { c.beginPath(); c.moveTo(x0 + i * s, y0); c.lineTo(x0 + i * s, y0 + n * s); c.stroke(); c.beginPath(); c.moveTo(x0, y0 + i * s); c.lineTo(x0 + n * s, y0 + i * s); c.stroke(); }
            c.strokeStyle = P.ink; c.lineWidth = 2.5; c.beginPath(); c.moveTo(x0 + s, y0 - 4); c.lineTo(x0 + s, y0 + n * s); c.lineTo(x0 + n * s + 4, y0 + n * s); c.stroke();
            const px = x0 + 3.5 * s, py = y0 + 1.5 * s;
            c.lineWidth = 2; c.beginPath(); c.moveTo(px, py + 7); c.lineTo(px, py - 14); c.stroke();
            c.fillStyle = P.c; c.beginPath(); c.moveTo(px, py - 14); c.lineTo(px + 14, py - 9); c.lineTo(px, py - 4); c.closePath(); c.fill();
        },
        mixedOne: (c, cx, cy) => {
            const w = 56, h = 14;
            for (let r = 0; r < 3; r++) { const y = cy - 27 + r * 19, painted = r < 2 ? 4 : 3; for (let i = 0; i < 4; i++) cvBox(c, cx - w / 2 + (i * w) / 4, y, w / 4, h, i < painted ? P.a : '#ffffff', P.ink, 1.5); }
        },
    };
    const iconCache = {};
    const gameIconSrc = key => {
        if (GAME_PNG[key]) return `./assets/img/icons_menu/${GAME_PNG[key]}.png`;
        const name = GAME_DRAW[key]; if (!name) return null;
        if (iconCache[name]) return iconCache[name];
        try {
            const cv = document.createElement('canvas'); cv.width = 130; cv.height = 119; const c = cv.getContext('2d');
            c.beginPath(); c.moveTo(17, 1.5); c.arcTo(128.5, 1.5, 128.5, 117.5, 16); c.arcTo(128.5, 117.5, 1.5, 117.5, 16); c.arcTo(1.5, 117.5, 1.5, 1.5, 16); c.arcTo(1.5, 1.5, 128.5, 1.5, 16); c.closePath();
            c.fillStyle = '#fff'; c.fill(); c.lineWidth = 3; c.strokeStyle = P.line; c.stroke();
            DRAW[name](c, 65, 60); return (iconCache[name] = cv.toDataURL('image/png'));
        } catch (e) { return null; }
    };
    const GameIcon = ({ k }) => { const src = gameIconSrc(k); return src ? html`<img className="ls-pick-img" src=${src} alt="" width="52" height="48" />` : html`<span className="ls-pick-i" aria-hidden="true">${icone(k)}</span>`; };

    function Chip({ p }) {
        const s = SIT[p.situacao];
        return html`<span className=${'kg-chip ' + s[1]} title=${s[0] + (p.dominio != null ? ' · ' + pct(p.dominio) : '')}>${p.label} <small>${s[0]}</small></span>`;
    }

    function StageCard({ e, you, gameUrl, destaque }) {
        const s = ST[e.estado];
        const url = you && e.disponivel ? jogoUrl(gameUrl, e.jogo, e.etapa) : null;
        const prog = Math.min(1, e.acertos / e.meta);
        return html`<li className=${'ls-stage ls-' + e.estado + (destaque ? ' pick' : '')} style=${{ '--c': s.cor, '--bg': s.fundo }}>
            <div className="ls-stage-top"><span className="ls-stage-n" aria-hidden="true">${e.etapa}</span>
                <div><b>Etapa ${e.etapa}</b><span className="ls-pill">${s.rotulo}</span></div></div>
            <div className="ls-bar" role="progressbar" aria-valuemin="0" aria-valuemax=${e.meta} aria-valuenow=${Math.min(e.acertos, e.meta)} aria-label=${`Etapa ${e.etapa}: ${e.acertos} de ${e.meta} acertos`}><i style=${{ width: Math.round(prog * 100) + '%' }}></i></div>
            <div className="ls-nums"><span>${Math.min(e.acertos, e.meta)}/${e.meta} acertos</span><span className=${e.erros ? 'ls-err' : ''}>${e.erros} erro${e.erros === 1 ? '' : 's'}</span></div>
            ${e.motivo ? html`<p className=${'ls-why' + (e.disponivel ? ' ok' : '')}>${e.motivo}</p>` : null}
            ${url ? html`<a className="btn btn-primary btn-sm" href=${url}>${e.concluida ? 'Praticar a etapa ' + e.etapa + ' de novo' : (e.iniciada ? 'Continuar a etapa ' + e.etapa : 'Iniciar a etapa ' + e.etapa)}</a>` : null}
        </li>`;
    }

    function Stage4({ c, you, onAsk, busy, gameUrl }) {
        const e = c.etapa4, s = ST[e.estado === 'concluida' ? 'concluida4' : e.estado];
        return html`<li className=${'ls-stage ls-s4 ls-' + e.estado} style=${{ '--c': s.cor, '--bg': s.fundo }}>
            <div className="ls-stage-top"><span className="ls-stage-n" aria-hidden="true">4</span>
                <div><b>Etapa 4 · avançada</b><span className="ls-pill">${s.rotulo}</span></div></div>
            <p className="ls-why">${e.estado === 'bloqueada' ? e.motivo : 'Atividades de maior complexidade (variante inversa do jogo), geradas a pedido para o mesmo conceito.'}</p>
            ${e.exercicios.length ? html`<ul className="ls-ex">${e.exercicios.map(x => html`<li key=${x.id}><span>${x.jogo} · nível ${x.difficulty}${x.game_mode === 'b' ? ' · inverso' : ''}</span>
                ${you ? html`<a className="btn btn-primary btn-xs" href=${jogoUrl(gameUrl, { game_name: x.game_name, operation: x.game_operation }, x.difficulty)}>Resolver</a>` : null}</li>`)}</ul>` : null}
            ${you && e.pode_solicitar ? html`<button type="button" className="btn btn-sm ls-btn4" disabled=${busy} onClick=${() => onAsk('avancada')}>Pedir exercícios mais avançados</button>` : null}
        </li>`;
    }

    function Personalized({ c, you, onAsk, busy, gameUrl, tutorUrl }) {
        const p = c.personalizados;
        const txt = {
            sem_erros: 'Sem erros neste conceito: nada a reforçar. Continue avançando pelas etapas!',
            resolver_no_tutor: p.motivo,
            liberado: 'Você superou os erros com o Tutor IA. Já pode gerar novos exercícios personalizados para este conceito.',
            gerados: 'Exercícios personalizados prontos. Escolha como resolver cada um.',
        }[p.estado];
        return html`<section className="lo-card ls-pers" aria-labelledby=${'ls-pers-' + c.concept_id}>
            <div className="lo-card-head"><h3 id=${'ls-pers-' + c.concept_id}>Exercícios personalizados</h3>
                <span className=${'ls-pill pers-' + p.estado}>${({ sem_erros: 'Sem erros', resolver_no_tutor: 'Erros a entender', liberado: 'Liberado', gerados: 'Gerados' })[p.estado]}</span></div>
            <p className="ls-why ok">${txt}</p>
            ${p.erros || p.superados ? html`<div className="ls-nums"><span>${p.erros} erro(s) nas etapas</span><span>${p.pendentes_tutor} a entender no Tutor IA</span><span>${p.superados} superado(s)</span></div>` : null}
            <div className="lo-actions">
                ${you && p.estado === 'resolver_no_tutor' && tutorUrl ? html`<a className="btn btn-success btn-sm" href=${`${tutorUrl}?conceito=${c.concept_id}`}>Entender os erros com o Tutor IA</a>` : null}
                ${you && p.pode_solicitar ? html`<button type="button" className="btn btn-primary btn-sm" disabled=${busy} onClick=${() => onAsk('personalizada')}>Gerar exercícios personalizados</button>` : null}
            </div>
            ${p.exercicios.length ? html`<ul className="ls-ex big">${p.exercicios.map(x => html`<li key=${x.id}>
                <div><b>${x.jogo} · ${x.operacao} · nível ${x.difficulty}</b><small>${x.motivo}</small></div>
                ${you ? html`<div className="ls-choice" role="group" aria-label="Como resolver">
                    ${tutorUrl ? html`<a className="btn btn-success btn-sm" href=${`${tutorUrl}?conceito=${c.concept_id}`}>Com ajuda do tutor</a>` : null}
                    <a className="btn btn-default btn-sm" href=${jogoUrl(gameUrl, { game_name: x.game_name, operation: x.game_operation }, x.difficulty)}>Sozinho</a></div>` : null}</li>`)}</ul>` : null}
        </section>`;
    }

    function GktStages({ api, studentId, you, gameUrl, tutorUrl }) {
        const [d, setD] = useState(null);
        const [erro, setErro] = useState(null);
        const [sel, setSel] = useState(null);
        const [busy, setBusy] = useState(false);
        const [msg, setMsg] = useState(null);
        const [aberto, setAberto] = useState(false); // explicação, pré-requisitos e «o que aprender antes» começam escondidos
        const q =studentId ? '?student_id=' + studentId : '';

        useEffect(() => {
            setD(null); setErro(null);
            api('trail_stages' + q).then(x => { setD(x); setSel(s => s || (x.conceitos.find(c => c.concluidas < 3) || x.conceitos[0] || {}).concept_id); }).catch(e => setErro(e.message));
        }, [studentId]);

        const ask = useCallback(acao => {
            setBusy(true); setMsg(null);
            api('stage_request', { json: { concept_id: sel, acao } })
                .then(x => { setD(x); setMsg({ ok: true, t: 'Pronto! Os novos exercícios já estão na lista abaixo e no jogo.' }); })
                .catch(e => setMsg({ ok: false, t: e.message }))
                .then(() => setBusy(false));
        }, [sel, api]);

        if (erro) return html`<div className="alert alert-warning">Não foi possível carregar as etapas: ${erro}</div>`;
        if (!d) return html`<div className="lo-loading" role="status">Carregando conceitos e etapas…</div>`;
        const c = d.conceitos.find(x => x.concept_id === sel) || d.conceitos[0];
        if (!c) return html`<div className="alert alert-info">Ainda não há conceitos com jogo.</div>`;
        const e1 = c.etapas[0], e2 = c.etapas[1];
        const escolha = e1.sem_erros && !e2.concluida;

        return html`<div className="ls">
            <section className="lo-card ls-rules" aria-labelledby="ls-rules-t">
                <div className="lo-card-head"><h3 id="ls-rules-t">Como funciona a progressão por etapas</h3></div>
                <ol className="ls-rule-list">${d.regras.map((r, i) => html`<li key=${i}>${r}</li>`)}</ol>
            </section>

            <div className="ls-pick" role="tablist" aria-label="Conceitos de frações">
                ${d.conceitos.map(x => html`<button key=${x.concept_id} type="button" role="tab" aria-selected=${x.concept_id === c.concept_id}
                    aria-expanded=${aberto && x.concept_id === c.concept_id}
                    className=${'ls-pick-b' + (x.concept_id === c.concept_id ? ' on' : '')} onClick=${() => { setAberto(x.concept_id === c.concept_id ? !aberto : true); setSel(x.concept_id); setMsg(null); }}>
                    <${GameIcon} k=${x.chave} />
                    <b>${curto(x.chave)}</b>
                    <span className="ls-dots" aria-label=${`${x.concluidas} de 3 etapas concluídas`}>${x.etapas.map(e => html`<i key=${e.etapa} className=${e.sem_erros ? 'g' : e.concluida ? 'b' : e.iniciada ? 'h' : ''}></i>`)}</span>
                </button>`)}
            </div>

            ${aberto ? html`<section className="lo-card ls-concept" aria-live="polite">
                <div className="lo-card-head"><h3>${c.label}</h3><span className="gkt-muted">domínio medido: <b>${pct(c.dominio)}</b></span></div>
                <p>${c.explicacao}</p>
                <div className="ls-pre">
                    <div><h4>Pré-requisitos diretos</h4>
                        ${c.pre_requisitos.length ? html`<div className="ls-chips">${c.pre_requisitos.map(p => html`<${Chip} key=${p.concept_id} p=${p} />`)}</div>` : html`<span className="gkt-muted">Ponto de partida.</span>`}</div>
                    <div><h4>O que aprender antes, em ordem</h4>
                        ${c.base.length ? html`<ol className="ls-base">${c.base.map((b, i) => html`<li key=${i}>${b}</li>`)}</ol>` : html`<span className="gkt-muted">Nada antes deste conceito.</span>`}</div>
                </div>
            </section>` : html`<p className="gkt-muted ls-hint">Clique num conceito para ver a explicação, os pré-requisitos e o que aprender antes. As etapas abaixo são de <b>${c.label}</b>.</p>`}

            ${escolha ? html`<div className="ls-choose" role="note">Você concluiu a etapa 1 sem erros: pode <b>fazer a etapa 2</b> ou <b>ir direto para a etapa 3</b>.</div>` : null}
            <ol className="ls-steps" aria-label=${`Etapas de ${c.label}`}>
                ${c.etapas.map((e, i) => html`<${React.Fragment} key=${e.etapa}>
                    ${i ? html`<li className=${'ls-arrow' + (c.etapas[i - 1].concluida ? ' on' : '')} aria-hidden="true">➜</li>` : null}
                    <${StageCard} e=${e} you=${you} gameUrl=${gameUrl} destaque=${escolha && e.etapa === 3} /></${React.Fragment}>`)}
                <li className=${'ls-arrow' + (c.etapas.some(e => e.sem_erros) ? ' on s4' : '')} aria-hidden="true">➜</li>
                <${Stage4} c=${c} you=${you} onAsk=${ask} busy=${busy} gameUrl=${gameUrl} />
            </ol>
            ${msg ? html`<div className=${'alert ' + (msg.ok ? 'alert-success' : 'alert-warning')} role="status">${msg.t}</div>` : null}
            <${Personalized} c=${c} you=${you} onAsk=${ask} busy=${busy} gameUrl=${gameUrl} tutorUrl=${tutorUrl} />
        </div>`;
    }

    window.GktStages = GktStages;
})();
