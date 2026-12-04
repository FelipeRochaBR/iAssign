/**
 * Figuras de apoio do Tutor IA (SVG) — o aluno olha a figura para compreender e responder.
 * LInE - Free Education, Private Data
 *
 * Seguem o estilo das figuras do livro de frações (inteiros divididos em partes iguais: barras e
 * círculos, faixas que se cruzam, fita, reta/plano) e as cores dos jogos do sistema. Duas famílias:
 *
 *   renderTutorFigure(el, spec)      figura de CONCEITO, com números de exemplo (não são os do exercício):
 *       parts   {shape: 'bar'|'circle', den, num}        partes iguais e partes pintadas
 *       sum     {a:{n,d}, b:{n,d}}                       duas frações e a grade de partes do mesmo tamanho
 *       equiv   {a:{n,d}, b:{n,d}}                       duas barras que cobrem a mesma parte
 *       area    {a:{n,d}, c:{n,d}}                       colunas a/b × linhas c/d: o cruzamento
 *       ribbon  {a:{n,d}, c:{n,d}}                       fita a/b e fatias c/d
 *       plane   {den, x, y}                              plano com ponto (x/den, y/den)
 *       mixed   {n, d}                                   n partes de tamanho 1/d em barras inteiras
 *
 *   renderTutorExercise(el, data)    figura do EXERCÍCIO que o aluno errou, a partir de er_parse()
 *       SEM a resposta certa: mostra o que o jogo mostrou (as faixas, a fita, o mapa, as barras),
 *       nunca o resultado. Tipos sem figura própria caem em js/fraction-bars.js.
 */
(function () {
    'use strict';

    var C = { blue: '#2f6fb5', blueLight: '#cfe0f5', green: '#2e9e5b', greenLight: '#cdeedb', orange: '#e09800', ink: '#1a2b4a', grid: '#c9d3e3', soft: '#eef3fb', red: '#c0392b' };
    var NS = 'http://www.w3.org/2000/svg';

    function el(tag, attrs, parent) {
        var n = document.createElementNS(NS, tag);
        for (var k in attrs) n.setAttribute(k, attrs[k]);
        if (parent) parent.appendChild(n);
        return n;
    }
    function text(svg, s, x, y, size, color, anchor, weight) {
        var t = el('text', { x: x, y: y, 'font-family': 'Arial, sans-serif', 'font-size': size || 13, fill: color || C.ink, 'text-anchor': anchor || 'middle', 'font-weight': weight || 'bold' }, svg);
        t.textContent = s;
        return t;
    }
    function svgBox(container, w, h) {
        var svg = el('svg', { width: w, height: h, viewBox: '0 0 ' + w + ' ' + h, role: 'img' });
        container.innerHTML = '';
        container.appendChild(svg);
        return svg;
    }
    function frac(f) { return f.n + '/' + f.d; }

    /** Barra dividida em `den` partes iguais com `num` pintadas. */
    function bar(svg, x, y, w, h, den, num, fill, line) {
        el('rect', { x: x, y: y, width: w, height: h, fill: '#fff', stroke: line || C.ink, 'stroke-width': 2 }, svg);
        for (var i = 0; i < den; i++) {
            el('rect', { x: x + (i * w) / den, y: y, width: w / den, height: h, fill: i < num ? (fill || C.blueLight) : '#fff', stroke: line || C.ink, 'stroke-width': 1 }, svg);
        }
        el('rect', { x: x, y: y, width: w, height: h, fill: 'none', stroke: line || C.ink, 'stroke-width': 2 }, svg);
    }

    /** Círculo (pizza) com `den` fatias e `num` pintadas. */
    function pie(svg, cx, cy, r, den, num, fill) {
        el('circle', { cx: cx, cy: cy, r: r, fill: '#fff', stroke: C.ink, 'stroke-width': 2 }, svg);
        for (var i = 0; i < den; i++) {
            var a0 = (i / den) * Math.PI * 2 - Math.PI / 2, a1 = ((i + 1) / den) * Math.PI * 2 - Math.PI / 2;
            var d = 'M ' + cx + ' ' + cy + ' L ' + (cx + r * Math.cos(a0)) + ' ' + (cy + r * Math.sin(a0)) +
                ' A ' + r + ' ' + r + ' 0 ' + (den === 1 ? 1 : 0) + ' 1 ' + (cx + r * Math.cos(a1)) + ' ' + (cy + r * Math.sin(a1)) + ' Z';
            el('path', { d: d, fill: i < num ? (fill || C.blueLight) : '#fff', stroke: C.ink, 'stroke-width': 1.5 }, svg);
        }
    }

    // ── Figuras de conceito ────────────────────────────────────────────────────
    var concept = {
        parts: function (el0, s) {
            var svg = svgBox(el0, 300, 140);
            if (s.shape === 'circle') {
                pie(svg, 150, 58, 50, s.den, s.num, C.blueLight);
            } else {
                bar(svg, 30, 34, 240, 44, s.den, s.num, C.blueLight);
            }
            text(svg, s.den + ' partes iguais', 150, 132, 12, C.ink, 'middle', 'normal');
        },
        sum: function (el0, s) {
            var svg = svgBox(el0, 340, 170);
            var a = s.a, b = s.b, common = a.d * b.d / gcd(a.d, b.d);
            text(svg, frac(a), 34, 38, 14, C.blue, 'end');
            bar(svg, 44, 20, 270, 28, a.d, a.n, C.blueLight, C.blue);
            text(svg, frac(b), 34, 82, 14, C.green, 'end');
            bar(svg, 44, 64, 270, 28, b.d, b.n, C.greenLight, C.green);
            bar(svg, 44, 116, 270, 28, common, 0, '#fff', C.ink);
            text(svg, '?', 34, 135, 14, C.orange, 'end');
            text(svg, 'partes do mesmo tamanho (' + common + ')', 179, 162, 11, C.ink, 'middle', 'normal');
        },
        equiv: function (el0, s) {
            var svg = svgBox(el0, 340, 130);
            text(svg, frac(s.a), 34, 38, 14, C.blue, 'end');
            bar(svg, 44, 20, 270, 32, s.a.d, s.a.n, C.blueLight, C.blue);
            text(svg, frac(s.b), 34, 90, 14, C.green, 'end');
            bar(svg, 44, 72, 270, 32, s.b.d, s.b.n, C.greenLight, C.green);
            var x = 44 + (270 * s.a.n) / s.a.d;
            el('line', { x1: x, y1: 14, x2: x, y2: 110, stroke: C.orange, 'stroke-width': 2, 'stroke-dasharray': '4 3' }, svg);
        },
        area: function (el0, s) { drawArea(el0, s.a, s.c, true); },
        ribbon: function (el0, s) {
            var svg = svgBox(el0, 340, 140);
            text(svg, frac(s.a), 34, 38, 14, C.blue, 'end');
            bar(svg, 44, 20, 270 * (s.a.n / s.a.d), 30, s.a.n, s.a.n, C.blueLight, C.blue);
            var sliceW = 270 * (s.c.n / s.c.d), n = Math.floor((s.a.n / s.a.d) / (s.c.n / s.c.d) + 1e-9);
            text(svg, frac(s.c), 34, 92, 14, C.green, 'end');
            for (var i = 0; i < 4; i++) {
                if (44 + (i + 1) * sliceW > 44 + 270 * 1.02) break;
                el('rect', { x: 44 + i * sliceW, y: 74, width: sliceW, height: 30, fill: C.greenLight, stroke: C.green, 'stroke-width': 2 }, svg);
            }
            el('line', { x1: 44 + 270 * (s.a.n / s.a.d), y1: 12, x2: 44 + 270 * (s.a.n / s.a.d), y2: 112, stroke: C.red, 'stroke-width': 2 }, svg);
            text(svg, 'quantas fatias cabem até a linha vermelha?', 179, 132, 11, C.ink, 'middle', 'normal');
        },
        plane: function (el0, s) { drawPlane(el0, s.den, s.x, s.y, true, false); },
        mixed: function (el0, s) { drawMixed(el0, s.n, s.d, true); },
    };

    function gcd(a, b) { return b ? gcd(b, a % b) : Math.abs(a); }

    /** Colunas a/b (azul) × linhas c/d (verde); o cruzamento em laranja só se `showOverlap`. */
    function drawArea(container, a, c, showOverlap) {
        var size = 150, x0 = 100, y0 = 14;
        var svg = svgBox(container, 340, 190);
        var cw = size / a.d, rh = size / c.d;
        for (var i = 0; i < a.d; i++) {
            for (var j = 0; j < c.d; j++) {
                var col = i < a.n, row = j >= c.d - c.n;
                var fill = col && row && showOverlap ? C.orange : (col ? C.blueLight : (row ? C.greenLight : '#fff'));
                if (col && row && showOverlap) fill = C.orange;
                el('rect', { x: x0 + i * cw, y: y0 + j * rh, width: cw, height: rh, fill: fill, 'fill-opacity': col && row ? 1 : (col || row ? .75 : 1), stroke: C.grid, 'stroke-width': 1 }, svg);
            }
        }
        el('rect', { x: x0, y: y0, width: size, height: size, fill: 'none', stroke: C.ink, 'stroke-width': 2 }, svg);
        text(svg, frac(a), x0 + (size * a.n) / a.d / 2, y0 + size + 18, 14, C.blue);
        text(svg, frac(c), x0 - 8, y0 + size - (size * c.n) / c.d / 2 + 5, 14, C.green, 'end');
        text(svg, a.d * c.d + ' quadradinhos no inteiro', x0 + size / 2, y0 + size + 36, 11, C.ink, 'middle', 'normal');
    }

    /** Plano com o inteiro dividido em `den` partes por unidade; ponto (x/den, y/den) opcional. */
    function drawPlane(container, den, x, y, withPoint, hideCoords) {
        var u = 44, left = 34, top = 12, units = 4, w = left + u * units + 16, h = top + u * units + 30;
        var svg = svgBox(container, w, h);
        var step = u / den;
        for (var i = 0; i <= units * den; i++) {
            el('line', { x1: left + i * step, y1: top, x2: left + i * step, y2: top + u * units, stroke: C.grid, 'stroke-width': i % den === 0 ? 1.2 : .6 }, svg);
            el('line', { x1: left, y1: top + i * step, x2: left + u * units, y2: top + i * step, stroke: C.grid, 'stroke-width': i % den === 0 ? 1.2 : .6 }, svg);
        }
        el('line', { x1: left, y1: top + u * units, x2: left + u * units + 10, y2: top + u * units, stroke: C.ink, 'stroke-width': 2.5 }, svg);
        el('line', { x1: left, y1: top - 6, x2: left, y2: top + u * units, stroke: C.ink, 'stroke-width': 2.5 }, svg);
        for (var k = 0; k <= units; k++) {
            text(svg, k, left + k * u, top + u * units + 16, 11, C.ink);
            text(svg, k, left - 10, top + u * units - k * u + 4, 11, C.ink, 'end');
        }
        if (withPoint) {
            var px = left + (x / den) * u, py = top + u * units - (y / den) * u;
            if (!hideCoords) {
                el('line', { x1: px, y1: py, x2: px, y2: top + u * units, stroke: C.orange, 'stroke-width': 1.5, 'stroke-dasharray': '4 3' }, svg);
                el('line', { x1: px, y1: py, x2: left, y2: py, stroke: C.orange, 'stroke-width': 1.5, 'stroke-dasharray': '4 3' }, svg);
            }
            el('circle', { cx: px, cy: py, r: 6, fill: C.red, stroke: '#fff', 'stroke-width': 2 }, svg);
        }
        text(svg, 'cada unidade tem ' + den + ' partes', left + (u * units) / 2, h - 2, 11, C.ink, 'middle', 'normal');
    }

    /** n partes de tamanho 1/d, em barras inteiras de d partes. */
    function drawMixed(container, n, d, withLabel) {
        var bars = Math.max(1, Math.ceil(n / d)), bh = 24, gap = 10, w = 200;
        var svg = svgBox(container, 300, bars * (bh + gap) + 22);
        for (var b = 0; b < bars; b++) {
            var painted = Math.max(0, Math.min(d, n - b * d));
            bar(svg, 50, 6 + b * (bh + gap), w, bh, d, painted, C.greenLight, C.green);
        }
        if (withLabel) text(svg, 'barras de ' + d + ' partes', 150, bars * (bh + gap) + 16, 11, C.ink, 'middle', 'normal');
    }

    // ── Figuras do exercício errado (sem a resposta) ───────────────────────────
    var exercise = {
        fraction_product: function (el0, v) {
            drawArea(el0, { n: v.factor_a.num, d: v.factor_a.den }, { n: v.factor_b.num, d: v.factor_b.den }, false);
        },
        fraction_division: function (el0, v) {
            var svg = svgBox(el0, 340, 120);
            var a = v.dividend;
            text(svg, a.num + '/' + a.den, 34, 38, 14, C.blue, 'end');
            bar(svg, 44, 20, 270 * (a.num / a.den), 30, a.num, a.num, C.blueLight, C.blue);
            if (v.game_mode === 'a' && v.divisor) {
                var sw = 270 * (v.divisor.num / v.divisor.den);
                text(svg, v.divisor.num + '/' + v.divisor.den, 34, 92, 14, C.green, 'end');
                for (var i = 0; i < 5; i++) { if (44 + (i + 1) * sw > 44 + 270 * 1.05) break; el('rect', { x: 44 + i * sw, y: 74, width: sw, height: 28, fill: C.greenLight, stroke: C.green, 'stroke-width': 2 }, svg); }
                el('line', { x1: 44 + 270 * (a.num / a.den), y1: 12, x2: 44 + 270 * (a.num / a.den), y2: 108, stroke: C.red, 'stroke-width': 2 }, svg);
            } else {
                text(svg, 'repartida em ' + v.groups, 179, 80, 13, C.green, 'middle');
            }
        },
        coordinate_plane: function (el0, v) {
            var d = v.denominator;
            if (v.game_mode === 'a') drawPlane(el0, d, v.answer.x, v.answer.y, true, true);   // o ponto que o aluno marcou (sem o gabarito)
            else drawPlane(el0, d, v.target.x, v.target.y, true, true);                      // o tesouro do mapa (sem as coordenadas)
        },
        mixed_conversion: function (el0, v) {
            drawMixed(el0, v.improper.num, v.improper.den, true);
        },
    };

    window.renderTutorFigure = function (container, spec) {
        if (!container || !spec || !concept[spec.type]) return false;
        concept[spec.type](container, spec);
        return true;
    };

    window.renderTutorExercise = function (container, data) {
        if (!container || !data) return false;
        if (exercise[data.type]) { exercise[data.type](container, data); return true; }
        if (typeof window.renderFractionBars === 'function') { window.renderFractionBars(container, data); return true; }
        return false;
    };
})();
