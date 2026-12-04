/******************************
 * This file holds game states.
 ******************************/

/** [GAME STATE]
 *
 * ..squareFour.. = gameName
 * ..../...\.....
 * ...a.....b.... = gameMode
 * .....\./......
 * ......|.......
 * ....divide..... = gameOperation
 * ......|.......
 * ....1,2,3..... = gameDifficulty
 *
 * Theme : bakery (ribbon of dough / slices)
 * Concept : division as 'how many fit' (a) and as 'sharing equally' (b)
 * Represent fractions as : ribbons divided in equal parts
 *
 * Game modes can be :
 *
 *   a : fraction / fraction  ->  'How many slices of size c/d fit in a/b?'
 *       A ribbon of a/b is shown (red line = its end) and a row of slices c/d.
 *       Player hovers over the slices up to the red line and clicks (selects k slices).
 *   b : fraction / whole number -> 'Share a/b equally among n'
 *       The ribbon a/b is cut in n groups. Player hovers/clicks on the small
 *       parts to say how many small parts ONE group has (the numerator of the answer).
 *
 * Difficulty :
 *   a) divisor c/d with d in 1) 2,3,4  2) 3,4,5  3) 4,5,6  (numerator c grows with the level)
 *   b) b in 1) 2,3  2) 3,4  3) 4,5,6 ; n in 1) 2  2) 2,3  3) 2,3,4
 *
 * Requires: fractionKit.js
 *
 * @namespace
 */
const squareFour = {
  ui: undefined,
  control: undefined,
  level: undefined,
  layer: undefined,
  pieces: undefined,

  /**
   * Main code
   */
  create: function () {
    this.layer = [];
    this.pieces = [];
    this.ui = {
      message: undefined,
      eq: undefined,
      count: undefined,
      challenge: undefined,
      explanation: undefined,
    };
    this.control = {
      isCorrect: false,
      hasClicked: false,
      showChallenge: false,
      showExplanation: false,
      challengeAnsweredYes: null,
      onAccept: undefined,
      delay: 0,
      selected: 0, // number of pieces chosen by the player
    };

    renderBackground();
    fracKit.navigation();

    this.level = this.utils.generateLevel();
    this.utils.renderBars();
    this.utils.renderPanel();

    const L = this.level;
    const dv = (color) => (L.b === 1 ? { t: String(L.a), color } : { f: [L.a, L.b], color });
    fracKit.challenge.show(this, {
      title: fracKit.t('s4_challenge_title', 'Desafio da padaria'),
      subtitle: fracKit.t('s4_challenge_subtitle', 'Dividir frações'),
      question:
        gameMode === 'a'
          ? fracKit.t('s4_challenge_question_a', 'Quantas fatias cabem\nna fita de massa?')
          : fracKit.t('s4_challenge_question_b', 'Qual é o tamanho de\ncada pedaço repartido?'),
      preview:
        gameMode === 'a'
          ? [dv(), { t: '÷' }, { f: [L.c, L.d] }, { t: '=' }, { t: '?', color: fracKit.ORANGE }]
          : [dv(), { t: '÷' }, { t: String(L.n) }, { t: '=' }, { f: ['?', L.b * L.n], color: fracKit.ORANGE }],
      onAccept: () => {
        self.utils.renderMainUI();
        game.timer.start();
      },
    });

    game.event.add('click', this.events.onInputDown);
    game.event.add('mousemove', this.events.onInputOver);
  },

  /**
   * Game loop
   */
  update: function () {
    if (self.control.hasClicked && !self.control.showExplanation) {
      self.control.delay++;
      if (self.control.delay === 70) self.utils.renderExplanationUI();
    }
    game.render.all();
  },

  utils: {
    // LEVEL
    generateLevel: () => {
      if (gameMode === 'a') {
        const cfg = {
          1: { dens: [2, 3, 4], nums: [1], k: [2, 6] },
          2: { dens: [3, 4, 5], nums: [1, 2], k: [2, 5] },
          3: { dens: [4, 5, 6], nums: [1, 2, 3], k: [3, 6] },
        }[gameDifficulty] || { dens: [2, 3, 4], nums: [1], k: [2, 6] };
        let c, d, k, tries = 0;
        do {
          d = fracKit.pick(cfg.dens);
          c = fracKit.pick(cfg.nums);
          k = fracKit.rand(cfg.k[0], cfg.k[1]);
          tries++;
        } while ((c >= d || k * c > 3 * d || (gameDifficulty > 1 && fracKit.gcd(c, d) > 1)) && tries < 200);
        const dividend = fracKit.simplify(k * c, d); // a/b
        return {
          a: dividend.n, b: dividend.d, c, d, k,
          wholes: Math.ceil((k * c) / d), // how many whole ribbons are drawn
        };
      }
      const cfg = {
        1: { dens: [2, 3], ns: [2] },
        2: { dens: [3, 4], ns: [2, 3] },
        3: { dens: [4, 5, 6], ns: [2, 3, 4] },
      }[gameDifficulty] || { dens: [2, 3], ns: [2] };
      const b = fracKit.pick(cfg.dens);
      const a = fracKit.rand(1, b - 1);
      const n = fracKit.pick(cfg.ns);
      return { a, b, n, result: fracKit.simplify(a, b * n) };
    },

    // RENDERS
    renderBars: () => {
      const L = self.level;
      const T = (o) => fracKit.track(self, o);
      const cx = context.canvas.width / 2;
      const H = 110;
      const yTop = 470;
      const yLow = 700;

      if (gameMode === 'a') {
        const u = 440; // width of one whole ribbon
        const x0 = cx - (L.wholes * u) / 2;
        const val = (L.k * L.c) / L.d; // dividend as a number
        const pw = (u * L.c) / L.d; // piece width
        self.bars = { x0, u, pw, yLow, H };

        for (let w = 0; w < L.wholes; w++) {
          T(game.add.geom.rect(x0 + w * u, yTop, u, H, colors.white, 1, colors.black, 4));
        }
        T(game.add.geom.rect(x0, yTop, u * val, H, colors.blueLight, 0.85, colors.blueDark, 3));
        // ticks every 1/d
        for (let i = 1; i < L.wholes * L.d; i++) {
          T(game.add.geom.rect(x0 + (i * u) / L.d - 1, yTop, 3, H, colors.gray, 0.7, colors.gray, 0));
        }
        // dividend label
        T(game.add.geom.rect(x0, yTop - 34, u * val, 10, colors.blueDark, 1, colors.blueDark, 0));
        if (L.b === 1) T(fracKit.label(x0 + (u * val) / 2, yTop - 100, L.a, 52, colors.blueDark));
        else T(fracKit.fraction(x0 + (u * val) / 2, yTop - 100, L.a, L.b, 52, colors.blueDark).els);
        // end marker of the dividend (red line)
        T(game.add.geom.rect(x0 + u * val - 3, yTop - 10, 6, yLow - yTop + H + 30, colors.red, 1, colors.red, 0));

        // pieces c/d
        const total = Math.min(L.k + 2, Math.floor((L.wholes * L.d) / L.c));
        for (let i = 0; i < total; i++) {
          const piece = T(
            game.add.geom.rect(x0 + i * pw, yLow, pw, H, colors.greenLight, 0.95, colors.greenDark, 3)
          );
          piece.i = i;
          piece.labels = fracKit.fraction(x0 + i * pw + pw / 2, yLow + H / 2, L.c, L.d, 36, colors.greenDark).els;
          T(piece.labels);
          self.pieces.push(piece);
        }
      } else {
        const u = 1200;
        const x0 = cx - u / 2;
        const F = L.b * L.n; // number of small parts in the whole
        const fw = u / F;
        self.bars = { x0, u, fw, yLow, H };
        const groupColors = [colors.blueLight, colors.greenLight, '#f6dca0', '#e3c8f2'];

        // the whole, split in b parts, a of them shaded
        for (let i = 0; i < L.b; i++) {
          T(
            game.add.geom.rect(
              x0 + (i * u) / L.b, yTop, u / L.b, H,
              i < L.a ? colors.blueLight : colors.white, 0.9, colors.blueDark, 3
            )
          );
        }
        T(game.add.geom.rect(x0, yTop - 34, (u * L.a) / L.b, 10, colors.blueDark, 1, colors.blueDark, 0));
        T(fracKit.fraction(x0 + (u * L.a) / L.b / 2, yTop - 100, L.a, L.b, 52, colors.blueDark).els);

        // the same whole cut in F small parts : the shaded ones form n groups of 'a' parts
        for (let j = 0; j < F; j++) {
          const inDividend = j < L.a * L.n;
          const piece = T(
            game.add.geom.rect(
              x0 + j * fw, yLow, fw, H,
              inDividend ? groupColors[Math.floor(j / L.a) % groupColors.length] : colors.white,
              0.95, colors.gray, 3
            )
          );
          piece.i = j;
          self.pieces.push(piece);
        }
        // thick separators between the n groups
        for (let g = 0; g <= L.n; g++) {
          T(game.add.geom.rect(x0 + g * L.a * fw - 3, yLow - 12, 6, H + 24, colors.black, 1, colors.black, 0));
        }
        // dotted guide from each part of the top ribbon to the fine row
        T(fracKit.label(x0 - 90, yLow + H / 2, `1/${F}`, 30, colors.gray, false));
      }

      // count label that follows the hovered piece
      self.ui.count = T(fracKit.label(0, yLow - 38, '', 56, fracKit.ORANGE));
      self.ui.count.alpha = 0;
    },
    renderPanel: () => {
      const L = self.level;
      const dv = L.b === 1 ? { t: String(L.a), color: colors.blueDark } : { f: [L.a, L.b], color: colors.blueDark };
      const tokens =
        gameMode === 'a'
          ? [dv, { t: '÷' }, { f: [L.c, L.d], color: colors.greenDark }, { t: '=' }, { t: '?', color: fracKit.ORANGE }]
          : [dv, { t: '÷' }, { t: String(L.n) }, { t: '=' }, { f: ['?', L.b * L.n], color: fracKit.ORANGE }];
      self.ui.eq = fracKit.expression(context.canvas.width / 2, 340, tokens, 64, colors.black);
      fracKit.track(self, self.ui.eq.els);
    },
    renderMainUI: () => {
      const lines =
        gameMode === 'a'
          ? [
              fracKit.t('squareFour_intro_a1', 'Passe o rato nas fatias até à linha vermelha'),
              fracKit.t('squareFour_intro_a2', 'e clique para contar quantas cabem.'),
            ]
          : [
              fracKit.t('squareFour_intro_b1', 'Cada grupo recebe o mesmo. Clique nas partes'),
              fracKit.t('squareFour_intro_b2', 'pequenas que formam UM grupo.'),
            ];
      self.ui.message = game.add.text(
        context.canvas.width / 2, 170, lines[0] + '\n' + lines[1], textStyles.h1_
      );
    },
    renderExplanationUI: () => {
      const L = self.level;
      const ok = self.control.isCorrect;
      const fr = (n, d) => (d === 1 ? String(n) : `${n}/${d}`);
      fracKit.explanation(self, {
        isCorrect: ok,
        title: ok
          ? fracKit.t('s4_explain_title_ok', 'Dividir frações')
          : fracKit.t('s4_explain_title_wrong', 'Vamos ver como se resolve'),
        draw: (box) => {
          let tokens, segN, segLabel, steps, mine;
          if (gameMode === 'a') {
            tokens = [
              L.b === 1 ? { t: String(L.a), color: colors.blueDark } : { f: [L.a, L.b], color: colors.blueDark },
              { t: '÷' }, { f: [L.c, L.d], color: colors.greenDark }, { t: '=' },
              { t: String(L.k), color: colors.green },
            ];
            segN = L.k;
            segLabel = [L.c, L.d];
            steps = [
              `1º  Mesmo denominador: ${fr(L.a, L.b)} = ${L.k * L.c}/${L.d}`,
              `2º  Dividimos os numeradores:  ${L.k * L.c} ÷ ${L.c} = ${L.k}`,
              `3º  Cabem ${L.k} fatias de ${L.c}/${L.d} em ${fr(L.a, L.b)}.`,
            ];
            mine = `Você contou ${self.control.selected} fatia(s).`;
          } else {
            const r = L.result;
            tokens = [
              { f: [L.a, L.b], color: colors.blueDark }, { t: '÷' }, { t: String(L.n) }, { t: '=' },
              { f: [L.a, L.b * L.n], color: colors.green },
            ];
            if (r.n !== L.a) tokens.push({ t: '=' }, { f: [r.n, r.d], color: colors.green });
            segN = L.n;
            segLabel = [L.a, L.b * L.n];
            steps = [
              `1º  Cortamos cada parte em ${L.n}: o inteiro fica com ${L.b * L.n} partes.`,
              `2º  ${fr(L.a, L.b)} ocupa ${L.a * L.n} partes, repartidas em ${L.n} grupos de ${L.a}.`,
              `3º  Cada grupo vale ${L.a}/${L.b * L.n}` + (r.n !== L.a ? ` = ${r.n}/${r.d}.` : '.'),
            ];
            mine = `Você escolheu ${self.control.selected} parte(s) por grupo.`;
          }
          box.els.push(...fracKit.expression(box.cx, box.top + 230, tokens, 70).els);

          // mini ribbon : segN equal pieces
          const bw = 900, bh = 90, bx = box.cx - bw / 2, by = box.top + 330;
          const palette = [colors.blueLight, colors.greenLight, '#f6dca0', '#e3c8f2', colors.blueLight, colors.greenLight];
          for (let i = 0; i < segN; i++) {
            const w = bw / segN;
            box.els.push(game.add.geom.rect(bx + i * w, by, w, bh, palette[i % palette.length], 1, colors.black, 3));
            box.els.push(...fracKit.fraction(bx + i * w + w / 2, by + bh / 2, segLabel[0], segLabel[1], 34, colors.blueDark).els);
          }
          fracKit.lines(box, box.cx, box.top + 500, steps, 30, 56);
          if (!ok) box.els.push(fracKit.label(box.cx, box.bodyBottom - 4, mine, 30, colors.red));
        },
      });
    },
    endLevel: () => {
      game.state.start('map');
    },

    // HANDLERS
    pieceAt: (x, y) => {
      for (let i = 0; i < self.pieces.length; i++) {
        if (game.math.isOverIcon(x, y, self.pieces[i])) return self.pieces[i];
      }
      return null;
    },
    /** highlight pieces 0..i (i < 0 clears) and update the live '?' */
    preview: (i) => {
      self.pieces.forEach((p, j) => {
        const a = i < 0 || j <= i ? 1 : 0.4;
        p.alpha = a;
        if (p.labels) p.labels.forEach((l) => (l.alpha = a));
      });
      const txt = i < 0 ? '?' : String(i + 1);
      self.ui.eq.refs[4][0].name = txt;
      if (i >= 0) {
        const p = self.pieces[i];
        self.ui.count.name = txt;
        self.ui.count.x = p.x + p.width / 2;
      }
      self.ui.count.alpha = i < 0 ? 0 : 1;
    },
    commit: (piece) => {
      const L = self.level;
      game.timer.stop();
      self.control.hasClicked = true;
      self.control.selected = piece.i + 1;
      self.utils.preview(piece.i);
      document.body.style.cursor = 'auto';

      fracKit.result(self, self.control.selected === (gameMode === 'a' ? L.k : L.a));
      fracKit.postScore(
        self, 'divide',
        gameMode === 'a'
          ? `frac:${L.a}/${L.b}:${L.c}/${L.d} k:${L.k} sel:${self.control.selected}`
          : `frac:${L.a}/${L.b}:${L.n} sel:${self.control.selected}`
      );
    },
  },

  events: {
    /**
     * Called by mouse click event
     *
     * @param {object} mouseEvent contains the mouse click coordinates
     */
    onInputDown: (mouseEvent) => {
      const x = game.math.getMouse(mouseEvent).x;
      const y = game.math.getMouse(mouseEvent).y;

      if (self.control.showChallenge) {
        fracKit.challenge.onDown(self, x, y);
      } else if (self.control.showExplanation) {
        fracKit.explanationDown(self, x, y);
      } else if (!self.control.hasClicked) {
        const piece = self.utils.pieceAt(x, y);
        if (piece) {
          if (audioStatus) game.audio.popSound.play();
          if (self.ui.message) self.ui.message.alpha = 0;
          self.utils.commit(piece);
        }
      }

      navigation.onInputDown(x, y);
      game.render.all();
    },

    /**
     * Called by mouse move event
     *
     * @param {object} mouseEvent contains the mouse move coordinates
     */
    onInputOver: (mouseEvent) => {
      const x = game.math.getMouse(mouseEvent).x;
      const y = game.math.getMouse(mouseEvent).y;

      if (self.control.showChallenge) {
        fracKit.challenge.onOver(self, x, y);
      } else if (self.control.showExplanation) {
        fracKit.explanationOver(self, x, y);
      } else if (!self.control.hasClicked) {
        const piece = self.utils.pieceAt(x, y);
        self.utils.preview(piece ? piece.i : -1);
        document.body.style.cursor = piece ? 'pointer' : 'auto';
      }

      navigation.onInputOver(x, y);
      game.render.all();
    },
  },

  fetch: {
    /** see fracKit.postScore() (line_oper = 'divide') */
    postScore: function () {},
  },
};
