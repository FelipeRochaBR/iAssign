/**
 * Painel "Qualidade do tutor" (Engenharia de Avaliação) — tutor-ia.html, só professor/direção/admin.
 *
 * Mostra as 6 métricas do conjunto de ouro (precisão, fidelidade, recuperação, rastreabilidade,
 * consistência, abstenção) contra as metas, a qualidade real das respostas do tutor (pedagogia e
 * matemática, vindas de tutor_events), o estado do índice (materiais, excertos, vetores, OCR) e a
 * rastreabilidade de cada recuperação (material/página/pontuações — uso interno, nunca mostrado ao aluno).
 * Textos em português: é um painel de gestão.
 */
(function () {
    'use strict';
    const ROLES = ['professor', 'diretor_pedagogico', 'admin', 'super_admin'];
    let api = './app/index.php/api/tutor_ia/';
    let root = null;

    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const pct = v => v == null ? '—' : (v * 100).toFixed(v === 1 || v === 0 ? 0 : 1) + '%';

    const METRICS = [
        ['accuracy', 'Precisão', 'a resposta/contexto traz o conteúdo esperado'],
        ['faithfulness', 'Fidelidade', 'o que é afirmado corresponde à fonte interna'],
        ['retrieval', 'Recuperação', 'o excerto certo voltou no top-3 (recall@3)'],
        ['traceability', 'Rastreabilidade', 'toda recuperação tem a origem registada'],
        ['consistency', 'Consistência', 'perguntas equivalentes levam à mesma fonte'],
        ['abstention', 'Abstenção', 'reconhece quando não sabe (fora dos materiais)'],
    ];

    function call(action, opts) {
        return fetch(api + action, Object.assign({ credentials: 'include' }, opts || {})).then(r => r.text().then(txt => {
            let j; try { j = JSON.parse(txt); } catch (e) { throw new Error('Resposta inesperada do servidor (HTTP ' + r.status + ').'); }
            if (!j.success) { const err = new Error(j.message || 'Erro'); err.status = r.status; throw err; }
            return j.data;
        }));
    }

    function card(key, label, hint, s, targets) {
        const v = s ? s[key] : null, t = targets[key];
        const ok = v == null ? null : v + 1e-9 >= t;
        return '<div class="tq-card ' + (ok === null ? 'na' : ok ? 'ok' : 'bad') + '" title="' + esc(hint) + '">' +
            '<span class="tq-card-label">' + esc(label) + '</span>' +
            '<b class="tq-card-value">' + pct(v) + '</b>' +
            '<span class="tq-card-target">meta ' + pct(t) + ' ' + (ok === null ? '' : ok ? '✔' : '✖') + '</span></div>';
    }

    function render(d) {
        const latest = d.latest, s = latest && latest.summary, tg = d.targets;
        const badge = !latest ? '<span class="tq-badge na">sem avaliação</span>'
            : s.passed ? '<span class="tq-badge ok">metas atingidas</span>' : '<span class="tq-badge bad">abaixo da meta: ' + esc((s.failed || []).join(', ')) + '</span>';
        const idx = d.index, p = d.pedagogy, r = d.rag, ds = d.dataset;
        let h = '<div class="tq-head"><h4>Qualidade do tutor</h4>' + badge + '</div>';
        h += '<p class="tq-sub">' + (latest ? 'Última avaliação #' + latest.id + ' (' + (latest.mode === 'full' ? 'completa, com LLM' : 'recuperação, sem LLM') + ') em ' + esc(latest.started_at) +
            ' · ' + s.questions + ' perguntas (' + s.answerable + ' com resposta, ' + s.unanswerable + ' sem)' : 'Gere o conjunto de ouro e execute a avaliação.') + '</p>';
        h += '<div class="tq-cards">' + METRICS.map(m => card(m[0], m[1], m[2], s, tg)).join('') + '</div>';

        h += '<div class="tq-grid">' +
            '<div class="tq-box"><h5>Respostas reais do tutor (30 dias)</h5><ul>' +
            '<li>Turnos: <b>' + p.turns + '</b></li>' +
            '<li>Qualidade pedagógica das pistas: <b>' + pct(p.pedagogy_score) + '</b> <small>(' + p.safety_flags + ' turno(s) vetado(s) por entregar resposta, várias perguntas…)</small></li>' +
            '<li>Correção matemática: <b>' + pct(p.math_ok) + '</b> <small>(' + p.numeric_wrong + ' de ' + p.numeric_checked + ' respostas de alunos checadas erradas)</small></li>' +
            '<li>Confiança média do RAG: <b>' + (p.rag_confidence == null ? '—' : p.rag_confidence) + '</b> · latência média: ' + p.avg_latency_ms + ' ms</li></ul></div>' +
            '<div class="tq-box"><h5>Recuperação (30 dias)</h5><ul>' +
            '<li>Consultas: <b>' + r.queries + '</b> · abstenções: ' + r.abstained + ' · com vetores: ' + r.with_vector + '</li>' +
            '<li>Pertinência das fontes (excerto do conceito certo): <b>' + pct(r.source_relevance) + '</b></li>' +
            '<li>Latência média da busca: ' + r.avg_latency_ms + ' ms</li></ul></div>' +
            '<div class="tq-box"><h5>Índice dos materiais</h5><ul>' +
            '<li>Materiais: <b>' + idx.materials.indexed + '</b>/' + idx.materials.materials + ' indexados' + (idx.materials.errors ? ' · ' + idx.materials.errors + ' com erro' : '') + '</li>' +
            '<li>Excertos: <b>' + idx.chunks.chunks + '</b> (' + idx.chunks.linked + ' ligados a conceitos · ' + idx.chunks.definitions + ' definições · ' + idx.chunks.examples + ' exemplos · ' + idx.chunks.exercises + ' exercícios)</li>' +
            '<li>Vetores: <b>' + idx.vectors.vectors + '</b>' + (idx.vectors.model ? ' (' + esc(idx.vectors.model) + ', ' + idx.vectors.dimensions + ' dim)' : '') + ' · busca: ' + esc(idx.vector_search) + '</li>' +
            '<li>OCR: ' + (idx.ocr_available ? 'disponível' : 'indisponível') + ' · páginas lidas por OCR: ' + idx.ocr_pages + '</li></ul></div></div>';

        h += '<div class="tq-actions">' +
            '<button type="button" class="tq-btn" data-act="generate">Gerar conjunto de ouro</button>' +
            '<button type="button" class="tq-btn primary" data-act="run">Executar avaliação</button>' +
            '<button type="button" class="tq-btn" data-act="traces">Ver rastreabilidade</button>' +
            '<span class="tq-sub" id="tq-status">Conjunto de ouro: ' + ds.total + ' perguntas (' + ds.answerable + ' com resposta, ' + ds.unanswerable + ' sem; ' + ds.reviewed + ' revistas)</span></div>';

        if (d.history.length > 1) {
            h += '<table class="tq-table"><thead><tr><th>#</th><th>Data</th><th>Modo</th><th>Precisão</th><th>Recuperação</th><th>Consistência</th><th>Abstenção</th><th></th></tr></thead><tbody>' +
                d.history.map(x => '<tr><td>' + x.id + '</td><td>' + esc(x.started_at) + '</td><td>' + (x.mode === 'full' ? 'completa' : 'recuperação') + '</td><td>' + pct(x.accuracy) +
                    '</td><td>' + pct(x.retrieval) + '</td><td>' + pct(x.consistency) + '</td><td>' + pct(x.abstention) + '</td><td>' + (x.passed ? '✔' : x.passed === false ? '✖' : '') + '</td></tr>').join('') +
                '</tbody></table>';
        }
        h += '<div id="tq-traces"></div>';
        root.querySelector('.tq-body').innerHTML = h;
        root.querySelectorAll('[data-act]').forEach(b => b.addEventListener('click', () => act(b.getAttribute('data-act'), b)));
    }

    function renderTraces(list) {
        const el = root.querySelector('#tq-traces');
        if (!list.length) { el.innerHTML = '<p class="tq-sub">Nenhuma recuperação registada ainda.</p>'; return; }
        el.innerHTML = '<h5>Rastreabilidade — últimas recuperações <small>(uso interno: o aluno não vê título nem página)</small></h5>' + list.map(q =>
            '<details class="tq-trace"><summary><b>#' + q.id + '</b> ' + esc(q.source) + ' · «' + esc(String(q.query).slice(0, 90)) + '» · ' +
            (q.abstained ? '<span class="tq-badge na">abstenção</span>' : q.results.filter(x => +x.used_in_prompt).length + ' fonte(s) usada(s)') + ' · ' + q.latency_ms + ' ms</summary>' +
            (q.results.length ? '<table class="tq-table"><thead><tr><th>#</th><th>Material</th><th>Pág.</th><th>Tipo</th><th>BM25</th><th>Vetor</th><th>Rerank</th><th>Final</th><th>Usado</th></tr></thead><tbody>' +
                q.results.map(x => '<tr><td>' + x.rank_position + '</td><td>' + esc(x.title) + '</td><td>' + x.page_number + '</td><td>' + esc(x.chunk_type) + '</td><td>' + (+x.score_bm25).toFixed(2) +
                    '</td><td>' + (+x.score_vector).toFixed(3) + '</td><td>' + (+x.score_rerank).toFixed(2) + '</td><td>' + (+x.score_final).toFixed(2) + '</td><td>' + (+x.used_in_prompt ? '✔' : '') + '</td></tr>').join('') +
                '</tbody></table>' : '<p class="tq-sub">Sem excertos (o tutor não inventou uma resposta).</p>') + '</details>').join('');
    }

    function setStatus(msg) { const el = root.querySelector('#tq-status'); if (el) el.textContent = msg; }

    function act(kind, btn) {
        btn.disabled = true;
        const done = () => { btn.disabled = false; };
        if (kind === 'traces') {
            call('quality_traces?limit=25').then(d => renderTraces(d.traces)).catch(e => setStatus(e.message)).then(done);
        } else if (kind === 'generate') {
            setStatus('Gerando o conjunto de ouro…');
            call('quality_generate', { method: 'POST' }).then(d => { load(); setStatus('Novas perguntas: ' + d.created.total); }).catch(e => setStatus(e.message)).then(done);
        } else if (kind === 'run') {
            setStatus('Executando a avaliação (cerca de 1 minuto)…');
            call('quality_run', { method: 'POST' }).then(() => load()).catch(e => setStatus(e.message)).then(done);
        }
    }

    function load() {
        return call('quality').then(render).catch(e => {
            if (e.status === 403 || e.status === 401) { root.remove(); return; }
            root.querySelector('.tq-body').innerHTML = '<p class="tq-sub">Não foi possível carregar a qualidade do tutor: ' + esc(e.message) + '</p>';
        });
    }

    window.initTutorQuality = function (config) {
        config = config || {};
        if (config.apiBase) api = config.apiBase;
        if (ROLES.indexOf(config.role) === -1) return;            // o aluno não vê (e o servidor também recusa)
        const host = document.getElementById(config.containerId || 'tutor-quality');
        if (!host) return;
        root = host;
        root.classList.add('tq-panel');
        root.innerHTML = '<div class="tq-body"><p class="tq-sub">Carregando…</p></div>';
        load();
    };
})();
