/******************************
 * Botões e textos do menu dos jogos novos:
 *   squareThree (multiplicação), squareFour (divisão), planeOne (plano cartesiano), mixedOne (números mistos).
 *
 * Os botões têm o mesmo formato dos que já existem em assets/img/icons_menu/:
 *   - jogo:      130×119, fundo branco, borda azul #385D8A (game_4 … game_7)
 *   - modo:      260×119, 2 quadros — cinza (não escolhido) | colorido (escolhido) (mode_7 … mode_14)
 *   - operação:  260×120, 2 quadros iguais aos de operation_plus etc. (operation_times …)
 * São desenhados aqui em canvas e guardados no mesmo cache do jogo (game.image / game.sprite),
 * então o menu os trata como qualquer outra imagem.
 *
 * Também instala os textos do menu (ngInstallLang) no idioma escolhido, em game.lang.
 * Carregar DEPOIS de gameMechanics.js.
 ******************************/
(function () {
  'use strict';

  const BLUE = '#385D8A';
  const GRAY = '#6b6b6b';

  /** Paleta do botão escolhido (colorido) e do não escolhido (cinza), como nos ícones existentes. */
  const palette = (on) =>
    on
      ? { line: BLUE, a: '#2f6fb5', b: '#2e9e5b', c: '#e09800', ink: '#1a2b4a', soft: '#9fb3d1', fill: '#eef3fb' }
      : { line: GRAY, a: '#a3a3a3', b: '#b8b8b8', c: '#acacac', ink: '#7a7a7a', soft: '#d0d0d0', fill: '#f2f2f2' };

  const make = (w, h) => {
    const cv = document.createElement('canvas');
    cv.width = w;
    cv.height = h;
    return cv;
  };

  const roundRect = (c, x, y, w, h, r) => {
    c.beginPath();
    c.moveTo(x + r, y);
    c.arcTo(x + w, y, x + w, y + h, r);
    c.arcTo(x + w, y + h, x, y + h, r);
    c.arcTo(x, y + h, x, y, r);
    c.arcTo(x, y, x + w, y, r);
    c.closePath();
  };

  const frame = (c, ox, w, h, p) => {
    roundRect(c, ox + 1.5, 1.5, w - 3, h - 3, 16);
    c.fillStyle = '#ffffff';
    c.fill();
    c.lineWidth = 3;
    c.strokeStyle = p.line;
    c.stroke();
  };

  const write = (c, s, x, y, size, color, weight) => {
    c.font = `${weight || 'bold'} ${size}px Arial, sans-serif`;
    c.fillStyle = color;
    c.textAlign = 'center';
    c.textBaseline = 'middle';
    c.fillText(s, x, y);
  };

  const box = (c, x, y, w, h, fill, line, lw) => {
    if (fill) { c.fillStyle = fill; c.fillRect(x, y, w, h); }
    if (line) { c.lineWidth = lw || 1.5; c.strokeStyle = line; c.strokeRect(x, y, w, h); }
  };

  /* ───────────────────────── desenhos (centrados em cx, cy; ~64×64) ───────────────────────── */
  const pic = {
    // área: faixas azul (colunas) e verde (linhas) cruzam-se na região laranja
    squareThree: (c, cx, cy, p, v) => {
      const n = 4, s = 15, x0 = cx - (n * s) / 2, y0 = cy - (n * s) / 2;
      for (let i = 0; i < n; i++) {
        for (let j = 0; j < n; j++) {
          const col = i < 3, row = j >= 2;
          c.globalAlpha = col && row ? 1 : col || row ? 0.4 : 1;
          box(c, x0 + i * s, y0 + j * s, s, s, col && row ? p.c : col ? p.a : row ? p.b : '#ffffff', p.soft, 1);
        }
      }
      c.globalAlpha = 1;
      box(c, x0, y0, n * s, n * s, null, p.ink, 2);
      if (v === 'b') write(c, '?', x0 + 2.5 * s, y0 + 2.5 * s, 22, '#ffffff');
    },
    // fita dividida em fatias
    squareFour: (c, cx, cy, p, v) => {
      const w = 60, h = 15, x0 = cx - w / 2;
      for (let i = 0; i < 6; i++) box(c, x0 + (i * w) / 6, cy - 24, w / 6, h, i < 5 ? p.a : '#ffffff', p.ink, 1.5);
      if (v === 'a') {
        write(c, '÷', cx, cy + 2, 20, p.c);
        for (let i = 0; i < 3; i++) box(c, x0 + i * 20, cy + 14, 20, h, p.b, p.ink, 1.5);
      } else {
        for (let g = 0; g < 2; g++) {
          c.strokeStyle = p.c; c.lineWidth = 3;
          c.beginPath(); c.moveTo(x0 + g * 30 + 2, cy + 2); c.lineTo(x0 + g * 30 + 28, cy + 2); c.stroke();
        }
        write(c, '?', cx - 15, cy + 22, 16, p.ink);
        write(c, '?', cx + 15, cy + 22, 16, p.ink);
      }
    },
    // plano com eixos, pontos e bandeira
    planeOne: (c, cx, cy, p, v) => {
      const s = 12, n = 5, x0 = cx - (n * s) / 2, y0 = cy - (n * s) / 2;
      c.strokeStyle = p.soft; c.lineWidth = 1;
      for (let i = 0; i <= n; i++) {
        c.beginPath(); c.moveTo(x0 + i * s, y0); c.lineTo(x0 + i * s, y0 + n * s); c.stroke();
        c.beginPath(); c.moveTo(x0, y0 + i * s); c.lineTo(x0 + n * s, y0 + i * s); c.stroke();
      }
      c.strokeStyle = p.ink; c.lineWidth = 2.5;
      c.beginPath(); c.moveTo(x0 + s, y0 - 4); c.lineTo(x0 + s, y0 + n * s); c.lineTo(x0 + n * s + 4, y0 + n * s); c.stroke();
      const px = x0 + 3.5 * s, py = y0 + 1.5 * s;
      if (v === 'b') {
        c.setLineDash([3, 3]); c.strokeStyle = p.c; c.lineWidth = 2;
        c.beginPath(); c.moveTo(px, py); c.lineTo(px, y0 + n * s); c.moveTo(px, py); c.lineTo(x0 + s, py); c.stroke();
        c.setLineDash([]);
        c.fillStyle = p.c; c.beginPath(); c.arc(px, py, 5, 0, Math.PI * 2); c.fill();
        write(c, '?', px, y0 + n * s + 9, 12, p.ink);
      } else {
        c.strokeStyle = p.ink; c.lineWidth = 2;
        c.beginPath(); c.moveTo(px, py + 7); c.lineTo(px, py - 14); c.stroke();
        c.fillStyle = p.c; c.beginPath(); c.moveTo(px, py - 14); c.lineTo(px + 14, py - 9); c.lineTo(px, py - 4); c.closePath(); c.fill();
      }
    },
    // barras de chocolate: 1 inteira + partes
    mixedOne: (c, cx, cy, p, v) => {
      const w = 56, h = 14;
      for (let r = 0; r < 3; r++) {
        const y = cy - 27 + r * 19, parts = r < 2 ? 4 : 4, painted = r < 2 ? 4 : 3;
        for (let i = 0; i < parts; i++) box(c, cx - w / 2 + (i * w) / parts, y, w / parts, h, i < painted ? p.a : '#ffffff', p.ink, 1.5);
      }
      if (v === 'b') write(c, '?', cx + 38, cy, 16, p.c);
    },
  };

  /* ───────────────────────── botões ───────────────────────── */
  const gameIcon = (name, variant) => {
    const cv = make(130, 119);
    const c = cv.getContext('2d');
    const p = palette(true);
    frame(c, 0, 130, 119, p);
    pic[name](c, 65, 60, p, variant);
    return cv;
  };

  const modeSprite = (name, label) => {
    const cv = make(260, 119);
    const c = cv.getContext('2d');
    [false, true].forEach((on, i) => {
      const p = palette(on);
      frame(c, i * 130, 130, 119, p);
      pic[name](c, i * 130 + 65, 54, p, label);
      write(c, label.toUpperCase(), i * 130 + 65, 106, 13, p.ink);
    });
    cv.frames = 2;
    return cv;
  };

  const opSprite = (draw) => {
    const cv = make(260, 120);
    const c = cv.getContext('2d');
    [false, true].forEach((on, i) => {
      const p = palette(on);
      frame(c, i * 130, 130, 120, p);
      draw(c, i * 130 + 65, 60, p);
    });
    cv.frames = 2;
    return cv;
  };

  const quadrants = (c, cx, cy, p, all) => {
    const s = 34;
    c.fillStyle = p.b; c.globalAlpha = 0.45;
    c.fillRect(cx, cy - s, s, s);
    if (all) { c.fillRect(cx - s, cy - s, s, s); c.fillRect(cx - s, cy, s, s); c.fillRect(cx, cy, s, s); }
    c.globalAlpha = 1;
    c.strokeStyle = p.ink; c.lineWidth = 3;
    c.beginPath(); c.moveTo(cx - s - 6, cy); c.lineTo(cx + s + 6, cy); c.moveTo(cx, cy - s - 6); c.lineTo(cx, cy + s + 6); c.stroke();
  };

  const install = () => {
    if (typeof game === 'undefined' || !game.image || !game.sprite) return false;
    game.image.game_4 = gameIcon('squareThree', 'a'); // Quadriláteros III
    game.image.game_5 = gameIcon('squareFour', 'a'); // Quadriláteros IV
    game.image.game_6 = gameIcon('planeOne', 'a'); // Plano I
    game.image.game_7 = gameIcon('mixedOne', 'a'); // Misto I

    game.sprite.mode_7 = modeSprite('squareThree', 'a');
    game.sprite.mode_8 = modeSprite('squareThree', 'b');
    game.sprite.mode_9 = modeSprite('squareFour', 'a');
    game.sprite.mode_10 = modeSprite('squareFour', 'b');
    game.sprite.mode_11 = modeSprite('planeOne', 'a');
    game.sprite.mode_12 = modeSprite('planeOne', 'b');
    game.sprite.mode_13 = modeSprite('mixedOne', 'a');
    game.sprite.mode_14 = modeSprite('mixedOne', 'b');

    game.sprite.operation_times = opSprite((c, x, y, p) => write(c, '×', x, y + 2, 84, p.b));
    game.sprite.operation_divide = opSprite((c, x, y, p) => write(c, '÷', x, y + 2, 84, p.c));
    game.sprite.operation_first = opSprite((c, x, y, p) => quadrants(c, x, y + 4, p, false));
    game.sprite.operation_full = opSprite((c, x, y, p) => quadrants(c, x, y + 4, p, true));
    game.sprite.operation_mixednum = opSprite((c, x, y, p) => {
      write(c, '1', x - 22, y, 58, p.a);
      write(c, '3', x + 20, y - 14, 30, p.b);
      c.strokeStyle = p.ink; c.lineWidth = 3; c.beginPath(); c.moveTo(x + 8, y + 1); c.lineTo(x + 34, y + 1); c.stroke();
      write(c, '4', x + 20, y + 20, 30, p.b);
    });
    return true;
  };
  if (!install()) document.addEventListener('DOMContentLoaded', install);

  /* ───────────────────────── textos do menu ───────────────────────── */
  const TEXT = {
    pt_BR: {
      ng_plane: 'Plano', ng_mixedname: 'Misto',
      ng_s3_a: 'Pinte a região onde as duas faixas se cruzam',
      ng_s3_b: 'Descubra quantas linhas dão o resultado',
      ng_s4_a: 'Quantas fatias cabem na fita?',
      ng_s4_b: 'Reparta a fita em partes iguais',
      ng_p1_a: 'Marque o ponto no mapa do tesouro',
      ng_p1_b: 'Leia as coordenadas do tesouro',
      ng_m1_a: 'Fração imprópria → número misto',
      ng_m1_b: 'Número misto → fração imprópria',
      ng_op_times: 'Multiplicação de frações',
      ng_op_divide: 'Divisão de frações',
      ng_op_first: 'Só o 1º quadrante',
      ng_op_full: 'Os quatro quadrantes (com negativos)',
      ng_op_mixednum: 'Números mistos e frações impróprias',
      ng_diff_1: 'Nível 1: números mais simples',
      ng_diff_2: 'Nível 2: números intermediários',
      ng_diff_3: 'Nível 3: números mais difíceis',
      ng_info_squareThree: '<li>Multiplicar frações é achar "uma fração de outra fração".</li><li>O produto é a região onde as duas faixas se cruzam.</li><li>Modo A: pinte a região. Modo B: descubra a segunda fração.</li>',
      ng_info_squareFour: '<li>Dividir é perguntar "quantas vezes cabe" ou repartir em partes iguais.</li><li>Modo A: quantas fatias cabem na fita. Modo B: reparta a fita entre várias pessoas.</li>',
      ng_info_planeOne: '<li>As coordenadas (x, y) podem ser frações e números mistos.</li><li>Modo A: marque o ponto. Modo B: leia as coordenadas do tesouro.</li><li>Operação: só o 1º quadrante, ou os quatro (com negativos).</li>',
      ng_info_mixedOne: '<li>Uma fração imprópria pode virar um número misto (inteiros + fração) e vice-versa.</li><li>Modo A: imprópria → mista. Modo B: mista → imprópria.</li>',
    },
    en_US: {
      ng_plane: 'Plane', ng_mixedname: 'Mixed',
      ng_s3_a: 'Paint the region where the two bands cross',
      ng_s3_b: 'Find how many rows give the result',
      ng_s4_a: 'How many slices fit in the ribbon?',
      ng_s4_b: 'Share the ribbon into equal parts',
      ng_p1_a: 'Mark the point on the treasure map',
      ng_p1_b: 'Read the coordinates of the treasure',
      ng_m1_a: 'Improper fraction → mixed number',
      ng_m1_b: 'Mixed number → improper fraction',
      ng_op_times: 'Multiplication of fractions',
      ng_op_divide: 'Division of fractions',
      ng_op_first: 'First quadrant only',
      ng_op_full: 'All four quadrants (with negatives)',
      ng_op_mixednum: 'Mixed numbers and improper fractions',
      ng_diff_1: 'Level 1: simpler numbers',
      ng_diff_2: 'Level 2: intermediate numbers',
      ng_diff_3: 'Level 3: harder numbers',
      ng_info_squareThree: '<li>Multiplying fractions means finding "a fraction of a fraction".</li><li>The product is the region where the two bands cross.</li><li>Mode A: paint the region. Mode B: find the second fraction.</li>',
      ng_info_squareFour: '<li>Dividing asks "how many fit" or shares into equal parts.</li><li>Mode A: how many slices fit in the ribbon. Mode B: share the ribbon among several people.</li>',
      ng_info_planeOne: '<li>The coordinates (x, y) can be fractions and mixed numbers.</li><li>Mode A: mark the point. Mode B: read the treasure coordinates.</li><li>Operation: first quadrant only, or all four (with negatives).</li>',
      ng_info_mixedOne: '<li>An improper fraction can become a mixed number (wholes + fraction) and back.</li><li>Mode A: improper → mixed. Mode B: mixed → improper.</li>',
    },
    es_ES: {
      ng_plane: 'Plano', ng_mixedname: 'Mixto',
      ng_s3_a: 'Pinta la región donde se cruzan las dos franjas',
      ng_s3_b: 'Descubre cuántas filas dan el resultado',
      ng_s4_a: '¿Cuántas rebanadas caben en la cinta?',
      ng_s4_b: 'Reparte la cinta en partes iguales',
      ng_p1_a: 'Marca el punto en el mapa del tesoro',
      ng_p1_b: 'Lee las coordenadas del tesoro',
      ng_m1_a: 'Fracción impropia → número mixto',
      ng_m1_b: 'Número mixto → fracción impropia',
      ng_op_times: 'Multiplicación de fracciones',
      ng_op_divide: 'División de fracciones',
      ng_op_first: 'Solo el 1.er cuadrante',
      ng_op_full: 'Los cuatro cuadrantes (con negativos)',
      ng_op_mixednum: 'Números mixtos y fracciones impropias',
      ng_diff_1: 'Nivel 1: números más simples',
      ng_diff_2: 'Nivel 2: números intermedios',
      ng_diff_3: 'Nivel 3: números más difíciles',
      ng_info_squareThree: '<li>Multiplicar fracciones es hallar "una fracción de otra fracción".</li><li>El producto es la región donde se cruzan las dos franjas.</li><li>Modo A: pinta la región. Modo B: descubre la segunda fracción.</li>',
      ng_info_squareFour: '<li>Dividir es preguntar "cuántas veces cabe" o repartir en partes iguales.</li><li>Modo A: cuántas rebanadas caben. Modo B: reparte la cinta entre varias personas.</li>',
      ng_info_planeOne: '<li>Las coordenadas (x, y) pueden ser fracciones y números mixtos.</li><li>Modo A: marca el punto. Modo B: lee las coordenadas del tesoro.</li><li>Operación: solo el 1.er cuadrante o los cuatro (con negativos).</li>',
      ng_info_mixedOne: '<li>Una fracción impropia puede convertirse en número mixto (enteros + fracción) y al revés.</li><li>Modo A: impropia → mixta. Modo B: mixta → impropia.</li>',
    },
    fr_FR: {
      ng_plane: 'Plan', ng_mixedname: 'Mixte',
      ng_s3_a: 'Colorie la région où les deux bandes se croisent',
      ng_s3_b: 'Trouve combien de lignes donnent le résultat',
      ng_s4_a: 'Combien de tranches tiennent dans le ruban ?',
      ng_s4_b: 'Partage le ruban en parts égales',
      ng_p1_a: 'Marque le point sur la carte au trésor',
      ng_p1_b: 'Lis les coordonnées du trésor',
      ng_m1_a: 'Fraction impropre → nombre mixte',
      ng_m1_b: 'Nombre mixte → fraction impropre',
      ng_op_times: 'Multiplication de fractions',
      ng_op_divide: 'Division de fractions',
      ng_op_first: 'Seulement le 1er quadrant',
      ng_op_full: 'Les quatre quadrants (avec négatifs)',
      ng_op_mixednum: 'Nombres mixtes et fractions impropres',
      ng_diff_1: 'Niveau 1 : nombres plus simples',
      ng_diff_2: 'Niveau 2 : nombres intermédiaires',
      ng_diff_3: 'Niveau 3 : nombres plus difficiles',
      ng_info_squareThree: '<li>Multiplier des fractions, c\'est trouver "une fraction d\'une fraction".</li><li>Le produit est la région où les deux bandes se croisent.</li><li>Mode A : colorie la région. Mode B : trouve la deuxième fraction.</li>',
      ng_info_squareFour: '<li>Diviser, c\'est demander "combien tiennent" ou partager en parts égales.</li><li>Mode A : combien de tranches tiennent. Mode B : partage le ruban entre plusieurs personnes.</li>',
      ng_info_planeOne: '<li>Les coordonnées (x, y) peuvent être des fractions et des nombres mixtes.</li><li>Mode A : marque le point. Mode B : lis les coordonnées du trésor.</li><li>Opération : 1er quadrant seulement, ou les quatre (avec négatifs).</li>',
      ng_info_mixedOne: '<li>Une fraction impropre peut devenir un nombre mixte (entiers + fraction) et inversement.</li><li>Mode A : impropre → mixte. Mode B : mixte → impropre.</li>',
    },
    it_IT: {
      ng_plane: 'Piano', ng_mixedname: 'Misto',
      ng_s3_a: 'Colora la regione dove le due fasce si incrociano',
      ng_s3_b: 'Scopri quante righe danno il risultato',
      ng_s4_a: 'Quante fette entrano nel nastro?',
      ng_s4_b: 'Dividi il nastro in parti uguali',
      ng_p1_a: 'Segna il punto sulla mappa del tesoro',
      ng_p1_b: 'Leggi le coordinate del tesoro',
      ng_m1_a: 'Frazione impropria → numero misto',
      ng_m1_b: 'Numero misto → frazione impropria',
      ng_op_times: 'Moltiplicazione di frazioni',
      ng_op_divide: 'Divisione di frazioni',
      ng_op_first: 'Solo il 1° quadrante',
      ng_op_full: 'I quattro quadranti (con negativi)',
      ng_op_mixednum: 'Numeri misti e frazioni improprie',
      ng_diff_1: 'Livello 1: numeri più semplici',
      ng_diff_2: 'Livello 2: numeri intermedi',
      ng_diff_3: 'Livello 3: numeri più difficili',
      ng_info_squareThree: '<li>Moltiplicare frazioni significa trovare "una frazione di un\'altra frazione".</li><li>Il prodotto è la regione dove le due fasce si incrociano.</li><li>Modo A: colora la regione. Modo B: trova la seconda frazione.</li>',
      ng_info_squareFour: '<li>Dividere significa chiedere "quante ne entrano" o dividere in parti uguali.</li><li>Modo A: quante fette entrano. Modo B: dividi il nastro tra più persone.</li>',
      ng_info_planeOne: '<li>Le coordinate (x, y) possono essere frazioni e numeri misti.</li><li>Modo A: segna il punto. Modo B: leggi le coordinate del tesoro.</li><li>Operazione: solo il 1° quadrante, o tutti e quattro (con negativi).</li>',
      ng_info_mixedOne: '<li>Una frazione impropria può diventare un numero misto (interi + frazione) e viceversa.</li><li>Modo A: impropria → mista. Modo B: mista → impropria.</li>',
    },
  };

  /** Instala os textos no idioma atual (chamado ao desenhar os menus; não sobrescreve chaves já existentes). */
  window.ngInstallLang = function () {
    if (typeof game === 'undefined' || !game.lang) return;
    const dict = TEXT[typeof langString !== 'undefined' && TEXT[langString] ? langString : 'pt_BR'];
    Object.keys(dict).forEach((k) => { if (game.lang[k] === undefined) game.lang[k] = dict[k]; });
  };
  /* ───────────────────────── nome da operação dentro de cada ícone ─────────────────────────
     Escreve, dentro de cada ícone do menu (jogos e botões de operação), o nome da operação:
     «Adição e Subtração», «Equivalência», «Multiplicação», «Divisão», «Plano cartesiano», «Números mistos»,
     e nos botões de operação «Adição», «Subtração»… no idioma escolhido. As imagens originais ficam
     guardadas e o rótulo é desenhado por cima a cada abertura do menu (assim muda com o idioma). */
  const LABELS = {
    pt_BR: { add_sub: 'Adição e Subtração', equiv: 'Equivalência', times: 'Multiplicação', divide: 'Divisão', plane: 'Plano cartesiano', mixednum: 'Números mistos', plus: 'Adição', minus: 'Subtração', mixed: 'Soma e Subtração', equals: 'Equivalência', first: '1º quadrante', full: '4 quadrantes' },
    en_US: { add_sub: 'Addition & Subtraction', equiv: 'Equivalence', times: 'Multiplication', divide: 'Division', plane: 'Coordinate plane', mixednum: 'Mixed numbers', plus: 'Addition', minus: 'Subtraction', mixed: 'Add & Subtract', equals: 'Equivalence', first: '1st quadrant', full: '4 quadrants' },
    es_ES: { add_sub: 'Suma y Resta', equiv: 'Equivalencia', times: 'Multiplicación', divide: 'División', plane: 'Plano cartesiano', mixednum: 'Números mixtos', plus: 'Suma', minus: 'Resta', mixed: 'Suma y Resta', equals: 'Equivalencia', first: '1.er cuadrante', full: '4 cuadrantes' },
    fr_FR: { add_sub: 'Addition et Soustraction', equiv: 'Équivalence', times: 'Multiplication', divide: 'Division', plane: 'Plan cartésien', mixednum: 'Nombres mixtes', plus: 'Addition', minus: 'Soustraction', mixed: 'Addition et Soustr.', equals: 'Équivalence', first: '1er quadrant', full: '4 quadrants' },
    it_IT: { add_sub: 'Addizione e Sottrazione', equiv: 'Equivalenza', times: 'Moltiplicazione', divide: 'Divisione', plane: 'Piano cartesiano', mixednum: 'Numeri misti', plus: 'Addizione', minus: 'Sottrazione', mixed: 'Addizione e Sottr.', equals: 'Equivalenza', first: '1º quadrante', full: '4 quadranti' },
  };
  const GAME_ICON_LABEL = { game_0: 'add_sub', game_1: 'add_sub', game_2: 'equiv', game_4: 'times', game_5: 'divide', game_6: 'plane', game_7: 'mixednum' };
  const OP_ICON_LABEL = {
    operation_plus: 'plus', operation_minus: 'minus', operation_mixed: 'mixed', operation_equals: 'equals',
    operation_times: 'times', operation_divide: 'divide', operation_first: 'first', operation_full: 'full', operation_mixednum: 'mixednum',
  };
  const originals = { image: {}, sprite: {} };

  /** Desenha `text` (1 ou 2 linhas) numa faixa na parte de baixo do quadro (x0, largura fw). */
  const drawLabel = (c, x0, fw, h, text, color) => {
    c.save();
    let size = 14;
    const maxW = fw - 14;
    c.font = `bold ${size}px Arial, sans-serif`;
    let lines = [text];
    while (size > 10 && c.measureText(text).width > maxW) { size -= 1; c.font = `bold ${size}px Arial, sans-serif`; }
    if (c.measureText(text).width > maxW) { // ainda não cabe: duas linhas
      const words = text.split(' ');
      let best = null;
      for (let i = 1; i < words.length; i++) {
        const a = words.slice(0, i).join(' '), b = words.slice(i).join(' ');
        const w = Math.max(c.measureText(a).width, c.measureText(b).width);
        if (!best || w < best.w) best = { a, b, w };
      }
      if (best) lines = [best.a, best.b];
      while (size > 8 && lines.some((l) => c.measureText(l).width > maxW)) { size -= 1; c.font = `bold ${size}px Arial, sans-serif`; }
    }
    const lh = size + 2;
    const bandH = lines.length * lh + 8;
    const by = h - bandH - 4;
    c.fillStyle = '#ffffff';
    c.fillRect(x0 + 5, by, fw - 10, bandH);
    c.strokeStyle = '#385D8A';
    c.lineWidth = 1;
    c.strokeRect(x0 + 5, by, fw - 10, bandH);
    c.fillStyle = color;
    c.textAlign = 'center';
    c.textBaseline = 'middle';
    lines.forEach((l, i) => c.fillText(l, x0 + fw / 2, by + 4 + lh / 2 + i * lh));
    c.restore();
  };

  const labelOne = (kind, key, text) => {
    const store = game[kind];
    if (!store || !store[key]) return;
    const src = originals[kind][key] || (originals[kind][key] = store[key]);
    const frames = kind === 'sprite' ? (src.frames || 2) : 1;
    const w = src.width, h = src.height;
    if (!w || !h) return;
    const cv = make(w, h);
    const c = cv.getContext('2d');
    c.drawImage(src, 0, 0);
    const fw = w / frames;
    for (let f = 0; f < frames; f++) {
      drawLabel(c, f * fw, fw, h, text, kind === 'sprite' && f === 0 ? '#6b6b6b' : '#1a2b4a');
    }
    if (kind === 'sprite') cv.frames = frames;
    store[key] = cv;
  };

  window.ngLabelIcons = function () {
    if (typeof game === 'undefined' || !game.image || !game.sprite) return;
    const dict = LABELS[typeof langString !== 'undefined' && LABELS[langString] ? langString : 'pt_BR'];
    Object.keys(GAME_ICON_LABEL).forEach((k) => labelOne('image', k, dict[GAME_ICON_LABEL[k]]));
    Object.keys(OP_ICON_LABEL).forEach((k) => labelOne('sprite', k, dict[OP_ICON_LABEL[k]]));
  };
})();
