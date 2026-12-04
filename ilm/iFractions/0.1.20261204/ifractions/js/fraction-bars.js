/**
 * Fraction Bars — renderizador leve de barras de fração para o chat do Tutor IA
 * LInE - Free Education, Private Data
 *
 * SVG inline autocontido (sem D3 nem o motor de jogo bespoke de gameMechanics.js —
 * nenhum dos dois está garantido disponível em todas as páginas que hospedam o chat,
 * e o motor de jogo exige canvas/preloader próprios, impraticável numa bolha de chat).
 * As cores abaixo espelham intencionalmente js/globals/globals_tokens.js (não são
 * importadas de lá, para não acoplar este widget ao motor de jogo).
 *
 * Recebe o `visual_data` retornado por TutorIa_service::chat() (espelha
 * app/application/libraries/domain/ExerciseReconstructor.php::er_parse()):
 *   bars_sum:         {type, game_name, game_mode, operator, denominators: [d1, d2, ...]}
 *   bars_equivalence: {type, game_name, game_mode, bar_a: {num, den}, bar_b: {num, den}}
 *   fraction_product, fraction_division, coordinate_plane, mixed_conversion
 */
(function () {
    'use strict';

    var COLORS = {
        plus:  { fill: '#79d2a1', fillEmpty: '#e8f5ee', stroke: '#00804d' },
        minus: { fill: '#d27979', fillEmpty: '#faeaea', stroke: '#b30000' },
        mixed: { fill: '#92b3e8', fillEmpty: '#eaf0fb', stroke: '#003cb3' },
        equiv: { fill: '#92b3e8', fillEmpty: '#eaf0fb', stroke: '#003cb3' },
    };
    var BAR_WIDTH = 220;
    var BAR_HEIGHT = 32;
    var BAR_GAP = 14;
    var LABEL_WIDTH = 56;
    var FONT = '13px Arial, sans-serif';

    function svgEl(tag, attrs) {
        var el = document.createElementNS('http://www.w3.org/2000/svg', tag);
        for (var k in attrs) { el.setAttribute(k, attrs[k]); }
        return el;
    }

    /** Uma barra: retângulo dividido em `den` partes iguais, `num` delas preenchidas. */
    function drawBar(svg, y, num, den, palette) {
        var x0 = LABEL_WIDTH;
        var segW = BAR_WIDTH / den;

        svg.appendChild(svgEl('rect', {
            x: x0, y: y, width: BAR_WIDTH, height: BAR_HEIGHT,
            fill: palette.fillEmpty, stroke: palette.stroke, 'stroke-width': 2,
        }));
        for (var i = 0; i < num; i++) {
            svg.appendChild(svgEl('rect', {
                x: x0 + i * segW, y: y, width: segW, height: BAR_HEIGHT,
                fill: palette.fill, stroke: palette.stroke, 'stroke-width': 1,
            }));
        }
        for (var d = 1; d < den; d++) {
            svg.appendChild(svgEl('line', {
                x1: x0 + d * segW, y1: y, x2: x0 + d * segW, y2: y + BAR_HEIGHT,
                stroke: palette.stroke, 'stroke-width': 1, opacity: 0.6,
            }));
        }

        var label = svgEl('text', {
            x: x0 - 10, y: y + BAR_HEIGHT / 2 + 5, 'text-anchor': 'end',
            'font-family': 'Arial, sans-serif', 'font-size': '14', 'font-weight': 'bold',
            fill: palette.stroke,
        });
        label.textContent = num + '/' + den;
        svg.appendChild(label);
    }

    function renderBarsSum(container, data) {
        var denominators = (data.denominators || []).slice(0, 6); // limite defensivo de tamanho
        if (!denominators.length) return;

        var palette = COLORS[data.operator] || COLORS.mixed;
        var height = denominators.length * (BAR_HEIGHT + BAR_GAP) - BAR_GAP + 10;
        var svg = svgEl('svg', {
            width: LABEL_WIDTH + BAR_WIDTH + 10, height: height,
            viewBox: '0 0 ' + (LABEL_WIDTH + BAR_WIDTH + 10) + ' ' + height,
        });
        denominators.forEach(function (den, i) {
            drawBar(svg, i * (BAR_HEIGHT + BAR_GAP) + 5, 1, den, palette);
        });
        container.appendChild(svg);
    }

    function renderBarsEquivalence(container, data) {
        var a = data.bar_a, b = data.bar_b;
        if (!a || !b || !a.den || !b.den) return;

        var palette = COLORS.equiv;
        var height = 2 * (BAR_HEIGHT + BAR_GAP) - BAR_GAP + 10;
        var svg = svgEl('svg', {
            width: LABEL_WIDTH + BAR_WIDTH + 10, height: height,
            viewBox: '0 0 ' + (LABEL_WIDTH + BAR_WIDTH + 10) + ' ' + height,
        });
        drawBar(svg, 5, a.num, a.den, palette);
        drawBar(svg, BAR_HEIGHT + BAR_GAP + 5, b.num, b.den, palette);
        container.appendChild(svg);
    }

    function renderFractionProduct(container, data) {
        var a = data.factor_a, b = data.factor_b, result = data.result;
        if (!a || !b || !result) return;
        var height = 3 * (BAR_HEIGHT + BAR_GAP) - BAR_GAP + 10;
        var svg = svgEl('svg', {
            width: LABEL_WIDTH + BAR_WIDTH + 10, height: height,
            viewBox: '0 0 ' + (LABEL_WIDTH + BAR_WIDTH + 10) + ' ' + height,
        });
        drawBar(svg, 5, a.num, a.den, COLORS.plus);
        drawBar(svg, BAR_HEIGHT + BAR_GAP + 5, b.num, b.den, COLORS.plus);
        drawBar(svg, 2 * (BAR_HEIGHT + BAR_GAP) + 5, result.num, result.den, COLORS.equiv);
        container.appendChild(svg);
    }

    function renderFractionDivision(container, data) {
        if (!data.dividend) return;
        var svg = svgEl('svg', { width: 360, height: 74, viewBox: '0 0 360 74' });
        var dividend = data.dividend.num + '/' + data.dividend.den;
        var divisor = data.game_mode === 'a'
            ? data.divisor.num + '/' + data.divisor.den
            : String(data.groups);
        var equation = dividend + ' ÷ ' + divisor;
        var answer = data.game_mode === 'a'
            ? 'Peças selecionadas: ' + data.selected + ' (alvo: ' + data.groups + ')'
            : 'Partes selecionadas: ' + data.selected;
        [equation, answer].forEach(function (text, i) {
            var label = svgEl('text', {
                x: 180, y: 29 + i * 30, 'text-anchor': 'middle',
                'font-family': 'Arial, sans-serif', 'font-size': i ? '13' : '18',
                'font-weight': i ? 'normal' : 'bold', fill: '#003cb3',
            });
            label.textContent = text;
            svg.appendChild(label);
        });
        container.appendChild(svg);
    }

    function renderCoordinatePlane(container, data) {
        if (!data.target || !data.answer || !data.denominator) return;
        var width = 220, height = 180, pad = 22;
        var min = Math.min(data.target.x, data.target.y, data.answer.x, data.answer.y) < 0 ? -2 : 0;
        var max = min < 0 ? 2 : 4;
        var span = max - min;
        var point = function (v, axis) {
            var value = v / data.denominator;
            return axis === 'x'
                ? pad + ((value - min) / span) * (width - 2 * pad)
                : height - pad - ((value - min) / span) * (height - 2 * pad);
        };
        var svg = svgEl('svg', {
            width: width, height: height,
            viewBox: '0 0 ' + width + ' ' + height,
        });
        var stepX = (width - 2 * pad) / 8;
        var stepY = (height - 2 * pad) / 8;
        for (var i = 0; i <= 8; i++) {
            var x = pad + i * stepX, y = pad + i * stepY;
            svg.appendChild(svgEl('line', { x1: x, y1: pad, x2: x, y2: height - pad, stroke: '#d8dde6' }));
            svg.appendChild(svgEl('line', { x1: pad, y1: y, x2: width - pad, y2: y, stroke: '#d8dde6' }));
        }
        var xAxis = point(0, 'x'), yAxis = point(0, 'y');
        svg.appendChild(svgEl('line', { x1: pad, y1: yAxis, x2: width - pad, y2: yAxis, stroke: '#333', 'stroke-width': 2 }));
        svg.appendChild(svgEl('line', { x1: xAxis, y1: pad, x2: xAxis, y2: height - pad, stroke: '#333', 'stroke-width': 2 }));
        [
            { value: data.target, color: '#00804d', radius: 5 },
            { value: data.answer, color: '#b30000', radius: 3 },
        ].forEach(function (mark) {
            svg.appendChild(svgEl('circle', {
                cx: point(mark.value.x, 'x'), cy: point(mark.value.y, 'y'),
                r: mark.radius, fill: mark.color,
            }));
        });
        container.appendChild(svg);
    }

    function renderMixedConversion(container, data) {
        if (!data.improper) return;
        var svg = svgEl('svg', { width: 300, height: 70, viewBox: '0 0 300 70' });
        var answer = data.remainder === null
            ? String(data.answer)
            : data.answer + ' ' + data.remainder + '/' + data.improper.den;
        var text = data.game_mode === 'a'
            ? data.improper.num + '/' + data.improper.den + '  →  ' + answer
            : answer + '  →  ' + data.improper.num + '/' + data.improper.den;
        var label = svgEl('text', {
            x: 150, y: 40, 'text-anchor': 'middle',
            'font-family': 'Arial, sans-serif', 'font-size': '18', 'font-weight': 'bold', fill: '#003cb3',
        });
        label.textContent = text;
        svg.appendChild(label);
        container.appendChild(svg);
    }

    /** @param {HTMLElement} containerEl @param {object} visualData (er_parse() shape) */
    window.renderFractionBars = function (containerEl, visualData) {
        if (!containerEl || !visualData) return;
        containerEl.innerHTML = '';
        if (visualData.type === 'bars_sum') {
            renderBarsSum(containerEl, visualData);
        } else if (visualData.type === 'bars_equivalence') {
            renderBarsEquivalence(containerEl, visualData);
        } else if (visualData.type === 'fraction_product') {
            renderFractionProduct(containerEl, visualData);
        } else if (visualData.type === 'fraction_division') {
            renderFractionDivision(containerEl, visualData);
        } else if (visualData.type === 'coordinate_plane') {
            renderCoordinatePlane(containerEl, visualData);
        } else if (visualData.type === 'mixed_conversion') {
            renderMixedConversion(containerEl, visualData);
        }
    };
})();
