/**
 * Exercícios adaptativos no jogo (index.html)
 * LInE - Free Education, Private Data
 *
 * Guarda os exercícios que a Trilha adaptativa (BKT + Graph KT) recomendou ao
 * estudante — jogo + operação + nível — para o menu do jogo (menu_main.js)
 * desenhá-los na tela "Seus exercícios", e abre cada um DIRETO no jogo, já
 * configurado. Quando o estudante acerta uma jogada com essa configuração, o
 * servidor marca o exercício como concluído (Save.php → GraphKt_service).
 * Não há mais painel HTML: tudo aparece dentro do menu do jogo.
 *
 * API: app/index.php/api/graph_kt/game_exercises (GET lista, POST gera).
 */
(function () {
    'use strict';

    const API = 'app/index.php/api/graph_kt/';
    let autoStart = false;
    let pendingList = [];   // exercícios pendentes, desenhados no menu do jogo
    let pendingSig = null;  // muda quando a lista muda → redesenha o menu do jogo
    let generating = false;
    let enabled = false;    // estudante ou professor logado
    let message = '';       // último aviso (ex.: "Nenhum exercício novo para agora")
    // Regras do botão "Gerar novos exercícios": o servidor decide pelo estado real do aluno
    // (sem jogadas → oculto; ≥ 4 erros → aparece; tudo concluído → oculto até pedido do aluno
    // ou exercícios do professor). Até a primeira resposta do servidor o botão fica oculto.
    let buttonState = { mostrar: false, motivo: 'carregando' };

    function user() {
        try { return JSON.parse(localStorage.getItem('user_data') || '{}'); } catch (e) { return {}; }
    }
    function api(action, body) {
        const opt = { credentials: 'include' };
        if (body) { opt.method = 'POST'; opt.headers = { 'Content-Type': 'application/json' }; opt.body = JSON.stringify(body); }
        return fetch(API + action, opt).then(r => r.json().catch(() => ({ success: false, message: 'Resposta inválida do servidor' })));
    }
    function gameReady() {
        return typeof game !== 'undefined' && game.lang && game.lang.welcome && typeof gameList !== 'undefined';
    }
    function redrawMenu() {
        if (gameReady() && game.state.name === 'menu') game.state.start('menu');
    }

    /** Atualiza a lista e redesenha o menu do jogo quando ela muda. */
    function update(list, msg, botao) {
        const pend = (list || []).filter(e => e.status === 'pendente');
        pendingList = pend;
        if (botao) buttonState = botao;
        const sig = pend.map(e => e.id + ':' + e.tentativas).join(',') + '|' + (msg || '') + '|' + (buttonState.mostrar ? 1 : 0) + (buttonState.motivo || '');
        if (sig === pendingSig) return;
        pendingSig = sig;
        message = msg || '';
        redrawMenu();
    }

    // Seção #exercicios aberta, nada a resolver e sem erros em nenhum conceito/pré-requisito:
    // gera exercícios de complexidade maior (degrau seguinte dos jogos), uma vez por abertura.
    let advanceTried = false;
    function maybeAdvance() {
        if (advanceTried || generating || pendingList.length || !buttonState.sem_erros) return;
        const inExercises = typeof menuState !== 'undefined' && menuState.view === 'exercises';
        if (!inExercises) return;
        advanceTried = true;
        generate();
    }

    function load() {
        return api('game_exercises').then(r => {
            if (r.success) { update(r.data.exercicios, '', r.data.botao); maybeAdvance(); }
            else update(pendingList, r.message || 'Não foi possível carregar os exercícios.');
        }).catch(e => console.error('Exercícios adaptativos:', e));
    }

    function generate() {
        if (generating) return;
        // Já há exercícios a resolver (ex.: atribuídos pelo professor): só abre a lista, sem gerar mais
        if (pendingList.length) { pendingSig = null; redrawMenu(); return; }
        generating = true;
        message = '';
        redrawMenu(); // mostra "Gerando…"
        api('game_exercises', { max: 3 }).then(r => {
            generating = false;
            pendingSig = null; // força redesenhar com o resultado
            if (r.success) { update(r.data.exercicios, r.data.criados ? '' : r.message); load(); } // load() atualiza as regras do botão
            else update(pendingList, r.message || 'Não foi possível gerar exercícios.', r.data && r.data.botao);
        }).catch(() => { generating = false; pendingSig = null; update(pendingList, 'Não foi possível gerar exercícios. Tente de novo.'); });
    }

    // ─── Abrir o exercício direto no jogo ───────────────────────────────────

    function start(ex) {
        if (!ex || !gameReady()) return;
        const id = gameList.findIndex(g => g.gameName === ex.game_name);
        if (id < 0) { update(pendingList, 'Jogo não encontrado: ' + ex.game_name); return; }

        // Mesmas variáveis que o menu do jogo preenche (menu_main.js / menu_custom.js)
        gameId = id;
        gameName = gameList[id].gameName;
        gameShape = gameList[id].gameShape;
        gameMode = gameList[id].gameMode.includes(ex.game_mode) ? ex.game_mode : gameList[id].gameMode[0];
        gameOperation = gameList[id].gameOperation.includes(ex.game_operation) ? ex.game_operation : gameList[id].gameOperation[0];
        gameDifficulty = Math.min(ex.difficulty, gameList[id].gameDifficulty);
        showFractions = true;
        menuState.menuIcons = gameList[id].gameTitle
            ? gameList[id].gameTitle()
            : (game.lang[gameShape] || '') + ' ' + (gameName.slice(-3) === 'One' ? 'I' : 'II');

        autoStart = true; // customMenuState.create() vê isto e vai direto para o mapa do jogo
        game.state.start('customMenu');
    }

    window.ifrAdaptive = {
        /** Chamado por customMenuState.create(): true uma única vez após escolher um exercício. */
        takeAutoStart: function () { const v = autoStart; autoStart = false; return v; },
        reload: load,
        // Usados pelo menu do jogo (menu_main.js)
        enabled: function () { return enabled; },
        /** O botão "Gerar novos exercícios" só aparece conforme as regras acima. */
        canGenerate: function () { return enabled && !!buttonState.mostrar; },
        buttonReason: function () { return buttonState.motivo; },
        pending: function () { return pendingList.slice(); },
        isGenerating: function () { return generating; },
        message: function () { return message; },
        start: start,
        generate: generate,
    };

    // ─── Inicialização ──────────────────────────────────────────────────────

    /** Vindo do menu "Gerar Exercício": gera uma vez e abre a tela de exercícios
     *  (o endereço perde o #gerar para um recarregar não gerar de novo). */
    function handleGenerateHash() {
        if (location.hash !== '#gerar') return false;
        // professor: #gerar/#exercicios abrem a gestão (js/professor-exercises.js), sem gerar para si
        if (user().role === 'professor') return true;
        history.replaceState(null, '', location.pathname + location.search + '#exercicios');
        if (typeof menuState !== 'undefined') menuState.view = 'exercises';
        generate();
        return true;
    }

    /** "Iniciar atividade" da Trilha: index.html#jogar=squareOne:plus:2 abre essa partida direto
     *  (espera o jogo terminar de carregar até o menu). */
    function handlePlayHash() {
        const m = /^#jogar=(\w+):(\w+):(\d)$/.exec(location.hash);
        if (!m) return false;
        history.replaceState(null, '', location.pathname + location.search);
        const ex = { game_name: m[1], game_mode: 'a', game_operation: m[2], difficulty: +m[3] };
        let tries = 0;
        const wait = setInterval(() => {
            if (gameReady() && game.state.name === 'menu') { clearInterval(wait); start(ex); }
            else if (++tries > 120) clearInterval(wait); // ~60 s
        }, 500);
        return true;
    }

    document.addEventListener('DOMContentLoaded', function () {
        handlePlayHash(); // vale para qualquer usuário logado
        window.addEventListener('hashchange', handlePlayHash);
        // Estudante e professor (o professor recebe exercícios das próprias jogadas)
        if (!['student', 'professor'].includes(user().role)) return;
        enabled = true;
        window.addEventListener('hashchange', handleGenerateHash); // já estava no index.html
        if (handleGenerateHash()) {
            // gerado
        } else {
            if (location.hash === '#exercicios' && user().role !== 'professor' && typeof menuState !== 'undefined') menuState.view = 'exercises';
            load();
        }
        // Atualiza a lista enquanto o estudante joga (conclusão é registrada no servidor)
        setInterval(() => { if (!document.hidden && !generating) load(); }, 15000);
    });
})();
