/******************************
 * This file holds game states.
 ******************************/

/** [GAME STATE]
 *
 * ..mixedOne... = gameName
 * ..../...\.....
 * ...a.....b.... = gameMode
 * .....\./......
 * ......|.......
 * ....mixed..... = gameOperation
 * ......|.......
 * ....1,2,3..... = gameDifficulty
 *
 * Theme : chocolate bars
 * Concept : improper fraction  <->  mixed number
 * Represent fractions as : bars (1 whole = 1 bar) divided in d equal parts
 *
 * Game modes can be :
 *
 *   a : improper -> mixed
 *       An improper fraction n/d is shown with bars (n parts painted).
 *       Player sets 'whole bars' and 'left over parts' with the + / - buttons and confirms.
 *   b : mixed -> improper
 *       A mixed number is shown with bars. Player hovers/clicks over the
 *       parts to count ALL painted parts (the numerator of the improper fraction).
 *
 * Difficulty :
 *   1) halves, up to 2 whole bars   2) 2,3,4 parts, up to 3 bars   3) 3,4,5,6 parts, up to 3 bars
 *
 * Requires: fractionKit.js
 *
 * @namespace
 */
const mixedOne = {
  ui: undefined,
  control: undefined,
  level: undefined,
  layer: undefined,
  parts: undefined,

  /**
   * Main code
   */
  create: function () {
    this.layer = [];
    this.parts = [];
    this.ui = {
      message: undefined,
      live: undefined, // live number widget
      steppers: [],
      confirm: undefined,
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
      whole: 0, // mode a : player's whole part
      rest: 0, // mode a : player's left over parts
      count: 0, // mode b : player's counted parts
    };

    renderBackground();
    fracKit.navigation();

    this.level = this.utils.generateLevel();
    this.utils.renderBars();
    this.utils.renderPanel();

    const L = this.level;
    fracKit.challenge.show(this, {
      title: fracKit.t('m1_challenge_title', 'Desafio do chocolate'),
      subtitle: fracKit.t('m1_challenge_subtitle', 'Frações mistas'),
      question:
        gameMode === 'a'
          ? fracKit.t('m1_challenge_question_a', 'Quantas barras inteiras e\nquantas partes sobram?')
          : fracKit.t('m1_challenge_question_b', 'Quantas partes há\nao todo?'),
      preview:
        gameMode === 'a'
          ? [{ f: [L.n, L.d] }, { t: '=' }, { t: '?', color: fracKit.ORANGE }]
          : [{ m: [L.W, L.r, L.d] }, { t: '=' }, { f: ['?', L.d], color: fracKit.ORANGE }],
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
      const cfg = {
        1: { dens: [2], wMax: 2 },
        2: { dens: [2, 3, 4], wMax: 3 },
        3: { dens: [3, 4, 5, 6], wMax: 3 },
      }[gameDifficulty] || { dens: [2], wMax: 2 };
      const d = fracKit.pick(cfg.dens);
      const W = fracKit.rand(1, cfg.wMax);
      const r = fracKit.rand(1, d - 1);
      return { d, W, r, n: W * d + r };
    },

    // RENDERS
    renderBars: () => {
      const L = self.level;
      const T = (o) => fracKit.track(self, o);
      const BW = 620, BH = 64, GAP = 26, x0 = 200, y0 = 380;
      const pw = BW / L.d;
      for (let i = 0; i <= L.W; i++) {
        for (let j = 0; j < L.d; j++) {
          const idx = i * L.d + j;
          const part = T(
            game.add.geom.rect(
              x0 + j * pw, y0 + i * (BH + GAP), pw, BH,
              idx < L.n ? colors.blueLight : colors.white, 1, colors.blueDark, 3
            )
          );
          part.i = idx;
          self.parts.push(part);
        }
      }
    },
    renderPanel: () => {
      const L = self.level;
      const T = (o) => fracKit.track(self, o);
      if (gameMode === 'a') {
        T(fracKit.expression(1210, 380, [{ f: [L.n, L.d], color: colors.blueDark }, { t: '=' }], 80).els);
        self.ui.live = fracKit.numberDisplay(1570, 380, 80, fracKit.ORANGE);
        T(self.ui.live.els);
        self.utils.refreshLive();

        const defs = [
          { key: 'whole', label: fracKit.t('m1_whole', 'inteiros'), y: 570, min: 0, max: 6 },
          { key: 'rest', label: fracKit.t('m1_rest', 'partes que sobram'), y: 700, min: 0, max: L.d - 1 },
        ];
        defs.forEach((s) => {
          T(fracKit.label(1210, s.y - 52, s.label, 30, colors.blueDark, false));
          s.minus = fracKit.button(1330, s.y + 8, 84, 84, '-', colors.blueDark);
          s.plus = fracKit.button(1610, s.y + 8, 84, 84, '+', colors.blueDark);
          s.value = fracKit.label(1470, s.y + 8, 0, 64, colors.blueDark);
          T([s.minus.rect, s.minus.text, s.plus.rect, s.plus.text, s.value]);
          self.ui.steppers.push(s);
        });
        self.ui.confirm = fracKit.button(1470, 870, 460, 90, fracKit.t('m1_confirm', 'Confirmar'), fracKit.ORANGE);
        T([self.ui.confirm.rect, self.ui.confirm.text]);
      } else {
        const m = fracKit.numberDisplay(1270, 420, 100, colors.blueDark);
        m.set({ neg: false, whole: L.W, n: L.r, d: L.d });
        T(m.els);
        T(fracKit.label(1450, 420, '=', 90, colors.black));
        self.ui.live = fracKit.numberDisplay(1620, 420, 100, fracKit.ORANGE);
        T(self.ui.live.els);
        self.ui.live.setText('?');
        T(fracKit.label(1470, 640, fracKit.t('m1_hint', 'Cada inteiro tem'), 30, colors.blue, false));
        T(fracKit.fraction(1470, 730, L.d, L.d, 56, colors.blue).els);
        T(fracKit.label(1470, 840, fracKit.t('m1_hint2', '(todas as partes de um inteiro)'), 26, colors.blue, false));
      }
    },
    /** mode a : redraw the player's mixed number */
    refreshLive: () => {
      const C = self.control;
      self.ui.live.set({ neg: false, whole: C.whole, n: C.rest, d: self.level.d });
      self.ui.steppers.forEach((s) => (s.value.name = String(C[s.key])));
    },
    renderMainUI: () => {
      const lines =
        gameMode === 'a'
          ? [fracKit.t('mixedOne_intro_a1', 'Agrupe as partes em barras inteiras'), fracKit.t('mixedOne_intro_a2', 'e veja quantas sobram.')]
          : [fracKit.t('mixedOne_intro_b1', 'Passe o rato nas partes e clique'), fracKit.t('mixedOne_intro_b2', 'para contar todas as pintadas.')];
      self.ui.message = game.add.text(
        context.canvas.width / 2, 170, lines[0] + '\n' + lines[1], textStyles.h1_
      );
    },
    renderExplanationUI: () => {
      const L = self.level;
      const ok = self.control.isCorrect;
      fracKit.explanation(self, {
        isCorrect: ok,
        title: ok
          ? fracKit.t('m1_explain_title_ok', 'Fração mista e fração imprópria')
          : fracKit.t('m1_explain_title_wrong', 'Vamos ver como se resolve'),
        draw: (box) => {
          const tokens = [
            { f: [L.n, L.d], color: colors.blueDark }, { t: '=' }, { m: [L.W, L.r, L.d], color: colors.green },
          ];
          box.els.push(...fracKit.expression(box.cx, box.top + 230, tokens, 70).els);

          // mini bars
          const bw = 420, bh = 40, bx = box.left + 120, by = box.top + 320, pw = bw / L.d;
          for (let i = 0; i <= L.W; i++) {
            for (let j = 0; j < L.d; j++) {
              const painted = i * L.d + j < L.n;
              box.els.push(
                game.add.geom.rect(bx + j * pw, by + i * (bh + 16), pw, bh,
                  painted ? colors.blueLight : colors.white, 1, colors.blueDark, 2)
              );
            }
          }
          const steps =
            gameMode === 'a'
              ? [
                  `1º  Dividimos ${L.n} por ${L.d}:  ${L.n} ÷ ${L.d} = ${L.W}, resto ${L.r}.`,
                  `2º  Cada ${L.d} partes formam 1 inteiro: ${L.W} inteiro(s).`,
                  `3º  Sobram ${L.r}/${L.d}:  ${L.n}/${L.d} = ${L.W} ${L.r}/${L.d}.`,
                ]
              : [
                  `1º  Cada inteiro tem ${L.d} partes:  ${L.W} × ${L.d} = ${L.W * L.d}.`,
                  `2º  Somamos as ${L.r} que sobram:  ${L.W * L.d} + ${L.r} = ${L.n}.`,
                  `3º  Então ${L.W} ${L.r}/${L.d} = ${L.n}/${L.d}.`,
                ];
          fracKit.lines(box, box.left + 1030, box.top + 400, steps, 30, 70);
          if (!ok) {
            const mine =
              gameMode === 'a'
                ? `Você respondeu ${self.control.whole} ${self.control.rest}/${L.d}.`
                : `Você contou ${self.control.count} partes.`;
            box.els.push(fracKit.label(box.cx, box.bodyBottom - 4, mine, 30, colors.red));
          }
        },
      });
    },
    endLevel: () => {
      game.state.start('map');
    },

    // HANDLERS
    partAt: (x, y) => {
      for (let i = 0; i < self.parts.length; i++) {
        if (game.math.isOverIcon(x, y, self.parts[i])) return self.parts[i];
      }
      return null;
    },
    /** mode b : highlight parts 0..i (i < 0 clears) */
    preview: (i) => {
      const L = self.level;
      self.parts.forEach((p, j) => {
        p.alpha = j <= i || i < 0 ? 1 : 0.45;
      });
      if (i < 0) self.ui.live.setText('?');
      else self.ui.live.set({ neg: false, whole: 0, n: i + 1, d: L.d });
    },
    commit: () => {
      const L = self.level;
      const C = self.control;
      game.timer.stop();
      C.hasClicked = true;
      document.body.style.cursor = 'auto';
      if (self.ui.message) self.ui.message.alpha = 0;
      if (gameMode === 'a') {
        fracKit.hide([self.ui.confirm.rect, self.ui.confirm.text]);
        fracKit.result(self, C.whole === L.W && C.rest === L.r);
      } else {
        fracKit.result(self, C.count === L.n);
      }
      fracKit.postScore(
        self, 'mixed',
        `n:${L.n}/${L.d} ` + (gameMode === 'a' ? `ans:${C.whole}+${C.rest}` : `ans:${C.count}`)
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
      const C = self.control;

      if (C.showChallenge) {
        fracKit.challenge.onDown(self, x, y);
      } else if (C.showExplanation) {
        fracKit.explanationDown(self, x, y);
      } else if (!C.hasClicked) {
        if (gameMode === 'a') {
          self.ui.steppers.forEach((s) => {
            let delta = 0;
            if (game.math.isOverIcon(x, y, s.minus.rect)) delta = -1;
            if (game.math.isOverIcon(x, y, s.plus.rect)) delta = 1;
            if (delta) {
              if (audioStatus) game.audio.popSound.play();
              C[s.key] = Math.max(s.min, Math.min(s.max, C[s.key] + delta));
              self.utils.refreshLive();
            }
          });
          if (game.math.isOverIcon(x, y, self.ui.confirm.rect)) self.utils.commit();
        } else {
          const part = self.utils.partAt(x, y);
          if (part) {
            if (audioStatus) game.audio.popSound.play();
            C.count = part.i + 1;
            self.utils.preview(part.i);
            self.utils.commit();
          }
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
      const C = self.control;

      if (C.showChallenge) {
        fracKit.challenge.onOver(self, x, y);
      } else if (C.showExplanation) {
        fracKit.explanationOver(self, x, y);
      } else if (!C.hasClicked) {
        if (gameMode === 'a') {
          let over = fracKit.hover(self.ui.confirm, x, y);
          self.ui.steppers.forEach((s) => {
            over = fracKit.hover(s.minus, x, y) || over;
            over = fracKit.hover(s.plus, x, y) || over;
          });
          document.body.style.cursor = over ? 'pointer' : 'auto';
        } else {
          const part = self.utils.partAt(x, y);
          self.utils.preview(part ? part.i : -1);
          document.body.style.cursor = part ? 'pointer' : 'auto';
        }
      }

      navigation.onInputOver(x, y);
      game.render.all();
    },
  },

  fetch: {
    /** see fracKit.postScore() (line_oper = 'mixed') */
    postScore: function () {},
  },
};
