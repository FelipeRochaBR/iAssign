/******************************
 * This file holds game states.
 ******************************/

/** [GAME STATE]
 *
 * ..squareThree.. = gameName
 * ..../...\.....
 * ...a.....b.... = gameMode
 * .....\./......
 * ......|.......
 * ....times..... = gameOperation
 * ......|.......
 * ....1,2,3..... = gameDifficulty
 *
 * Theme : vegetable garden
 * Concept : 'a fraction OF a fraction' - the product is the overlap of two bands
 * Represent fractions as : unit square split in b columns x d rows
 *
 * Game modes can be :
 *
 *   a : Player paints the overlap
 *       Blue columns (a/b) and green rows (c/d) are given.
 *       Player clicks the little squares where both bands meet, then confirms.
 *   b : Player chooses the second factor
 *       Blue columns (a/b) and the orange result are given.
 *       Player hovers/clicks to choose how many rows (?/d) produce that result.
 *
 * Difficulty : denominators 1) 2,3   2) 2,3,4   3) 3,4,5
 *
 * Requires: fractionKit.js
 *
 * @namespace
 */
const squareThree = {
  ui: undefined,
  control: undefined,
  level: undefined,
  grid: undefined,
  layer: undefined,
  cells: undefined,

  /**
   * Main code
   */
  create: function () {
    this.layer = []; // everything hidden by the end screen
    this.cells = [];
    this.ui = {
      message: undefined,
      eq: undefined,
      rowLabel: undefined,
      rowBar: undefined,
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
      selectedRows: 0, // mode b
      selectedCells: 0, // mode a
    };

    renderBackground();
    fracKit.navigation();

    this.level = this.utils.generateLevel();
    this.utils.renderGrid();
    this.utils.renderPanel();

    const L = this.level;
    fracKit.challenge.show(this, {
      title: fracKit.t('s3_challenge_title', 'Desafio da horta'),
      subtitle: fracKit.t('s3_challenge_subtitle', 'Fração de uma fração'),
      question:
        gameMode === 'a'
          ? fracKit.t('s3_challenge_question_a', 'Que parte da horta fica\ncom as duas cores?')
          : fracKit.t('s3_challenge_question_b', 'Quantas linhas verdes dão\na parte laranja?'),
      preview: [
        { f: [L.a, L.b], color: colors.blueDark },
        { t: '×' },
        gameMode === 'a'
          ? { f: [L.c, L.d], color: colors.greenDark }
          : { f: ['?', L.d], color: colors.greenDark },
        { t: '=' },
        { t: '?', color: fracKit.ORANGE },
      ],
      onAccept: () => {
        self.utils.renderMainUI();
        game.timer.start(); // Set a timer for the current level (used in postScore())
      },
    });

    game.event.add('click', this.events.onInputDown);
    game.event.add('mousemove', this.events.onInputOver);
  },

  /**
   * Game loop
   */
  update: function () {
    // Short pause so the player sees the feedback, then the explanation
    if (self.control.hasClicked && !self.control.showExplanation) {
      self.control.delay++;
      if (self.control.delay === 70) self.utils.renderExplanationUI();
    }
    game.render.all();
  },

  utils: {
    // LEVEL
    generateLevel: () => {
      const pools = { 1: [2, 3], 2: [2, 3, 4], 3: [3, 4, 5] };
      const pool = pools[gameDifficulty] || pools[1];
      let a, b, c, d, tries = 0;
      do {
        b = fracKit.pick(pool);
        d = fracKit.pick(pool);
        a = fracKit.rand(1, b - 1);
        c = fracKit.rand(1, d - 1);
        tries++;
      } while (a * c < 2 && tries < 30); // avoid the (1/x)*(1/y) single-square level most times
      return { a, b, c, d, result: fracKit.simplify(a * c, b * d) };
    },

    // RENDERS
    renderGrid: () => {
      const L = self.level;
      const T = (o) => fracKit.track(self, o);
      const G = (self.grid = { x: 260, y: 360, w: 720, h: 540 });
      G.cw = G.w / L.b;
      G.ch = G.h / L.d;

      T(game.add.geom.rect(G.x, G.y, G.w, G.h, colors.white, 1, colors.black, 4));
      // factor 1 : first 'a' columns (blue)
      self.bandCols = T(
        game.add.geom.rect(G.x, G.y, G.cw * L.a, G.h, colors.blueLight, 0.7, colors.blueDark, 3)
      );
      // factor 2 : first 'c' rows (green) - in mode b it is the player who builds it
      self.bandRows = T(
        game.add.geom.rect(G.x, G.y, G.w, G.ch * L.c, colors.greenLight, 0.7, colors.greenDark, 3)
      );
      if (gameMode === 'b') self.bandRows.alpha = 0;

      // little squares
      for (let r = 0; r < L.d; r++) {
        for (let c = 0; c < L.b; c++) {
          const inOverlap = c < L.a && r < L.c;
          const given = gameMode === 'b' && inOverlap; // mode b: result is already painted
          const cell = T(
            game.add.geom.rect(
              G.x + c * G.cw, G.y + r * G.ch, G.cw, G.ch,
              given ? fracKit.ORANGE : 'transparent', 1, colors.gray, 2
            )
          );
          cell.col = c;
          cell.row = r;
          cell.inOverlap = inOverlap;
          cell.on = given;
          self.cells.push(cell);
        }
      }

      // factor 1 label (above the blue columns)
      T(game.add.geom.rect(G.x, G.y - 34, G.cw * L.a, 10, colors.blueDark, 1, colors.blueDark, 0));
      T(fracKit.fraction(G.x + (G.cw * L.a) / 2, G.y - 100, L.a, L.b, 52, colors.blueDark).els);

      // factor 2 label (left of the green rows)
      const rowsH = gameMode === 'a' ? G.ch * L.c : 0;
      self.ui.rowBar = T(
        game.add.geom.rect(G.x - 34, G.y, 12, rowsH, colors.greenDark, 1, colors.greenDark, 0)
      );
      if (gameMode === 'b') self.ui.rowBar.alpha = 0;
      self.ui.rowLabel = fracKit.fraction(
        G.x - 110,
        gameMode === 'a' ? G.y + (G.ch * L.c) / 2 : G.y + G.h / 2,
        gameMode === 'a' ? L.c : '?',
        L.d, 52, colors.greenDark
      );
      T(self.ui.rowLabel.els);
    },
    renderPanel: () => {
      const L = self.level;
      const tokens = [
        { f: [L.a, L.b], color: colors.blueDark },
        { t: '×' },
        gameMode === 'a'
          ? { f: [L.c, L.d], color: colors.greenDark }
          : { f: ['?', L.d], color: colors.greenDark },
        { t: '=' },
        gameMode === 'a'
          ? { f: ['?', L.b * L.d], color: fracKit.ORANGE }
          : { f: [L.a * L.c, L.b * L.d], color: fracKit.ORANGE },
      ];
      self.ui.eq = fracKit.expression(1400, 470, tokens, 64, colors.black);
      fracKit.track(self, self.ui.eq.els);

      if (gameMode === 'a') {
        self.ui.confirm = fracKit.button(
          1400, 720, 460, 90, fracKit.t('s3_confirm', 'Confirmar'), fracKit.ORANGE
        );
        fracKit.track(self, [self.ui.confirm.rect, self.ui.confirm.text]);
      }
    },
    renderMainUI: () => {
      const lines =
        gameMode === 'a'
          ? [
              fracKit.t('squareThree_intro_a1', 'Pinte os quadradinhos onde'),
              fracKit.t('squareThree_intro_a2', 'as duas cores se encontram.'),
            ]
          : [
              fracKit.t('squareThree_intro_b1', 'Passe o rato nas linhas e escolha'),
              fracKit.t('squareThree_intro_b2', 'quantas dão a parte laranja.'),
            ];
      self.ui.message = game.add.text(
        context.canvas.width / 2, 170, lines[0] + '\n' + lines[1], textStyles.h1_
      );
    },
    renderExplanationUI: () => {
      const L = self.level;
      const P = L.a * L.c;
      const Q = L.b * L.d;
      const s = L.result;
      const ok = self.control.isCorrect;
      fracKit.explanation(self, {
        isCorrect: ok,
        title: ok
          ? fracKit.t('s3_explain_title_ok', 'Multiplicar frações')
          : fracKit.t('s3_explain_title_wrong', 'Vamos ver como se resolve'),
        draw: (box) => {
          const tokens = [
            { f: [L.a, L.b], color: colors.blueDark },
            { t: '×' },
            { f: [L.c, L.d], color: colors.greenDark },
            { t: '=' },
            { f: [P, Q], color: fracKit.ORANGE },
          ];
          if (s.n !== P) tokens.push({ t: '=' }, { f: [s.n, s.d], color: colors.green });
          box.els.push(...fracKit.expression(box.cx, box.top + 240, tokens, 70).els);

          // mini garden
          const gx = box.left + 150, gy = box.top + 360, gw = 420, gh = 315;
          const cw = gw / L.b, ch = gh / L.d;
          for (let r = 0; r < L.d; r++) {
            for (let c = 0; c < L.b; c++) {
              const fill =
                c < L.a && r < L.c ? fracKit.ORANGE
                : c < L.a ? colors.blueLight
                : r < L.c ? colors.greenLight
                : colors.white;
              box.els.push(game.add.geom.rect(gx + c * cw, gy + r * ch, cw, ch, fill, 1, colors.gray, 2));
            }
          }
          box.els.push(fracKit.label(gx + gw / 2, gy + gh + 36, `${P} de ${Q} quadradinhos`, 28, colors.blueDark, false));

          const steps = [
            `1º  Multiplicamos os numeradores: ${L.a} × ${L.c} = ${P}`,
            `2º  Multiplicamos os denominadores: ${L.b} × ${L.d} = ${Q}`,
            s.n !== P
              ? `3º  Simplificamos: ${P}/${Q} = ${s.n}/${s.d}`
              : `3º  ${P}/${Q} já está na forma mais simples.`,
          ];
          fracKit.lines(box, box.left + 1060, box.top + 420, steps, 30, 70);

          if (!ok) {
            const mine =
              gameMode === 'a'
                ? `Você pintou ${self.control.selectedCells} de ${Q} quadradinhos.`
                : `Você escolheu ${self.control.selectedRows} de ${L.d} linhas.`;
            box.els.push(fracKit.label(box.cx, box.bodyBottom - 4, mine, 30, colors.red));
          }
        },
      });
    },
    endLevel: () => {
      game.state.start('map');
    },

    // HANDLERS
    cellAt: (x, y) => {
      const G = self.grid;
      const L = self.level;
      if (x < G.x || x >= G.x + G.w || y < G.y || y >= G.y + G.h) return null;
      const c = Math.floor((x - G.x) / G.cw);
      const r = Math.floor((y - G.y) / G.ch);
      return self.cells[r * L.b + c];
    },
    /** mode b : show the first 'rows' rows as the second factor (0 = hide) */
    previewRows: (rows) => {
      const G = self.grid;
      const txt = rows ? String(rows) : '?';
      self.bandRows.alpha = rows ? 0.7 : 0;
      self.ui.rowBar.alpha = rows ? 1 : 0;
      if (rows) {
        self.bandRows.height = G.ch * rows;
        self.ui.rowBar.height = G.ch * rows;
      }
      self.ui.rowLabel.els[0].name = txt;
      self.ui.eq.refs[2][0].name = txt;
    },
    clickCell: (cell) => {
      if (audioStatus) game.audio.popSound.play();
      if (gameMode === 'a') {
        cell.on = !cell.on;
        cell.fillColor = cell.on ? fracKit.ORANGE : 'transparent';
        self.control.selectedCells = self.cells.filter((c) => c.on).length;
        self.ui.eq.refs[4][0].name = String(self.control.selectedCells);
        if (self.ui.message) self.ui.message.alpha = 0;
      } else {
        self.control.selectedRows = cell.row + 1;
        self.utils.commit();
      }
    },
    commit: () => {
      const L = self.level;
      game.timer.stop();
      self.control.hasClicked = true;
      document.body.style.cursor = 'auto';

      let ok;
      if (gameMode === 'a') {
        ok = self.cells.every((c) => c.on === c.inOverlap);
        self.cells.forEach((c) => {
          if (c.on && !c.inOverlap) c.fillColor = colors.red; // painted by mistake
          else if (!c.on && c.inOverlap) c.fillColor = colors.greenLight; // missed
        });
        fracKit.hide([self.ui.confirm.rect, self.ui.confirm.text]);
      } else {
        ok = self.control.selectedRows === L.c;
      }
      fracKit.result(self, ok);

      fracKit.postScore(
        self, 'times',
        `frac:${L.a}/${L.b}x${L.c}/${L.d} sel:` +
          (gameMode === 'a' ? self.control.selectedCells : self.control.selectedRows)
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
        const cell = self.utils.cellAt(x, y);
        if (cell) self.utils.clickCell(cell);
        else if (gameMode === 'a' && game.math.isOverIcon(x, y, self.ui.confirm.rect)) {
          if (self.control.selectedCells > 0) self.utils.commit();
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
        const cell = self.utils.cellAt(x, y);
        if (gameMode === 'b') self.utils.previewRows(cell ? cell.row + 1 : 0);
        const overConfirm = gameMode === 'a' && fracKit.hover(self.ui.confirm, x, y);
        document.body.style.cursor = cell || overConfirm ? 'pointer' : 'auto';
      }

      navigation.onInputOver(x, y);
      game.render.all();
    },
  },

  fetch: {
    /**
     * Saves players data after level ends - see fracKit.postScore()
     * (line_oper = 'times').
     */
    postScore: function () {},
  },
};
