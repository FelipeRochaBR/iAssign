/**
 * IfrCharts — gráficos SVG leves, sem dependências (a CSP do site não libera
 * bibliotecas de gráficos externas). Usados na Análise de erros
 * (grafo-conhecimento.html#erros) e no Dashboard do estudante.
 *
 *   IfrCharts.columns(el, {labels, series:[{name, color, values}], max, format, onClick, mode, height})
 *       mode: 'grouped' (padrão; uma ou mais séries lado a lado)
 *             'overlay' (series[0] = total, series[1] = parte, sobre um trilho cinza)
 *   IfrCharts.donut(el, {items:[{label, value, color}], centerValue, centerLabel, callouts, legend})
 *
 * Cada coluna tem <title> (dica ao passar o mouse) e, com onClick, é focável
 * pelo teclado (Enter/Espaço).
 */
(function () {
    'use strict';
    const NS = 'http://www.w3.org/2000/svg';

    function el(name, attrs, parent) {
        const n = document.createElementNS(NS, name);
        Object.keys(attrs || {}).forEach(k => n.setAttribute(k, attrs[k]));
        if (parent) parent.appendChild(n);
        return n;
    }
    function niceMax(v) {
        if (v <= 0) return 1;
        const p = Math.pow(10, Math.floor(Math.log10(v)));
        const n = v / p;
        return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * p;
    }
    /** Quebra o rótulo em até 2 linhas de ~maxChars. */
    function wrap(text, maxChars) {
        const words = String(text).split(/\s+/);
        const lines = [''];
        words.forEach(w => {
            const cur = lines[lines.length - 1];
            if ((cur + ' ' + w).trim().length <= maxChars) lines[lines.length - 1] = (cur + ' ' + w).trim();
            else if (lines.length < 2) lines.push(w);
            else lines[1] = (lines[1] + ' ' + w).trim();
        });
        return lines.map(l => (l.length > maxChars + 2 ? l.slice(0, maxChars) + '…' : l));
    }
    function legendHtml(items) {
        return '<div class="ifc-legend">' + items.map(s =>
            `<span><i style="background:${s.color}"></i>${String(s.name).replace(/[<>&]/g, '')}</span>`).join('') + '</div>';
    }

    function columns(container, o) {
        const labels = o.labels || [];
        const series = o.series || [];
        const mode = o.mode || 'grouped';
        const fmt = o.format || (v => String(Math.round(v * 10) / 10));
        container.innerHTML = '';
        if (!labels.length) { container.innerHTML = '<p class="ifc-empty">Sem dados ainda.</p>'; return; }

        const W = 560, H = o.height || 270, L = 44, R = 10, T = 14, B = 46;
        const iw = W - L - R, ih = H - T - B;
        const all = mode === 'overlay' ? series[0].values : series.flatMap(s => s.values);
        const top = Math.max(...all.map(v => v || 0));
        // integerTicks: contagens — o máximo vira múltiplo de 4, para as 4 marcas serem inteiras
        const max = o.max || (o.integerTicks ? Math.max(4, Math.ceil(top / 4) * 4) : niceMax(top));
        const y = v => T + ih - (Math.max(0, v || 0) / max) * ih;

        const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, class: 'ifc-svg', role: 'img', 'aria-label': o.ariaLabel || 'Gráfico de colunas' }, container);
        // grade tracejada + eixo Y
        for (let i = 0; i <= 4; i++) {
            const v = max * i / 4, yy = y(v);
            el('line', { x1: L, x2: W - R, y1: yy, y2: yy, class: i ? 'ifc-grid' : 'ifc-axis' }, svg);
            el('text', { x: L - 8, y: yy + 4, 'text-anchor': 'end', class: 'ifc-tick' }, svg).textContent = fmt(v);
        }
        if (o.yTitle) {
            el('text', { x: 12, y: T + ih / 2, transform: `rotate(-90 12 ${T + ih / 2})`, 'text-anchor': 'middle', class: 'ifc-tick' }, svg).textContent = o.yTitle;
        }

        const band = iw / labels.length;
        const maxChars = Math.max(6, Math.floor(band / 6.2));
        labels.forEach((label, i) => {
            const g = el('g', { class: 'ifc-col' + (o.onClick ? ' ifc-click' : '') + (o.selected === i ? ' ifc-sel' : '') }, svg);
            const x0 = L + band * i;
            if (o.selected === i) el('rect', { x: x0 + 2, y: T, width: band - 4, height: ih, rx: 6, class: 'ifc-selbg' }, g);

            if (mode === 'overlay') {
                const bw = Math.min(42, band * 0.56), bx = x0 + (band - bw) / 2;
                const tot = series[0].values[i] || 0, part = series[1].values[i] || 0;
                el('rect', { x: bx, y: T, width: bw, height: ih, rx: 7, fill: '#eef1f6' }, g);
                if (tot) el('rect', { x: bx, y: y(tot), width: bw, height: T + ih - y(tot), rx: 7, fill: series[0].color }, g);
                if (part) el('rect', { x: bx, y: y(part), width: bw, height: T + ih - y(part), rx: 7, fill: series[1].color }, g);
                el('title', {}, g).textContent = `${label}\n${series[0].name}: ${fmt(tot)}\n${series[1].name}: ${fmt(part)}`;
            } else {
                const n = series.length, gap = 3;
                const groupW = Math.min(band * 0.7, n * 30);
                const bw = (groupW - gap * (n - 1)) / n;
                series.forEach((s, k) => {
                    const v = s.values[i];
                    const bx = x0 + (band - groupW) / 2 + k * (bw + gap);
                    if (v) el('rect', { x: bx, y: y(v), width: bw, height: T + ih - y(v), rx: 3, fill: s.color }, g);
                });
                el('title', {}, g).textContent = label + '\n' + series.map(s => `${s.name}: ${fmt(s.values[i] || 0)}`).join('\n');
            }
            // rótulo do eixo X (até 2 linhas)
            const t = el('text', { x: x0 + band / 2, y: T + ih + 16, 'text-anchor': 'middle', class: 'ifc-xl' }, g);
            wrap(label, maxChars).forEach((line, j) => { el('tspan', { x: x0 + band / 2, dy: j ? 13 : 0 }, t).textContent = line; });
            // área de clique da coluna inteira
            if (o.onClick) {
                const hit = el('rect', { x: x0, y: T, width: band, height: ih + B - 6, fill: 'transparent', tabindex: 0, role: 'button',
                                         'aria-label': 'Ver análise de ' + label }, g);
                hit.addEventListener('click', () => o.onClick(i));
                hit.addEventListener('keydown', ev => { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); o.onClick(i); } });
            }
        });
        if (o.legend !== false) container.insertAdjacentHTML('beforeend', legendHtml(series));
    }

    function line(container, o) {
        const labels = (o.labels || []).map(String);
        const series = o.series || [];
        const format = o.format || (v => String(Math.round(v * 10) / 10));
        const values = series.flatMap(s => s.values || []).filter(v => v != null && Number.isFinite(Number(v)));

        container.innerHTML = '';
        if (!labels.length || !values.length) {
            const empty = document.createElement('p');
            empty.className = 'ifc-empty';
            empty.textContent = o.emptyMessage || 'Sem dados ainda.';
            container.appendChild(empty);
            return;
        }

        const W = 720, H = o.height || 270, L = 48, R = 20, T = 16, B = 34;
        const iw = W - L - R, ih = H - T - B;
        const min = o.min == null ? 0 : o.min;
        const max = o.max == null ? niceMax(Math.max(...values)) : o.max;
        const x = i => L + (labels.length === 1 ? iw / 2 : i * iw / (labels.length - 1));
        const y = v => T + ih - ((v - min) / (max - min || 1)) * ih;
        const svg = el('svg', {
            viewBox: `0 0 ${W} ${H}`,
            class: 'ifc-svg',
            role: 'img',
            'aria-label': o.ariaLabel || 'Gráfico de linhas',
        }, container);
        const axis = el('g', {}, svg);

        for (let i = 0; i <= 4; i++) {
            const value = min + (max - min) * i / 4;
            const yy = y(value);
            el('line', { x1: L, x2: W - R, y1: yy, y2: yy, class: i ? 'ifc-grid' : 'ifc-axis' }, svg);
            el('text', { x: L - 8, y: yy + 4, 'text-anchor': 'end', class: 'ifc-tick' }, axis).textContent = format(value);
        }
        labels.forEach((label, i) => {
            el('text', { x: x(i), y: H - 8, 'text-anchor': 'middle', class: 'ifc-xl' }, axis).textContent = label;
        });

        series.forEach(s => {
            let path = '';
            let connected = false;
            (s.values || []).forEach((rawValue, i) => {
                const value = Number(rawValue);
                if (rawValue == null || !Number.isFinite(value)) {
                    connected = false;
                    return;
                }
                path += `${connected ? 'L' : 'M'}${x(i)},${y(value)}`;
                connected = true;
            });
            if (path) {
                el('path', { d: path, fill: 'none', stroke: s.color, 'stroke-width': 2.5, 'stroke-linecap': 'round' }, svg);
            }

            (s.values || []).forEach((rawValue, i) => {
                const value = Number(rawValue);
                if (rawValue == null || !Number.isFinite(value)) return;
                const point = el('circle', { cx: x(i), cy: y(value), r: 4, fill: s.color }, svg);
                el('title', {}, point).textContent = `${labels[i]} — ${s.name}: ${format(value)}`;
            });
        });

        if (o.legend !== false) container.insertAdjacentHTML('beforeend', legendHtml(series));
    }

    function donut(container, o) {
        const items = (o.items || []).filter(it => it.value > 0);
        const total = items.reduce((s, it) => s + it.value, 0);
        container.innerHTML = '';
        if (!total) { container.innerHTML = '<p class="ifc-empty">Sem dados ainda.</p>'; return; }

        const S = 240, cx = S / 2, cy = S / 2, r = 78, w = 34;
        const wrapEl = document.createElement('div');
        wrapEl.className = 'ifc-donut' + (o.legend === 'right' ? ' ifc-donut-row' : '');
        container.appendChild(wrapEl);
        const svg = el('svg', { viewBox: `0 0 ${S} ${S}`, class: 'ifc-donut-svg', role: 'img', 'aria-label': o.ariaLabel || 'Gráfico de rosca' }, wrapEl);

        let a0 = -Math.PI / 2;
        const gapA = items.length > 1 ? 0.025 : 0;
        items.forEach(it => {
            const a = (it.value / total) * Math.PI * 2;
            const s = a0 + gapA / 2, e = a0 + a - gapA / 2;
            const large = e - s > Math.PI ? 1 : 0;
            const p = (ang, rad) => [cx + rad * Math.cos(ang), cy + rad * Math.sin(ang)];
            const [x1, y1] = p(s, r + w / 2), [x2, y2] = p(e, r + w / 2), [x3, y3] = p(e, r - w / 2), [x4, y4] = p(s, r - w / 2);
            const path = items.length === 1
                ? `M${cx},${cy - r - w / 2} A${r + w / 2},${r + w / 2} 0 1 1 ${cx - 0.01},${cy - r - w / 2} L${cx - 0.01},${cy - r + w / 2} A${r - w / 2},${r - w / 2} 0 1 0 ${cx},${cy - r + w / 2} Z`
                : `M${x1},${y1} A${r + w / 2},${r + w / 2} 0 ${large} 1 ${x2},${y2} L${x3},${y3} A${r - w / 2},${r - w / 2} 0 ${large} 0 ${x4},${y4} Z`;
            const seg = el('path', { d: path, fill: it.color, class: 'ifc-seg' }, svg);
            el('title', {}, seg).textContent = `${it.label}: ${it.value} (${Math.round(it.value / total * 100)}%)`;
            if (o.callouts) {
                const mid = a0 + a / 2;
                const [lx, ly] = p(mid, r + w / 2 + 14);
                el('text', { x: lx, y: ly + 4, 'text-anchor': Math.cos(mid) >= 0 ? 'start' : 'end', class: 'ifc-callout', fill: it.color }, svg).textContent = it.value;
            }
            a0 += a;
        });
        if (o.centerValue != null) {
            el('text', { x: cx, y: cy + 4, 'text-anchor': 'middle', class: 'ifc-center-v' }, svg).textContent = o.centerValue;
            el('text', { x: cx, y: cy + 24, 'text-anchor': 'middle', class: 'ifc-center-l' }, svg).textContent = o.centerLabel || '';
        }
        const leg = document.createElement('ul');
        leg.className = 'ifc-dlegend';
        leg.innerHTML = items.map(it => `<li><i style="background:${it.color}"></i><span>${String(it.label).replace(/[<>&]/g, '')}</span>
            <b>${it.value} <small>(${Math.round(it.value / total * 100)}%)</small></b></li>`).join('');
        wrapEl.appendChild(leg);
    }

    window.IfrCharts = { columns, line, donut };
})();
