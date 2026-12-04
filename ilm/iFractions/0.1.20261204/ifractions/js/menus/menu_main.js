/******************************
 * This file holds game states.
 ******************************/

/** [MAIN MENU STATE] Screen where the user can select a game.
 *
 * @namespace
 */
const menuState = {
  /**
   * Main code
   */
  create: function () {
    // FOR MOODLE
    if (moodle && iLMparameters.iLM_PARAM_SendAnswer == 'false') {
      // Student role

      playerName = game.lang.student; // TODO pegar o nome do aluno no bd do moodle
      try {
        getiLMContent();
      } catch (error) {
        console.error(
          'Game error: Could not load the iLM Content on Moodle. ' + error
        );
      }
    } else {
      // FOR MOODLE
      if (moodle && iLMparameters.iLM_PARAM_SendAnswer == 'true') {
        playerName = game.lang.professor;
      } else {
        // reset game values
        gameId = null;
        gameMode = null;
        gameOperation = null;
        gameDifficulty = null;
        showFractions = true;

        // Nome do jogador logado (o estado 'name' é pulado no fluxo direto,
        // então playerName nunca é definido sem isso — ficava "undefined").
        try {
          const userData = JSON.parse(localStorage.getItem('user_data') || '{}');
          playerName = userData.full_name || game.lang.student || 'Jogador';
        } catch (error) {
          playerName = game.lang.student || 'Jogador';
        }
      }

      renderBackground();

      if (window.ngInstallLang) window.ngInstallLang(); // textos dos jogos novos no idioma atual

      // Overtitle: Welcome, <player name>!
      game.add.text(
        context.canvas.width / 2,
        60,
        game.lang.welcome + ', ' + playerName + '!',
        { ...textStyles.h3_, fill: colors.maroon }
      );
      // Duas telas no mesmo menu (só o estudante tem a de exercícios):
      //   'games'     os jogos
      //   'exercises' só os exercícios que o estudante precisa resolver
      const adaptiveOn = !!(window.ifrAdaptive && window.ifrAdaptive.enabled());
      if (!adaptiveOn) this.view = 'games';
      const showExercises = adaptiveOn && this.view === 'exercises';

      // Botão "Voltar aos jogos" no cabeçalho "iFractions game :: by LInE" (index.html): só na tela de exercícios
      const backBtn = document.getElementById('ifr-back-games');
      if (backBtn) {
        const strip = document.getElementById('ifr-game-heading');
        if (strip) strip.style.display = showExercises ? 'flex' : 'none';
        backBtn.onclick = () => {
          if (location.hash === '#exercicios') history.replaceState(null, '', location.pathname + location.search);
          menuState.view = 'games';
          game.state.start('menu');
        };
      }

      // Title : Select a game | Seus exercícios
      game.add.text(context.canvas.width / 2, 120, showExercises ? 'SEUS EXERCÍCIOS' : game.lang.menu_title, {
        ...textStyles.h1_,
        fill: colors.green,
      });
      // Subtitle : <game mode>
      this.lbl_game = game.add.text(
        context.canvas.width / 2,
        170,
        '',
        textStyles.h2_
      );

      // Loads navigation icons
      navigation.add.right(['audio', 'lang']);

      this.menuIcons = [];

      // --------------------------- GAME ICONS

      // O estudante ganha um 4º quadro na mesma linha: "Gerar novos exercícios"
      // (só quando as regras do botão permitem: window.ifrAdaptive.canGenerate())
      // O quadro «Gerar novos exercícios» saiu do jogo: agora é o item «Gerar novos exercícios» do menu, ao lado de «Jogar».
      const showGenerate = false;
      const tiles = gameList.length + (showGenerate ? 1 : 0);
      // Até 5 quadros ficam numa linha (como sempre foi); com mais jogos o menu usa duas linhas
      const perRow = tiles > 5 ? Math.ceil(tiles / 2) : tiles;
      const rows = Math.ceil(tiles / perRow);
      const offset = game.math.getOffset(context.canvas.width, perRow);
      const tileScale = rows === 1 ? 1.5 : 1.3;
      const k = tileScale / 1.5; // reduz também o selo de informação e os textos
      const tileX = (n) => offset * ((n % perRow) + 1);
      const tileY = (n) =>
        rows === 1 ? context.canvas.height / 2 - 70 : context.canvas.height / 2 - 200 + Math.floor(n / perRow) * 300;

      for (let i = 0; !showExercises && i < gameList.length; i++) {
        const x = tileX(i);
        const y = tileY(i);
        const icon = game.add.image(x, y, gameList[i].assets.menu.gameNameBtn, tileScale);
        icon.anchor(0.5, 0.5);

        icon.gameId = i;
        icon.iconType = 'game';

        this.menuIcons.push(icon);

        // "more information" button
        const infoIcon = game.add.image(x + 110 * k, y - 120 * k, 'info', 0.8 * k, 0.6);
        infoIcon.anchor(0.5, 0.5);
        infoIcon.iconType = 'infoIcon';
        infoIcon.id = i;
        infoIcon.description = 'info_description';
        this.menuIcons.push(infoIcon);
      }

      // --------------------------- EXERCÍCIOS (Trilha das Conquistas, só estudante)

      if (showExercises) this.addExerciseView();
      else if (showGenerate) this.addGenerateButton(tileX(tiles - 1), tileY(tiles - 1), tileScale);

      // --------------------------- INFO BOX

      this.setInfoBoxes();

      // ------------- EVENTS

      game.event.add('click', this.onInputDown);
      game.event.add('mousemove', this.onInputOver);

      if (isDebugMode && debugState.menu.skip) {
        // programmatically select a game
        const id = debugState.menu.id;
        gameId = id;
        gameName = gameList[id].gameName;
        gameShape = gameList[id].gameShape;
        audioStatus = debugState.menu.audioStatus || false;
        const selectedGame = gameList[id];
        self.menuIcons = selectedGame.gameTitle
          ? selectedGame.gameTitle()
          : game.lang[gameShape] + ' ' + (gameName.slice(-3) === 'One' ? 'I' : 'II');
        game.state.start('customMenu');
      }
    }
  },

  /** Cores e nomes dos tipos de exercício (iguais ao painel de index.html). */
  exerciseTypes: {
    reforco: { label: 'Reforço', color: '#b30000' },
    desafio: { label: 'Desafio', color: '#003cb3' },
    progresso: { label: 'Prática', color: '#0277bd' },
    confirmacao: { label: 'Confirmação', color: '#00804d' },
    avanco: { label: 'Avanço', color: '#6a1b9a' },
  },

  /** Botão verde, centrado em (x, y), que se comporta como um ícone do menu. */
  addCanvasButton: function (x, y, w, h, label, iconType, fill) {
    const btn = game.add.geom.rect(x, y, w, h, fill || colors.green, 1, colors.white, 4);
    btn.anchor(0.5, 0.5);
    btn.iconType = iconType;
    this.menuIcons.push(btn);
    game.add.text(x, y + 14, label, { ...textStyles.h3_, fill: colors.white, font: `bold ${font.sizes.h3} ${font.families.default}` });
    return btn;
  },

  /**
   * Imagem do botão "Gerar novos exercícios" no mesmo formato dos ícones dos
   * jogos (icons_menu/*.png: 130×119, fundo branco, borda azul #385D8A de 3 px,
   * cantos arredondados). Desenhada uma vez num canvas e guardada no cache de
   * imagens do jogo, para ser usada com game.add.image como os outros ícones.
   */
  generateIconKey: function () {
    const key = 'ifr_generate_btn';
    if (game.image[key]) return key;
    const W = 130, H = 119, r = 16;
    const cv = document.createElement('canvas');
    cv.width = W; cv.height = H;
    const c = cv.getContext('2d');
    const rounded = (x, y, w, h, rad) => {
      c.beginPath();
      c.moveTo(x + rad, y);
      c.arcTo(x + w, y, x + w, y + h, rad);
      c.arcTo(x + w, y + h, x, y + h, rad);
      c.arcTo(x, y + h, x, y, rad);
      c.arcTo(x, y, x + w, y, rad);
      c.closePath();
    };
    rounded(1.5, 1.5, W - 3, H - 3, r);
    c.fillStyle = '#ffffff';
    c.fill();
    c.lineWidth = 3;
    c.strokeStyle = '#385D8A';
    c.stroke();
    // folha de exercício com um "+" verde
    rounded(32, 12, 48, 62, 6);
    c.fillStyle = '#eef3fb';
    c.fill();
    c.lineWidth = 2.5;
    c.strokeStyle = '#385D8A';
    c.stroke();
    c.strokeStyle = '#9fb3d1';
    c.lineWidth = 3;
    [27, 38, 49].forEach((y) => { c.beginPath(); c.moveTo(40, y); c.lineTo(72, y); c.stroke(); });
    c.beginPath();
    c.arc(84, 67, 19, 0, Math.PI * 2);
    c.fillStyle = '#00804d';
    c.fill();
    c.strokeStyle = '#ffffff';
    c.lineWidth = 6;
    c.lineCap = 'round';
    c.beginPath(); c.moveTo(84, 58); c.lineTo(84, 76); c.stroke();
    c.beginPath(); c.moveTo(75, 67); c.lineTo(93, 67); c.stroke();
    c.fillStyle = '#ffffff';
    c.fillRect(6, 86, W - 12, 28);
    c.strokeStyle = '#385D8A';
    c.lineWidth = 1;
    c.strokeRect(6, 86, W - 12, 28);
    c.fillStyle = '#1a2b4a';
    c.font = 'bold 10px Arial, sans-serif';
    c.textAlign = 'center';
    c.textBaseline = 'middle';
    c.fillText('Gerar novos', W / 2, 95);
    c.fillText('exercícios', W / 2, 106);
    game.image[key] = cv;
    return key;
  },

  /**
   * Tela dos jogos: quadro "Gerar novos exercícios" na mesma linha e no mesmo
   * formato dos jogos. Gera os exercícios pela Trilha das Conquistas (BKT + Graph KT)
   * e abre a tela "Seus exercícios".
   */
  addGenerateButton: function (x, y, tileScale) {
    // x, y e escala vêm da mesma grade dos jogos (uma ou duas linhas)
    y = y === undefined ? context.canvas.height / 2 - 70 : y;
    tileScale = tileScale || 1.5;
    const k = tileScale / 1.5;
    const icon = game.add.image(x, y, this.generateIconKey(), tileScale);
    icon.anchor(0.5, 0.5);
    icon.iconType = 'generate';
    this.menuIcons.push(icon);

    // Exercícios já pendentes: selo no lugar do botão de informação dos jogos
    const pend = window.ifrAdaptive.pending().length;
    if (pend) {
      const by = y - 120 * k;
      game.add.geom.circle(x + 110 * k, by, 56 * k, colors.white, 4, colors.red, 1);
      game.add.text(x + 110 * k, by + 12 * k, String(pend), { ...textStyles.h3_, fill: colors.white, font: `bold ${Math.round(34 * k)}px ${font.families.default}` });
    }
    const why = { professor: 'Novos exercícios do professor', solicitado: 'Exercícios que você pediu', erros: 'Reforço: vários erros recentes' }[window.ifrAdaptive.buttonReason()];
    if (why) game.add.text(x, y + 190 * k, why, { ...textStyles.p_, fill: colors.gray });
  },

  /**
   * Tela de exercícios: só os exercícios pendentes do estudante, cada um com a
   * imagem do jogo, o tipo, a operação e o nível. Clicar abre a partida configurada.
   */
  addExerciseView: function () {
    const adaptive = window.ifrAdaptive;
    const W = context.canvas.width;
    const busy = adaptive.isGenerating();
    const list = adaptive.pending().slice(0, 6);
    const tileH = 330;
    const rowY = 540; // centro dos quadros

    if (busy) {
      game.add.text(W / 2, rowY, 'Gerando exercícios pela sua Trilha das Conquistas…', { ...textStyles.h2_, fill: colors.blue });
    } else if (!list.length) {
      game.add.text(W / 2, rowY - 20, 'Nenhum exercício para resolver agora.', { ...textStyles.h2_, fill: colors.blue });
      game.add.text(W / 2, rowY + 40, adaptive.message() || 'Você está em dia com a sua Trilha das Conquistas — continue jogando!', { ...textStyles.p_, fill: colors.maroon });
      game.add.text(W / 2, rowY + 90, 'Quer continuar a praticar? Peça mais exercícios, ou de nível mais avançado, na sua Trilha das Conquistas.', { ...textStyles.p_, fill: colors.blue });
    } else {
      game.add.text(W / 2, 250, 'Escolhidos pela sua Trilha das Conquistas — clique num exercício para resolver', { ...textStyles.p_, fill: colors.maroon });
      if (adaptive.message()) {
        game.add.text(W / 2, 300, adaptive.message(), { ...textStyles.p_, fill: colors.blue });
      }
    }

    const offset = game.math.getOffset(W, list.length);
    // quadros mais largos quando há espaço; letra menor quando há 5-6 exercícios
    const tileW2 = Math.min(320, offset - 24);
    const small = tileW2 < 300 ? { font: `24px ${font.families.default}` } : {};
    list.forEach((ex, i) => {
      if (busy) return;
      const x = offset * (i + 1);
      const t = this.exerciseTypes[ex.tipo] || this.exerciseTypes.progresso;
      const gameIndex = gameList.findIndex((g) => g.gameName === ex.game_name);

      const tile = game.add.geom.rect(x, rowY, tileW2, tileH, colors.white, 1, t.color, 6);
      tile.anchor(0.5, 0.5);
      tile.iconType = 'exercise';
      tile.exercise = ex;
      this.menuIcons.push(tile);

      game.add.text(x, rowY - 122, t.label, { ...textStyles.p_, fill: t.color, font: `bold ${font.sizes.p} ${font.families.default}` });
      if (gameIndex >= 0) {
        const img = game.add.image(x, rowY - 20, gameList[gameIndex].assets.menu.gameNameBtn, 1.1);
        img.anchor(0.5, 0.5);
      }
      game.add.text(x, rowY + 92, ex.jogo || '', { ...textStyles.p_, fill: colors.gray, ...small });
      game.add.text(x, rowY + 128, (ex.operacao || '') + ' · nível ' + ex.difficulty, { ...textStyles.p_, ...small });
    });

  },

  setInfoBoxes: function () {
    self.infoBox = document.querySelector('.ifr-modal');

    // When the user clicks on the 'x', close the modal
    document.querySelector('.ifr-modal__closeButton').onclick = function () {
      self.infoBox.style.display = 'none';
    };

    // When the user clicks anywhere outside of the modal, close it
    window.onclick = function (event) {
      if (event.target == self.infoBox) {
        self.infoBox.style.display = 'none';
      }
    };
  },

  /**
   * Displays game menu information boxes.
   */
  showInfoBox: function (icon) {
    if (
      gameList[icon.id] &&
      gameList[icon.id].assets &&
      gameList[icon.id].assets.menu &&
      gameList[icon.id].assets.menu.infoBox
    ) {
      self.infoBox.style.display = 'block';

      const data = gameList[icon.id].assets.menu.infoBox();

      const content = `<h3>${data.title}</h3>
      <p>${data.body}</p>
      ${data.img}`;

      document.querySelector('.ifr-modal__infobox').innerHTML = content;
    } else {
      console.error('Error: no info box was setup for this game.');
    }
  },

  /**
   * Saves info from selected game and goes to next state
   *
   * @param {object} icon clicked icon
   */
  load: function (icon) {
    if (audioStatus) game.audio.popSound.play();

    switch (icon.iconType) {
      case 'infoIcon':
        self.showInfoBox(icon);
        break;
      case 'game':
        gameId = icon.gameId;
        gameName = gameList[gameId].gameName;
        gameShape = gameList[gameId].gameShape;

        if (!gameList.find((game) => game.gameName === gameName))
          console.error('Game error: the name of the game is not valid.');
        if (isDebugMode) console.log('Game Name: ' + gameName);

        self.menuIcons = self.lbl_game.name;

        game.state.start('customMenu');
        break;
      case 'exercise': // abre o exercício já configurado (jogo, operação, nível)
        window.ifrAdaptive.start(icon.exercise);
        break;
      case 'generate': // gera e abre a tela só com os exercícios a resolver
        self.view = 'exercises';
        window.ifrAdaptive.generate();
        break;
      case 'backToGames':
        self.view = 'games';
        game.state.start('menu');
        break;
    }
  },

  /**
   * Display the name of the game on screen
   *
   * @param {object} icon icon for the game
   */
  showTitle: function (icon) {
    if (icon.iconType === 'game') {
      if (gameList[icon.gameId].gameTitle) {
        // jogos novos (squareThree, squareFour, planeOne, mixedOne): nome definido na própria entrada
        self.lbl_game.name = gameList[icon.gameId].gameTitle();
      } else {
        const number =
          gameList[icon.gameId].gameName.slice(-3) == 'One' ? 'I' : 'II';
        const shape = gameList[icon.gameId].gameName.slice(0, -3);
        self.lbl_game.name = game.lang[shape] + ' ' + number;
      }
    } else if (icon.iconType === 'infoIcon')
      self.lbl_game.name = game.lang.info_description;
    else if (icon.iconType === 'exercise') {
      const ex = icon.exercise;
      self.lbl_game.name =
        ex.jogo + ' · ' + ex.operacao + ' · nível ' + ex.difficulty +
        (ex.conceito ? ' — ' + ex.conceito : '');
    } else if (icon.iconType === 'generate')
      self.lbl_game.name = 'Gerar novos exercícios pela sua Trilha das Conquistas';
    else if (icon.iconType === 'backToGames')
      self.lbl_game.name = '';
  },

  /**
   * Remove the name of the game from screen
   */
  clearTitle: function () {
    self.lbl_game.name = '';
  },

  /**
   * Called by mouse click event
   *
   * @param {object} mouseEvent contains the mouse click coordinates
   */
  onInputDown: function (mouseEvent) {
    const x = game.math.getMouse(mouseEvent).x;
    const y = game.math.getMouse(mouseEvent).y;

    // Check menu icons
    for (let i in self.menuIcons) {
      // If mouse is within the bounds of an icon
      if (game.math.isOverIcon(x, y, self.menuIcons[i])) {
        // Click first valid icon
        self.load(self.menuIcons[i]);
        break;
      }
    }

    // Check navigation icons
    navigation.onInputDown(x, y);

    game.render.all();
  },

  /**
   * Called by mouse move event
   *
   * @param {object} mouseEvent contains the mouse move coordinates
   */
  onInputOver: function (mouseEvent) {
    const x = game.math.getMouse(mouseEvent).x;
    const y = game.math.getMouse(mouseEvent).y;
    let overIcon;

    // Check menu icons
    for (let i in self.menuIcons) {
      if (game.math.isOverIcon(x, y, self.menuIcons[i])) {
        overIcon = i;
        break;
      }
    }

    // Update gui
    if (overIcon) {
      // If pointer is over icon
      document.body.style.cursor = 'pointer';
      self.showTitle(self.menuIcons[overIcon]);
      self.menuIcons.forEach((cur) => {
        if (cur.iconType == self.menuIcons[overIcon].iconType) {
          // If its in the same icon category
          if (cur == self.menuIcons[overIcon]) {
            // If its the icon the pointer is over
            cur.scale = cur.initialScale * 1.1;
          } else {
            cur.scale = cur.initialScale;
          }
        }
      });
    } else {
      // If pointer is not over icon
      self.clearTitle();
      self.menuIcons.forEach((cur) => {
        cur.scale = cur.initialScale;
      });
      document.body.style.cursor = 'auto';
    }

    // Check navigation icons
    navigation.onInputOver(x, y);

    game.render.all();
  },
};
