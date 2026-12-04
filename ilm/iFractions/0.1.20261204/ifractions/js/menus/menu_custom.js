/******************************
 * This file holds game states.
 ******************************/

/** [CUSTOM MENU STATE] Screen where the user can customise the selected game - game mode, math operation, level of difficulty.
 *
 * @namespace
 */
const customMenuState = {
  /**
   * Preloads media for current state
   */
  preload: function () {
    // LOADING MEDIA
    game.load.sprite(url[gameName].sprite);
    game.load.image(url[gameName].image);
  },

  /**
   * Main code
   */
  create: function () {
    // FOR MOODLE
    if (moodle && iLMparameters.iLM_PARAM_SendAnswer == 'false') {
      // Student role
      game.state.start('map');
    } else {
      if (window.ngInstallLang) window.ngInstallLang(); // textos dos jogos novos no idioma atual
      renderBackground();

      // Overtitle : Selected game
      game.add.text(
        context.canvas.width / 2,
        60,
        game.lang.game.toUpperCase() + ': ' + menuState.menuIcons,
        { ...textStyles.h3_, fill: colors.maroon }
      );
      // Title : Customize the selected game
      game.add.text(context.canvas.width / 2, 120, game.lang.custom_game, {
        ...textStyles.h1_,
        fill: colors.green,
      });
      // Subtitle : <game mode>
      this.lbl_description = game.add.text(
        context.canvas.width / 2,
        170,
        '',
        textStyles.h2_
      );

      // Loads navigation icons
      navigation.add.left(['back'], 'menu');
      navigation.add.right(['audio', 'lang']);

      const curGame = gameList[gameId];

      this.menuIcons = [];

      let offsetW = game.math.getOffset(getFrameInfo().width, 5);
      let offsetH = game.math.getOffset(
        getFrameInfo().height,
        curGame.gameMode.length
      );

      let x = getFrameInfo().x;
      let y = getFrameInfo().y;

      this.renderSectionTitles(x, y, offsetW, offsetH);
      this.renderCheckBox(x, y, offsetW, offsetH, curGame);
      this.renderModeSection(x, y, offsetW, offsetH, curGame);
      this.renderOperationSection(x, y, offsetW, offsetH, curGame);
      this.renderDifficultySection(x, y, offsetW, offsetH, curGame);
      this.renderEnterSection(x, y);

      this.setInfoBoxes();

      // ------------- EVENTS

      game.event.add('click', this.onInputDown);
      game.event.add('mousemove', this.onInputOver);

      // Exercício adaptativo ("Resolver agora" em js/adaptive-exercises.js): jogo,
      // operação e nível já foram definidos pela Trilha das Conquistas — vai direto ao jogo.
      if (window.ifrAdaptive && window.ifrAdaptive.takeAutoStart()) {
        curMapPosition = 0;
        canGoToNextMapPosition = true;
        completedLevels = 0;
        game.state.start('map');
        return;
      }

      // BKT + grafo: busca travas de operação/dificuldade pro aluno logado.
      // Ícones nascem destravados (ver renderOperationSection/
      // renderDifficultySection) — se o fetch falhar ou demorar, o menu
      // continua 100% utilizável, só não aplica as travas.
      try {
        const userData = JSON.parse(localStorage.getItem('user_data') || '{}');
        if (userData.role === 'student') {
          // Sessão do navegador (cookie). A rota api/v1 exige JWT e respondia sempre 401.
          fetch('app/index.php/api/graph_kt/game_locks', { credentials: 'include' })
            .then((r) => r.json())
            .then((resp) => {
              if (resp && resp.success && resp.data) self.applyGameLocks(resp.data);
            })
            .catch(() => {
              /* travas são complementares — silencioso se falhar */
            });
        }
      } catch (e) {
        /* localStorage indisponível ou user_data inválido — ignora */
      }

      if (isDebugMode && debugState.customMenu.skip) {
        // programmatically customize a game
        const { mode, operation, difficulty, label } =
          debugState.customMenu.getData();

        gameMode = mode;
        gameOperation = operation;
        gameDifficulty = difficulty || 1;
        showFractions = label || true;

        curMapPosition = 0; // Map position
        canGoToNextMapPosition = true; // Move no next point
        completedLevels = 0; // Reset the game progress when entering a new level
        game.state.start('map');
      }
    }
  },

  /**
   * Trava (esmaece + bloqueia clique) ícones de operação/dificuldade a
   * partir das travas calculadas no backend (Bkt_service::get_game_locks(),
   * api/v1/bkt/game-locks) — operação com pré-requisito não dominado no
   * grafo, e dificuldade acima do teto liberado pelo domínio atual.
   *
   * @param {{operations: Object.<string, {p_know: number|null, locked: boolean}>, games?: Object.<string, Object.<string, {p_know: number|null, locked: boolean}>>}} data
   */
  applyGameLocks: function (data) {
    const game = gameList[gameId];
    const gameOperations = data && data.games && game && data.games[game.gameName];
    const operations = gameOperations || (data && data.operations) || {};

    // Trava ícones de operação com pré-requisito não dominado; se a operação
    // selecionada por padrão for uma delas, troca pra primeira destravada.
    let selectedOperationLocked = false;
    self.menuIcons.forEach((icon) => {
      if (icon.iconType !== 'gameOperation') return;
      const info = operations[icon.gameOperation];
      icon.locked = !!(info && info.locked);
      if (icon.locked) {
        icon.alpha = 0.35;
        game.add.text(icon.x + 18, icon.y - 18, '🔒', { ...textStyles.h4_, fill: colors.maroon });
        if (icon.gameOperation === gameOperation) selectedOperationLocked = true;
      }
    });

    if (selectedOperationLocked) {
      const unlockedIcon = self.menuIcons.find(
        (icon) => icon.iconType === 'gameOperation' && !icon.locked
      );
      if (unlockedIcon) {
        gameOperation = unlockedIcon.gameOperation;
        self.menuIcons.forEach((icon) => {
          if (icon.iconType === 'gameOperation') {
            icon.curFrame = icon === unlockedIcon ? 1 : 0;
          }
        });
      }
    }

    // Teto de dificuldade a partir do domínio (P(L)) da operação atual —
    // regra simples, ajustável: pouco domínio trava dificuldades mais altas.
    const current = operations[gameOperation];
    const pKnow = current && current.p_know !== null && current.p_know !== undefined
      ? current.p_know
      : null;
    let difficultyCap = Infinity;
    if (pKnow !== null) {
      if (pKnow < 0.4) difficultyCap = 1;
      else if (pKnow < 0.7) difficultyCap = 2;
    }
    // Etapas da Trilha: com erros (ou sem concluir a etapa anterior) não dá para escolher direto a etapa seguinte
    if (current && current.stage_cap) difficultyCap = Math.min(difficultyCap, current.stage_cap);

    let selectedDifficultyLocked = false;
    self.menuIcons.forEach((icon) => {
      if (icon.iconType !== 'difficulty') return;
      icon.locked = icon.difficulty > difficultyCap;
      if (icon.locked) {
        icon.alpha = 0.35;
        game.add.text(icon.x + 18, icon.y - 18, '🔒', { ...textStyles.h4_, fill: colors.maroon });
        if (icon.difficulty === gameDifficulty) selectedDifficultyLocked = true;
      }
    });

    if (selectedDifficultyLocked) {
      const unlockedDifficulty = self.menuIcons.find(
        (icon) => icon.iconType === 'difficulty' && !icon.locked
      );
      if (unlockedDifficulty) {
        gameDifficulty = unlockedDifficulty.difficulty;
        self.menuIcons.forEach((icon) => {
          if (icon.iconType === 'difficulty') {
            icon.curFrame = icon === unlockedDifficulty ? 0 : 1;
          }
        });
      }
    }

    game.render.all();
  },

  /**
   * Saves information selected by the player
   *
   * @param {object} icon selected icon
   */
  load: function (icon) {
    const type = icon.iconType;

    if (audioStatus) game.audio.popSound.play();

    switch (type) {
      case 'gameMode':
        gameMode = icon.gameMode;
        break;
      case 'gameOperation':
        if (icon.locked) return;
        gameOperation = icon.gameOperation;
        break;
      case 'difficulty':
        if (icon.locked) return;
        gameDifficulty = icon.difficulty;
        break;
      case 'infoIcon':
        self.showInfoBox(icon);
        break;
      case 'selectionBox':
        if (icon.curFrame == 0) {
          icon.curFrame = 1;
          showFractions = true;
        } else {
          icon.curFrame = 0;
          showFractions = false;
        }
        game.render.all();
        break;
      case 'enter':
        if (isDebugMode) {
          console.log(
            '------------------------------' +
              '\nGame Mode: ' +
              gameMode +
              '\nGame Operation: ' +
              gameOperation +
              '\nGame Difficulty: ' +
              gameDifficulty +
              '\nDisplay Fraction Labels: ' +
              showFractions +
              '\n------------------------------'
          );
        }
        curMapPosition = 0; // Map position
        canGoToNextMapPosition = true; // Move no next point
        completedLevels = 0; // Reset the game progress when entering a new level
        game.state.start('map');
        break;
    }
  },

  /**
   * Called by mouse click event
   *
   * @param {object} mouseEvent contains the mouse click coordinates
   */
  onInputDown: function (mouseEvent) {
    const x = game.math.getMouse(mouseEvent).x;
    const y = game.math.getMouse(mouseEvent).y;
    let overIcon;

    // Check if clicked on an icon
    for (let i in self.menuIcons) {
      if (game.math.isOverIcon(x, y, self.menuIcons[i]) && !self.menuIcons[i].locked) {
        overIcon = i;
        break;
      }
    }

    // Update gui
    if (overIcon) {
      // If has clicked on an icon
      document.body.style.cursor = 'pointer';
      self.menuIcons.forEach((cur) => {
        if (cur.iconType == self.menuIcons[overIcon].iconType) {
          // If its in the same icon category
          if (cur == self.menuIcons[overIcon]) {
            // If its the clicked icon
            if (cur.iconType == 'gameMode' || cur.iconType == 'gameOperation')
              cur.curFrame = 1;
            else if (cur.iconType == 'difficulty') cur.curFrame = 0;
          } else {
            if (cur.iconType == 'gameMode' || cur.iconType == 'gameOperation')
              cur.curFrame = 0;
            else if (cur.iconType == 'difficulty') cur.curFrame = 1;
          }
        }
      });

      self.load(self.menuIcons[overIcon]);
    } else document.body.style.cursor = 'auto';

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

    // Check if pointer is over an icon
    for (let i in self.menuIcons) {
      if (game.math.isOverIcon(x, y, self.menuIcons[i]) && !self.menuIcons[i].locked) {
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
            if (cur.iconType == 'enter')
              self.enterText.style = textStyles.btnLg;
            cur.scale = cur.initialScale * 1.1;
          } else {
            cur.scale = cur.initialScale;
          }
        }
      });
    } else {
      // If pointer is not over icon
      self.clearTitle();
      if (self.enterText) self.enterText.style = textStyles.btn;
      self.menuIcons.forEach((cur) => {
        cur.scale = cur.initialScale;
      });
      document.body.style.cursor = 'auto';
    }

    // Check navigation icons
    navigation.onInputOver(x, y);

    game.render.all();
  },

  renderSectionTitles: function (x, y, offsetW, offsetH) {
    let infoIcon;

    // Label 'Game Modes'
    game.add.text(x + offsetW, y, game.lang.game_modes, textStyles.h2_);

    infoIcon = game.add.image(x + 2 * offsetW - 30, y - 20, 'info', 0.7, 0.8);
    infoIcon.anchor(0.5, 0.5);
    infoIcon.iconType = 'infoIcon';
    infoIcon.id = 'gameMode';
    infoIcon.description = 'info_description';
    self.menuIcons.push(infoIcon);

    // Label 'Operations'
    game.add.text(x + 3 * offsetW, y, game.lang.operations, textStyles.h2_);

    infoIcon = game.add.image(x + 4 * offsetW - 30, y - 20, 'info', 0.7, 0.8);
    infoIcon.anchor(0.5, 0.5);
    infoIcon.iconType = 'infoIcon';
    infoIcon.id = 'gameOperation';
    infoIcon.description = 'info_description';
    self.menuIcons.push(infoIcon);

    // Label 'Difficulties'
    game.add.text(x + 5 * offsetW, y, game.lang.difficulties, textStyles.h2_);

    infoIcon = game.add.image(x + 6 * offsetW - 30, y - 20, 'info', 0.7, 0.8);
    infoIcon.anchor(0.5, 0.5);
    infoIcon.iconType = 'infoIcon';
    infoIcon.id = 'gameDifficulty';
    infoIcon.description = 'info_description';
    self.menuIcons.push(infoIcon);

    // Label 'Show Fractions'
    gameList[gameId].assets.customMenu.auxiliarTitle(x, y, offsetW, offsetH);
  },

  renderCheckBox: function (x, y, offsetW, offsetH, curGame) {
    y += 60;
    const frame = showFractions ? 1 : 0;

    const selectionBox = game.add.sprite(
      x + 5 * offsetW,
      y + offsetH + 90,
      'select_input',
      frame,
      1.4
    );
    selectionBox.anchor(0.5, 0.5);
    selectionBox.iconType = 'selectionBox';
    selectionBox.description = curGame.assets.customMenu.gameLabelDescription;

    self.menuIcons.push(selectionBox);
  },

  renderModeSection: function (x, y, offsetW, offsetH, curGame) {
    x = getFrameInfo().x + offsetW;
    y = getFrameInfo().y + offsetH / 2;

    if (!gameMode) gameMode = gameList[gameId].gameMode[0];

    for (
      let i = 0;
      i < curGame.assets.customMenu.gameModeBtn.length;
      i++, y += offsetH
    ) {
      const icon = game.add.sprite(
        x,
        y,
        curGame.assets.customMenu.gameModeBtn[i],
        0,
        1,
        1
      );
      icon.anchor(0.5, 0.5);

      icon.description = curGame.assets.customMenu.gameModeDescription[i];
      icon.gameMode = curGame.gameMode[i];
      icon.iconType = 'gameMode';

      if (gameList[gameId].gameMode[i] == gameMode) {
        icon.curFrame = 1;
      }

      self.menuIcons.push(icon);
    }
  },

  renderOperationSection: function (x, y, offsetW, offsetH, curGame) {
    x += 3 * offsetW;
    y = getFrameInfo().y + offsetH / 2;

    offsetH = game.math.getOffset(
      getFrameInfo().height,
      curGame.gameOperation.length - 1
    );

    if (!gameOperation) gameOperation = gameList[gameId].gameOperation[0];

    let icon;

    // Placing math operation icons
    for (let i = 0; i < curGame.gameOperation.length; i++, y += offsetH) {
      icon = game.add.sprite(
        x,
        y,
        curGame.assets.customMenu.gameOperationBtn[i],
        0,
        1,
        1
      );
      icon.anchor(0.5, 0.5);
      icon.description = curGame.assets.customMenu.gameOperationDescription[i];

      icon.gameOperation = curGame.gameOperation[i];
      icon.iconType = 'gameOperation';

      if (gameList[gameId].gameOperation[i] == gameOperation) {
        icon.curFrame = 1;
      }

      self.menuIcons.push(icon);
    }
  },

  renderDifficultySection: function (x, y, offsetW, offsetH, curGame) {
    x = getFrameInfo().x - 50 + 5 * offsetW;

    offsetH = game.math.getOffset(
      getFrameInfo().height,
      curGame.gameMode.length
    );

    y = getFrameInfo().y + offsetH / 3;

    if (!gameDifficulty) gameDifficulty = 1;

    if (gameName === 'squareTwo') x -= 70;

    for (let i = 0; i < curGame.gameDifficulty; i++) {
      // Parameters
      const curX = x + (50 + 10) * i;

      const icon = game.add.sprite(curX, y - 5, 'btn_square', 1, 0.8);
      icon.anchor(0.5, 0.5);
      icon.description = curGame.assets.customMenu.gameDifficultyDescription[i];
      icon.difficulty = i + 1;
      icon.iconType = 'difficulty';

      if (i == gameDifficulty - 1) {
        icon.curFrame = 0;
      }
      self.menuIcons.push(icon);

      // Difficulty numbers
      game.add.text(curX, y + 7, i + 1, textStyles.h4_);
    }
  },

  renderEnterSection: function (x, y) {
    // FOR MOODLE
    if (!moodle) {
      x = context.canvas.width - 150;
      y = context.canvas.height - 180;

      const enterIcon = game.add.image(x, y, 'bush', 2);
      enterIcon.anchor(0.5, 0.5);
      enterIcon.iconType = 'enter';

      self.menuIcons.push(enterIcon);

      self.enterText = game.add.text(x, y, game.lang.continue, textStyles.btn);
    }
  },

  setInfoBoxes: function () {
    // --------------------------- INFO BOX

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

    self.gameOperationContent = {
      title: game.lang.operation_math,
      body: game.lang.infoBox_oper,
      img: `<table class="table">
        <tr>
          <td><img width=50 src="${game.image['op_plus'].src}"></td>
          <td><img width=50 src="${game.image['op_mix'].src}"></td>
          <td><img width=50 src="${game.image['op_min'].src}"></td>
          <td><img width=50 src="${game.image['op_eq'].src}"></td>
        </tr>
        <tr>
          <td class="text-center">${game.lang.plus}</td>
          <td class="text-center">${game.lang.mixed}</td>
          <td class="text-center">${game.lang.minus}</td>
          <td class="text-center">${game.lang.equals}</td>
        </tr>
      </table>`,
    };
  },

  /**
   * Displays game menu information boxes.
   */
  showInfoBox: function (icon) {
    self.infoBox.style.display = 'block';

    const data =
      icon.id == 'gameOperation'
        ? self.gameOperationContent
        : gameList[gameId].assets.customMenu.infoBox()[icon.id];

    const content = `<h2>${data.title}</h2>
    <div>${data.body}</div>
    ${data.img}`;

    document.querySelector('.ifr-modal__infobox').innerHTML = content;
  },

  /**
   * Display the description the game mode on screen
   *
   * @param {object} icon icon for the game mode
   */
  showTitle: function (icon) {
    if (icon.iconType !== 'enter')
      self.lbl_description.name = game.lang[icon.description];
  },

  /**
   * Remove the description the game mode from screen
   */
  clearTitle: function () {
    self.lbl_description.name = '';
  },
};
