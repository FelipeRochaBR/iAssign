/******************************
 * fractionKit.js
 *
 * Helpers shared by the new fraction game states:
 *   squareThree : multiplication of fractions (area model)
 *   squareFour  : division of fractions (pieces that fit / sharing)
 *   planeOne    : fractions on the Cartesian plane
 *   mixedOne    : mixed numbers <-> improper fractions
 *
 * Load this file BEFORE those states (e.g. in index.html / the Moodle loader).
 ******************************/
const fracKit = {
  // Vertical offset (fraction of the font size) between the 'y' passed to
  // game.add.text() and the visual centre of the glyphs. If texts look a bit
  // too high/low in your engine build, tune ONLY this number.
  TEXT_BASELINE: 0.36,
  ORANGE: '#e09800',

  /* ------------------------------ maths ------------------------------ */
  rand: (min, max) => Math.floor(Math.random() * (max - min + 1)) + min,
  pick: (list) => list[fracKit.rand(0, list.length - 1)],
  gcd: (a, b) => {
    a = Math.abs(a);
    b = Math.abs(b);
    while (b) [a, b] = [b, a % b];
    return a || 1;
  },
  simplify: (n, d) => {
    const g = fracKit.gcd(n, d);
    return { n: n / g, d: d / g };
  },
  /** num/den (num may be negative) -> { neg, whole, n, d } simplified mixed number */
  toMixed: (num, den) => {
    const s = fracKit.simplify(Math.abs(num), den);
    return {
      neg: num < 0,
      whole: Math.floor(s.n / s.d),
      n: s.n % s.d,
      d: s.d,
    };
  },
  /** "2 1/4", "-1/2", "3" */
  valueText: (num, den) => {
    const v = fracKit.toMixed(num, den);
    const sign = v.neg && (v.whole || v.n) ? '-' : '';
    if (v.n === 0) return sign + v.whole;
    if (v.whole === 0) return sign + v.n + '/' + v.d;
    return sign + v.whole + ' ' + v.n + '/' + v.d;
  },
  /** tokens for fracKit.expression() representing num/den as integer, fraction or mixed */
  valueTokens: (num, den, color) => {
    const v = fracKit.toMixed(num, den);
    const out = [];
    if (v.neg && (v.whole || v.n)) out.push({ t: '-', color });
    if (v.n === 0) out.push({ t: String(v.whole), color });
    else if (v.whole === 0) out.push({ f: [v.n, v.d], color });
    else out.push({ m: [v.whole, v.n, v.d], color });
    return out;
  },

  /* ------------------------------ text ------------------------------- */
  /** language string with PT-BR fallback (so the states work before lang files are updated) */
  t: (key, fallback) => {
    const v = game.lang && game.lang[key];
    return v ? String(v).replace(/\\n/g, '\n') : fallback;
  },
  family: () =>
    (typeof font !== 'undefined' && font.families && font.families.default) ||
    'Arial, sans-serif',
  /** single-line text whose visual centre is (x, cy) */
  label: (x, cy, str, size, color, bold) =>
    game.add.text(x, cy + size * fracKit.TEXT_BASELINE, String(str), {
      ...textStyles.p_,
      fill: color || colors.blueDark,
      font: `${bold === false ? '' : 'bold '}${size}px ${fracKit.family()}`,
    }),

  /** stacked fraction centred at (x, cy). returns { els:[num, den, line], width } */
  fraction: (x, cy, n, d, size, color) => {
    const k = fracKit.TEXT_BASELINE;
    const c = color || colors.black;
    const lh = Math.round(size * 0.95);
    const style = { ...textStyles.fraction, fill: c, font: `bold ${size}px monospace` };
    const digits = Math.max(String(n).length, String(d).length);
    const width = Math.round(size * (0.5 + 0.6 * digits) + 16);
    const num = game.add.text(x, cy - lh / 2 + size * k, String(n), style);
    const den = game.add.text(x, cy + lh / 2 + size * k, String(d), style);
    const line = game.add.geom.rect(x, cy, width, Math.max(3, Math.round(size * 0.07)), c, 1, c, 0);
    line.anchor(0.5, 0.5);
    return { els: [num, den, line], width };
  },

  /**
   * Horizontal expression centred at (cx, cy).
   * tokens: { f:[n,d] } fraction | { m:[w,n,d] } mixed number | { t:'x' } text; optional { color }
   * returns { els, refs, width } where refs[i] are the objects of token i
   * (for fractions refs[i][0] is the numerator text; set refs[i][0].name = '3' to change it).
   */
  expression: (cx, cy, tokens, size, color) => {
    const base = color || colors.black;
    const gap = Math.round(size * 0.2);
    const tw = (s) => Math.round(size * 0.62 * String(s).length + size * 0.3);
    const fw = (n, d) =>
      Math.round(size * (0.5 + 0.6 * Math.max(String(n).length, String(d).length)) + 16);
    const widths = tokens.map((t) =>
      t.f ? fw(t.f[0], t.f[1]) : t.m ? tw(t.m[0]) + fw(t.m[1], t.m[2]) : tw(t.t)
    );
    const total = widths.reduce((s, w) => s + w, 0) + gap * (tokens.length - 1);
    let x = cx - total / 2;
    const els = [];
    const refs = [];
    tokens.forEach((t, i) => {
      const c = t.color || base;
      let r;
      if (t.f) {
        r = fracKit.fraction(x + widths[i] / 2, cy, t.f[0], t.f[1], size, c).els;
      } else if (t.m) {
        const ww = tw(t.m[0]);
        r = [fracKit.label(x + ww / 2, cy, t.m[0], size, c)];
        r.push(...fracKit.fraction(x + ww + fw(t.m[1], t.m[2]) / 2, cy, t.m[1], t.m[2], size, c).els);
      } else {
        r = [fracKit.label(x + widths[i] / 2, cy, t.t, size, c)];
      }
      refs.push(r);
      els.push(...r);
      x += widths[i] + gap;
    });
    return { els, refs, width: total };
  },

  /**
   * Live number widget: shows  [-] whole  n/d  and can be updated without creating new objects.
   *   widget.set({ neg, whole, n, d })   (whole is hidden when 0 and n > 0; fraction hidden when n == 0)
   *   widget.setText('?')
   */
  numberDisplay: (x, cy, size, color) => {
    const k = fracKit.TEXT_BASELINE;
    const c = color || colors.black;
    const fsz = Math.round(size * 0.7);
    const lh = Math.round(fsz * 0.95);
    const style = (sz) => ({ ...textStyles.fraction, fill: c, font: `bold ${sz}px monospace` });
    const sign = game.add.text(x, cy + size * k, '-', style(size));
    const whole = game.add.text(x, cy + size * k, '0', style(size));
    const num = game.add.text(x, cy - lh / 2 + fsz * k, '0', style(fsz));
    const den = game.add.text(x, cy + lh / 2 + fsz * k, '1', style(fsz));
    const line = game.add.geom.rect(x, cy, fsz * 1.5, Math.max(3, Math.round(fsz * 0.08)), c, 1, c, 0);
    line.anchor(0.5, 0.5);
    const els = [sign, whole, num, den, line];

    const place = (hasWhole, hasFrac, digits) => {
      const fx = hasWhole ? x + size * 0.55 : x;
      [num, den, line].forEach((o) => (o.x = fx));
      line.width = Math.round(fsz * (0.7 + 0.6 * digits));
      whole.x = hasFrac && hasWhole ? x - size * 0.35 : x;
      sign.x = x - size * (hasWhole && hasFrac ? 0.95 : hasFrac ? 0.7 : 0.6);
    };
    const w = {
      els,
      set: (v) => {
        const showWhole = v.whole > 0 || v.n === 0;
        const showFrac = v.n > 0;
        sign.alpha = v.neg && (v.whole || v.n) ? 1 : 0;
        whole.name = String(v.whole);
        whole.alpha = showWhole ? 1 : 0;
        num.name = String(v.n);
        den.name = String(v.d);
        [num, den, line].forEach((o) => (o.alpha = showFrac ? 1 : 0));
        place(showWhole, showFrac, Math.max(String(v.n).length, String(v.d).length));
      },
      setText: (s) => {
        sign.alpha = 0;
        [num, den, line].forEach((o) => (o.alpha = 0));
        whole.name = s;
        whole.alpha = 1;
        place(true, false, 1);
        whole.x = x;
      },
    };
    w.set({ neg: false, whole: 0, n: 0, d: 1 });
    return w;
  },

  /* ----------------------------- objects ----------------------------- */
  /** remember an object (or array of objects) so the end screen can hide it */
  track: (st, obj) => {
    if (Array.isArray(obj)) obj.forEach((o) => fracKit.track(st, o));
    else if (obj) st.layer.push(obj);
    return obj;
  },
  hide: (list) =>
    list.forEach((o) => {
      if (Array.isArray(o)) fracKit.hide(o);
      else if (o && typeof o.alpha !== 'undefined') o.alpha = 0;
    }),
  button: (x, y, w, h, text, color) => {
    const rect = game.add.geom.rect(x, y, w, h, color, 1);
    rect.anchor(0.5, 0.5);
    const label = game.add.text(x, y + 16, text, textStyles.btn);
    return { rect, text: label };
  },
  hover: (b, x, y) => {
    const over = game.math.isOverIcon(x, y, b.rect);
    b.rect.scale = b.rect.initialScale * (over ? 1.1 : 1);
    b.text.style = over ? textStyles.btnLg : textStyles.btn;
    return over;
  },
  navigation: () => {
    if (moodle) {
      navigation.add.right(['audio']);
    } else {
      navigation.add.left(['back', 'menu'], 'customMenu');
      navigation.add.right(['audio']);
    }
  },

  /* ---------------------------- challenge ---------------------------- */
  challenge: {
    /** cfg: { title, subtitle, question ('\n' separated), preview (expression tokens), onAccept } */
    show: (st, cfg) => {
      const cx = context.canvas.width / 2;
      const cy = context.canvas.height / 2;
      const W = 1100;
      const H = 640;
      const top = cy - H / 2;
      const els = [];
      const card = game.add.geom.rect(cx, cy, W, H, colors.white, 0.97, colors.blueMenuLine, 4);
      card.anchor(0.5, 0.5);
      const ribbon = game.add.geom.rect(cx, top + 60, W, 120, colors.blueDark, 1);
      ribbon.anchor(0.5, 0.5);
      els.push(card, ribbon);
      els.push(fracKit.label(cx, top + 60, cfg.title, 52, colors.white));
      els.push(fracKit.label(cx, top + 170, cfg.subtitle || '', 30, colors.blue));
      cfg.question
        .split('\n')
        .forEach((line, i) => els.push(fracKit.label(cx, top + 240 + i * 44, line, 38, colors.blueDark)));
      els.push(...fracKit.expression(cx, top + 420, cfg.preview, 72, colors.blueDark).els);
      const btn = fracKit.button(
        cx, top + H - 70, 520, 90,
        fracKit.t('s_challenge_accept', 'Aceitar o desafio'),
        fracKit.ORANGE
      );
      els.push(btn.rect, btn.text);
      st.ui.challenge = { els, button: btn };
      st.control.showChallenge = true;
      st.control.onAccept = cfg.onAccept;
    },
    onDown: (st, x, y) => {
      const c = st.ui.challenge;
      if (c && game.math.isOverIcon(x, y, c.button.rect)) {
        if (audioStatus) game.audio.popSound.play();
        fracKit.hide(c.els);
        st.control.showChallenge = false;
        st.control.challengeAnsweredYes = true;
        document.body.style.cursor = 'auto';
        st.control.onAccept();
      }
    },
    onOver: (st, x, y) => {
      const c = st.ui.challenge;
      if (c) document.body.style.cursor = fracKit.hover(c.button, x, y) ? 'pointer' : 'auto';
    },
  },

  /* ---------------------------- end screen --------------------------- */
  /**
   * Explanation card (used for BOTH right and wrong answers).
   * cfg: { isCorrect, title, draw(box), rect?: {left,top,W,H}, keepLayer? }
   * box = { left, top, W, H, cx, bodyTop, bodyBottom, els }
   */
  explanation: (st, cfg) => {
    const cx = context.canvas.width / 2;
    const cy = context.canvas.height / 2;
    const r = cfg.rect || { left: cx - 780, top: cy - 430, W: 1560, H: 860 };
    if (!cfg.keepLayer) fracKit.hide(st.layer);
    const accent = cfg.isCorrect ? colors.green : colors.red;
    const els = [];
    els.push(game.add.geom.rect(r.left, r.top, r.W, r.H, colors.white, 1, accent, 6));
    els.push(game.add.geom.rect(r.left, r.top, r.W, 110, accent, 1, accent, 0));
    els.push(fracKit.label(r.left + r.W / 2, r.top + 55, cfg.title, 44, colors.white));
    const icon = game.add.image(
      r.left + r.W - 14, r.top + 14,
      cfg.isCorrect ? 'answer_correct' : 'answer_wrong', 90 / 256
    );
    icon.anchor(1, 0);
    els.push(icon);
    const box = {
      left: r.left, top: r.top, W: r.W, H: r.H, cx: r.left + r.W / 2,
      bodyTop: r.top + 130, bodyBottom: r.top + r.H - 140, els,
    };
    cfg.draw(box);
    const btn = fracKit.button(
      box.cx, r.top + r.H - 70, 460, 80,
      cfg.isCorrect ? game.lang.continue || 'Continuar' : game.lang.retry || 'Tentar de novo',
      accent
    );
    st.ui.explanation = btn;
    st.control.showExplanation = true;
    canGoToNextMapPosition = cfg.isCorrect;
  },
  /** several lines of body text, centred on x */
  lines: (box, x, y0, list, size, step, color) =>
    list.forEach((s, i) => box.els.push(fracKit.label(x, y0 + i * step, s, size, color || colors.blueDark, false))),
  explanationDown: (st, x, y) => {
    if (game.math.isOverIcon(x, y, st.ui.explanation.rect)) {
      if (audioStatus) game.audio.popSound.play();
      game.state.start('map');
    }
  },
  explanationOver: (st, x, y) => {
    document.body.style.cursor = fracKit.hover(st.ui.explanation, x, y) ? 'pointer' : 'auto';
  },

  /** sound + counters when an answer is given */
  result: (st, isCorrect) => {
    st.control.isCorrect = isCorrect;
    if (audioStatus) (isCorrect ? game.audio.okSound : game.audio.errorSound).play();
    if (isCorrect) {
      completedLevels++;
      if (isDebugMode) console.log('Completed Levels: ' + completedLevels);
    }
  },
  /** same 'line_' protocol used by the other states */
  postScore: (st, oper, detail) => {
    const data =
      '&line_game=' + gameName +
      '&line_mode=' + gameMode +
      '&line_oper=' + oper +
      '&line_leve=' + gameDifficulty +
      '&line_posi=' + curMapPosition +
      '&line_resu=' + st.control.isCorrect +
      '&line_time=' + game.timer.elapsed +
      '&line_deta=' + 'pos:' + curMapPosition + ' ' + detail;
    // FOR MOODLE
    sendToDatabase(data);
  },
};
