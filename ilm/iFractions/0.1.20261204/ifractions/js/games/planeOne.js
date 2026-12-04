/******************************
 * This file holds game states.
 ******************************/

/** [GAME STATE]
 *
 * ...planeOne... = gameName
 * ..../...\.....
 * ...a.....b.... = gameMode
 * .....\./......
 * ......|.......
 * ..first,full.. = gameOperation
 * ......|.......
 * ....1,2,3..... = gameDifficulty
 *
 * Theme : treasure map
 * Concept : coordinates (x, y) that are fractions / mixed numbers
 * Represent fractions as : positions on the axes of a square grid
 *
 * Game modes can be :
 *
 *   a : Player marks the point
 *       Coordinates (x, y) are given. Player moves the mouse over the map
 *       (a marker snaps to the grid) and clicks to bury the flag.
 *   b : Player reads the coordinates
 *       A treasure is shown on the map. Player clicks on the x axis, then on
 *       the y axis, to say its coordinates.
 *
 * Operations can be :
 *
 *   first : only the first quadrant   (0..4, 0..4)
 *   full  : the four quadrants        (-2..2, -2..2) - negative fractions
 *
 * Difficulty : the grid divides each unit in 1) 2   2) 4   3) 3 parts
 *              (change PLANE_DEN below if you prefer other denominators)
 *
 * Requires: fractionKit.js
 *
 * @namespace
 */
const PLANE_DEN = { 1: 2, 2: 4, 3: 3 };

const planeOne = {
  ui: undefined,
  control: undefined,
  level: undefined,
  plane: undefined,
  layer: undefined,

  /**
   * Main code
   */
  create: function () {
    this.layer = [];
    this.ui = {
      message: undefined,
      xDisplay: undefined,
      yDisplay: undefined,
      ghost: undefined,
      vGuide: undefined,
      hGuide: undefined,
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
      hover: null, // mode a : snapped position under the mouse { px, py }
      chosenX: null, // mode b : integer numerators (value = p / n)
      chosenY: null,
      answer: null, // final { px, py }
    };

    renderBackground();
    fracKit.navigation();

    this.level = this.utils.generateLevel();
    this.utils.renderPlane();
    this.utils.renderPanel();

    const L = this.level;
    const tok = (p) => fracKit.valueTokens(p, L.n, colors.blueDark);
    fracKit.challenge.show(this, {
      title: fracKit.t('p1_challenge_title', 'Mapa do tesouro'),
      subtitle: fracKit.t('p1_challenge_subtitle', 'Frações no plano'),
      question:
        gameMode === 'a'
          ? fracKit.t('p1_challenge_question_a', 'Em que ponto do mapa\nestá o tesouro?')
          : fracKit.t('p1_challenge_question_b', 'Quais são as coordenadas\ndo tesouro?'),
      preview:
        gameMode === 'a'
          ? [{ t: '(' }, ...tok(L.px), { t: ',' }, ...tok(L.py), { t: ')' }]
          : [{ t: '(' }, { t: '?' }, { t: ',' }, { t: '?' }, { t: ')' }],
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
      const n = PLANE_DEN[gameDifficulty] || 2;
      const full = gameOperation === 'full';
      const min = full ? -2 : 0;
      const max = full ? 2 : 4;
      let px, py;
      do {
        px = fracKit.rand(min * n, max * n);
        py = fracKit.rand(min * n, max * n);
        // no point on the axes and at least one fractional coordinate
      } while (px === 0 || py === 0 || (px % n === 0 && py % n === 0));
      return { n, full, min, max, px, py };
    },

    // coordinate <-> pixel
    toX: (p) => self.plane.ox + (p / self.level.n) * self.plane.unit,
    toY: (p) => self.plane.oy - (p / self.level.n) * self.plane.unit,
    snapX: (x) => {
      const L = self.level;
      const p = Math.round(((x - self.plane.ox) / self.plane.unit) * L.n);
      return Math.max(L.min * L.n, Math.min(L.max * L.n, p));
    },
    snapY: (y) => {
      const L = self.level;
      const p = Math.round(((self.plane.oy - y) / self.plane.unit) * L.n);
      return Math.max(L.min * L.n, Math.min(L.max * L.n, p));
    },
    show: (widget, p) => {
      const v = fracKit.toMixed(p, self.level.n);
      widget.set(v);
    },

    // RENDERS
    renderPlane: () => {
      const L = self.level;
      const T = (o) => fracKit.track(self, o);
      const P = (self.plane = { unit: 140, left: 380, top: 330 });
      P.size = P.unit * 4;
      P.ox = P.left - L.min * P.unit;
      P.oy = P.top + L.max * P.unit;

      T(game.add.geom.rect(P.left, P.top, P.size, P.size, colors.white, 1, colors.black, 3));
      // grid : thin line every 1/n, thick line on integers
      for (let i = 0; i <= 4 * L.n; i++) {
        const isInt = i % L.n === 0;
        const w = isInt ? 3 : 1;
        const col = isInt ? colors.gray : '#d8dde6';
        const gx = P.left + (i * P.unit) / L.n;
        const gy = P.top + (i * P.unit) / L.n;
        T(game.add.geom.rect(gx - w / 2, P.top, w, P.size, col, 1, col, 0));
        T(game.add.geom.rect(P.left, gy - w / 2, P.size, w, col, 1, col, 0));
      }
      // axes
      T(game.add.geom.rect(P.left, P.oy - 3, P.size, 6, colors.black, 1, colors.black, 0));
      T(game.add.geom.rect(P.ox - 3, P.top, 6, P.size, colors.black, 1, colors.black, 0));
      T(fracKit.label(P.left + P.size + 34, P.oy, 'x', 40, colors.blueDark));
      T(fracKit.label(P.ox, P.top - 34, 'y', 40, colors.blueDark));
      // integer labels
      for (let v = L.min; v <= L.max; v++) {
        if (v === 0) continue;
        T(fracKit.label(P.ox + v * P.unit, P.oy + 34, v, 30, colors.blueDark, false));
        T(fracKit.label(P.ox - 34, P.oy - v * P.unit, v, 30, colors.blueDark, false));
      }
      T(fracKit.label(P.ox - 26, P.oy + 30, 0, 30, colors.blueDark, false));

      // guides + ghost marker (hover / answer)
      self.ui.vGuide = T(game.add.geom.rect(0, P.top, 4, P.size, fracKit.ORANGE, 0.8, fracKit.ORANGE, 0));
      self.ui.hGuide = T(game.add.geom.rect(P.left, 0, P.size, 4, fracKit.ORANGE, 0.8, fracKit.ORANGE, 0));
      self.ui.ghost = T(game.add.geom.circle(0, 0, 36, colors.black, 3, fracKit.ORANGE, 0.9));
      self.ui.ghost.anchor(0.5, 0.5);
      [self.ui.vGuide, self.ui.hGuide, self.ui.ghost].forEach((o) => (o.alpha = 0));

      // mode b : the treasure
      if (gameMode === 'b') {
        const t = T(game.add.geom.circle(self.utils.toX(L.px), self.utils.toY(L.py), 42, colors.black, 4, colors.red, 1));
        t.anchor(0.5, 0.5);
        T(fracKit.label(self.utils.toX(L.px), self.utils.toY(L.py), 'X', 34, colors.white));
      }
    },
    renderPanel: () => {
      const L = self.level;
      const T = (o) => fracKit.track(self, o);
      T(fracKit.label(1230, 470, 'x =', 70, colors.blueDark));
      T(fracKit.label(1230, 630, 'y =', 70, colors.blueDark));
      self.ui.xDisplay = fracKit.numberDisplay(1480, 470, 76, colors.blueDark);
      self.ui.yDisplay = fracKit.numberDisplay(1480, 630, 76, colors.blueDark);
      T(self.ui.xDisplay.els);
      T(self.ui.yDisplay.els);
      if (gameMode === 'a') {
        self.utils.show(self.ui.xDisplay, L.px);
        self.utils.show(self.ui.yDisplay, L.py);
      } else {
        self.ui.xDisplay.setText('?');
        self.ui.yDisplay.setText('?');
      }
      T(fracKit.label(1400, 790, fracKit.t('p1_hint', 'Cada quadradinho mede'), 30, colors.blue, false));
      T(fracKit.fraction(1400, 870, 1, L.n, 44, colors.blue).els);
    },
    renderMainUI: () => {
      const lines =
        gameMode === 'a'
          ? [fracKit.t('planeOne_intro_a1', 'Encontre o ponto no mapa e'), fracKit.t('planeOne_intro_a2', 'clique para fincar a bandeira.')]
          : [fracKit.t('planeOne_intro_b1', 'Clique no eixo x e depois no eixo y'), fracKit.t('planeOne_intro_b2', 'para dizer onde está o tesouro.')];
      self.ui.message = game.add.text(
        context.canvas.width / 2, 170, lines[0] + '\n' + lines[1], textStyles.h1_
      );
    },
    renderExplanationUI: () => {
      const L = self.level;
      const A = self.control.answer;
      const ok = self.control.isCorrect;
      const vt = (p) => fracKit.valueText(p, L.n);
      const abs = (p) => fracKit.valueText(Math.abs(p), L.n);
      fracKit.explanation(self, {
        isCorrect: ok,
        keepLayer: true,
        rect: { left: 1060, top: 230, W: 780, H: 700 },
        title: ok
          ? fracKit.t('p1_explain_title_ok', 'Encontrou o tesouro!')
          : fracKit.t('p1_explain_title_wrong', 'Vamos ver onde estava'),
        draw: (box) => {
          const tokens = [
            { t: '(' }, ...fracKit.valueTokens(L.px, L.n, colors.blueDark),
            { t: ',' }, ...fracKit.valueTokens(L.py, L.n, colors.blueDark), { t: ')' },
          ];
          box.els.push(...fracKit.expression(box.cx, box.top + 230, tokens, 60).els);
          const steps = [
            `Em x andamos ${abs(L.px)} para ${L.px >= 0 ? 'a direita' : 'a esquerda'}.`,
            `Em y andamos ${abs(L.py)} para ${L.py >= 0 ? 'cima' : 'baixo'}.`,
            `Entre dois inteiros há ${L.n} partes de 1/${L.n}.`,
          ];
          fracKit.lines(box, box.cx, box.top + 360, steps, 30, 60);
          if (!ok && A) {
            box.els.push(fracKit.label(box.cx, box.bodyBottom - 6, `Você marcou (${vt(A.px)} , ${vt(A.py)}).`, 30, colors.red));
          }
          if (!ok) {
            // show the right position on the map
            const t = game.add.geom.circle(self.utils.toX(L.px), self.utils.toY(L.py), 42, colors.black, 4, colors.green, 1);
            t.anchor(0.5, 0.5);
          }
        },
      });
    },
    endLevel: () => {
      game.state.start('map');
    },

    // HANDLERS
    inPlane: (x, y, m) => {
      const P = self.plane;
      return x >= P.left - m && x <= P.left + P.size + m && y >= P.top - m && y <= P.top + P.size + m;
    },
    moveGhost: (px, py) => {
      const G = self.ui;
      G.ghost.x = self.utils.toX(px);
      G.ghost.y = self.utils.toY(py);
      G.vGuide.x = G.ghost.x - 2;
      G.hGuide.y = G.ghost.y - 2;
      [G.ghost, G.vGuide, G.hGuide].forEach((o) => (o.alpha = 1));
    },
    commit: (px, py) => {
      const L = self.level;
      game.timer.stop();
      self.control.hasClicked = true;
      self.control.answer = { px, py };
      document.body.style.cursor = 'auto';
      self.utils.moveGhost(px, py);
      self.utils.show(self.ui.xDisplay, px);
      self.utils.show(self.ui.yDisplay, py);
      if (self.ui.message) self.ui.message.alpha = 0;

      fracKit.result(self, px === L.px && py === L.py);
      fracKit.postScore(self, gameOperation, `n:${L.n} target:${L.px},${L.py} ans:${px},${py}`);
    },
    /** mode b : which axis is the mouse near ? */
    axisAt: (x, y) => {
      const P = self.plane;
      const nearX = Math.abs(y - P.oy) <= 40 && x >= P.left - 20 && x <= P.left + P.size + 20;
      const nearY = Math.abs(x - P.ox) <= 40 && y >= P.top - 20 && y <= P.top + P.size + 20;
      if (nearX && nearY) return Math.abs(y - P.oy) <= Math.abs(x - P.ox) ? 'x' : 'y';
      return nearX ? 'x' : nearY ? 'y' : null;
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
          if (self.utils.inPlane(x, y, 20)) {
            if (audioStatus) game.audio.popSound.play();
            self.utils.commit(self.utils.snapX(x), self.utils.snapY(y));
          }
        } else {
          const axis = self.utils.axisAt(x, y);
          if (axis) {
            if (audioStatus) game.audio.popSound.play();
            if (axis === 'x') {
              C.chosenX = self.utils.snapX(x);
              self.ui.vGuide.x = self.utils.toX(C.chosenX) - 2;
              self.ui.vGuide.alpha = 1;
              self.utils.show(self.ui.xDisplay, C.chosenX);
            } else {
              C.chosenY = self.utils.snapY(y);
              self.ui.hGuide.y = self.utils.toY(C.chosenY) - 2;
              self.ui.hGuide.alpha = 1;
              self.utils.show(self.ui.yDisplay, C.chosenY);
            }
            if (C.chosenX !== null && C.chosenY !== null) self.utils.commit(C.chosenX, C.chosenY);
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
          if (self.utils.inPlane(x, y, 20)) {
            self.utils.moveGhost(self.utils.snapX(x), self.utils.snapY(y));
            document.body.style.cursor = 'pointer';
          } else {
            [self.ui.ghost, self.ui.vGuide, self.ui.hGuide].forEach((o) => (o.alpha = 0));
            document.body.style.cursor = 'auto';
          }
        } else {
          const axis = self.utils.axisAt(x, y);
          // live preview on the axis that is still free
          if (C.chosenX === null) {
            if (axis === 'x') {
              self.ui.vGuide.x = self.utils.toX(self.utils.snapX(x)) - 2;
              self.ui.vGuide.alpha = 0.5;
              self.utils.show(self.ui.xDisplay, self.utils.snapX(x));
            } else {
              self.ui.vGuide.alpha = 0;
              self.ui.xDisplay.setText('?');
            }
          }
          if (C.chosenY === null) {
            if (axis === 'y') {
              self.ui.hGuide.y = self.utils.toY(self.utils.snapY(y)) - 2;
              self.ui.hGuide.alpha = 0.5;
              self.utils.show(self.ui.yDisplay, self.utils.snapY(y));
            } else {
              self.ui.hGuide.alpha = 0;
              self.ui.yDisplay.setText('?');
            }
          }
          document.body.style.cursor = axis ? 'pointer' : 'auto';
        }
      }

      navigation.onInputOver(x, y);
      game.render.all();
    },
  },

  fetch: {
    /** see fracKit.postScore() (line_oper = 'first' or 'full') */
    postScore: function () {},
  },
};
