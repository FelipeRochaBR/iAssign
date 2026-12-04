/******************************
 * Jogos novos no menu (gameList):
 *   squareThree : multiplicação de frações (modelo de área)         — js/games/squareThree.js
 *   squareFour  : divisão de frações (quantas fatias cabem / repartir) — js/games/squareFour.js
 *   planeOne    : frações no plano cartesiano (mapa do tesouro)      — js/games/planeOne.js
 *   mixedOne    : números mistos ⇄ frações impróprias (chocolates)   — js/games/mixedOne.js
 *
 * Cada entrada segue o formato das existentes (globals_control.js): botão do jogo, botões de
 * modo e de operação, descrições, caixas de informação e personagens do mapa/fim de fase.
 * Os botões são desenhados por js/menus/menu_newgames.js e os textos vêm de game.lang
 * (ngInstallLang). Carregar DEPOIS de globals_control.js e globals_tokens.js.
 ******************************/
(function () {
  'use strict';

  const L = (key) => game.lang[key] || '';
  const showTitle = (x, y, offsetW, offsetH) => {
    game.add.text(x + 5 * offsetW, y + offsetH + 50, game.lang.show + '\n' + game.lang.title, textStyles.h4_);
  };
  const imgOf = (key) => `<img class="ifr-infoBox__menu__img" src="${game.image[key].toDataURL()}">`;

  /** Mapa e fim de fase de um jogo já existente (menina a correr para a escola, ou trator na quinta). */
  const assetsOf = (name) => gameList.find((g) => g.gameName === name).assets;

  /** Trator sempre "para a frente" (as operações novas não são plus/minus como no squareOne). */
  const tractor = {
    map: {
      characterAnimation: () => ['move', [0, 1, 2, 3, 4], 3],
      character: () => {
        const char = game.add.sprite(self.scene.roadPoints.x[curMapPosition], self.scene.roadPoints.y[curMapPosition], 'tractor', 0, 0.75);
        char.rotate = -30;
        char.anchor(0.25, 0.5);
        return char;
      },
      startBuilding: () => game.add.image(self.scene.roadPoints.x[0] - 60, self.scene.roadPoints.y[0] - 155, 'garage', 0.6),
      endBuilding: () => game.add.image(self.scene.roadPoints.x[5] - 10, self.scene.roadPoints.y[5] - 215, 'farm', 0.9),
    },
    end: {
      characterAnimation: () => ['move', [0, 1, 2, 3, 4], 3],
      character: () => {
        const char = game.add.sprite(0, context.canvas.height - 170 - 80, 'tractor', 0, 1.05);
        char.anchor(0.5, 0.5);
        return char;
      },
      building: () => game.add.image(context.canvas.width - 420, context.canvas.height - 100, 'farm', 1.7).anchor(0, 1),
    },
  };

  /** Parte comum das entradas. */
  const entry = (cfg) => ({
    gameName: cfg.name,
    gameMode: ['a', 'b'],
    gameOperation: cfg.operations,
    gameDifficulty: 3,
    gameShape: cfg.shape,
    gameTitle: cfg.title, // nome mostrado no menu (os antigos usam forma + I/II)
    assets: {
      menu: {
        gameNameBtn: cfg.button,
        infoBox: () => ({
          title: `<strong>${L('game')}:</strong> ${cfg.title()}`,
          body: `<ul>${L(cfg.info)}</ul>`,
          img: imgOf(cfg.button),
        }),
      },
      customMenu: {
        gameModeBtn: cfg.modeBtns,
        gameOperationBtn: cfg.opBtns,
        gameModeDescription: cfg.modeDesc,
        gameOperationDescription: cfg.opDesc,
        gameDifficultyDescription: ['ng_diff_1', 'ng_diff_2', 'ng_diff_3'],
        gameLabelDescription: 'label_description',
        auxiliarTitle: showTitle,
        infoBox: () => ({
          gameMode: {
            title: L('game_modes'),
            body: `<p><b>${L('mode')}: A</b> - ${L(cfg.modeDesc[0])}</p><p><b>${L('mode')}: B</b> - ${L(cfg.modeDesc[1])}</p>`,
            img: '',
          },
          gameDifficulty: {
            title: L('difficulties'),
            body: `<p><b>1</b> - ${L('ng_diff_1')}</p><p><b>2</b> - ${L('ng_diff_2')}</p><p><b>3</b> - ${L('ng_diff_3')}</p>`,
            img: '',
          },
          gameMisc: {
            title: `${L('show')} ${self.auxText}`,
            body: L('infoBox_misc_label'),
            img: '',
          },
        }),
      },
      map: cfg.scenery.map,
      end: cfg.scenery.end,
    },
  });

  const kid = () => assetsOf('squareTwo');

  const games = [
    entry({
      name: 'squareThree', shape: 'square', button: 'game_4', info: 'ng_info_squareThree',
      title: () => `${game.lang.square} III`,
      operations: ['times'], opBtns: ['operation_times'], opDesc: ['ng_op_times'],
      modeBtns: ['mode_7', 'mode_8'], modeDesc: ['ng_s3_a', 'ng_s3_b'],
      scenery: tractor,
    }),
    entry({
      name: 'squareFour', shape: 'square', button: 'game_5', info: 'ng_info_squareFour',
      title: () => `${game.lang.square} IV`,
      operations: ['divide'], opBtns: ['operation_divide'], opDesc: ['ng_op_divide'],
      modeBtns: ['mode_9', 'mode_10'], modeDesc: ['ng_s4_a', 'ng_s4_b'],
      scenery: { get map() { return kid().map; }, get end() { return kid().end; } },
    }),
    entry({
      name: 'planeOne', shape: 'noShape', button: 'game_6', info: 'ng_info_planeOne',
      title: () => `${L('ng_plane')} I`,
      operations: ['first', 'full'], opBtns: ['operation_first', 'operation_full'], opDesc: ['ng_op_first', 'ng_op_full'],
      modeBtns: ['mode_11', 'mode_12'], modeDesc: ['ng_p1_a', 'ng_p1_b'],
      scenery: { get map() { return kid().map; }, get end() { return kid().end; } },
    }),
    entry({
      name: 'mixedOne', shape: 'noShape', button: 'game_7', info: 'ng_info_mixedOne',
      title: () => `${L('ng_mixedname')} I`,
      operations: ['mixed'], opBtns: ['operation_mixednum'], opDesc: ['ng_op_mixednum'],
      modeBtns: ['mode_13', 'mode_14'], modeDesc: ['ng_m1_a', 'ng_m1_b'],
      scenery: { get map() { return kid().map; }, get end() { return kid().end; } },
    }),
  ];
  games.forEach((g) => gameList.push(g));

  // Mídia que cada estado carrega ao ser escolhido (customMenuState.preload): a dos jogos cujos cenários reaproveitam
  url.squareThree = url.squareOne; // trator, quinta, garagem
  url.squareFour = url.squareTwo; // menina, casa, escola
  url.planeOne = url.squareTwo;
  url.mixedOne = url.squareTwo;
})();
