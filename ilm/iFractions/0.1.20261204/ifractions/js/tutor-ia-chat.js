/**
 * Tutor IA — tutor socrático por erros (widget de chat)
 * LInE - Free Education, Private Data
 *
 * O chat ensina o aluno a compreender e superar os ERROS que ele cometeu nos jogos:
 *   - ao abrir, lista os erros ainda não superados (error_patterns: pendente / em aprendizagem);
 *   - o aluno escolhe um e o tutor abre a conversa com perguntas orientadoras, pistas, exemplos
 *     e figuras (do próprio exercício errado, do jogo ou de fontes externas), sempre com legenda
 *     e pergunta orientadora; o backend só aceita conceitos que constam dos erros do aluno;
 *   - o tutor avalia cada resposta (compreensão total / parcial / insuficiente); ao dominar o
 *     conceito o erro passa a "superado" e a lista se atualiza;
 *   - os materiais didáticos só servem ao tutor como conhecimento interno: o chat NUNCA mostra
 *     documentos, páginas, links nem excertos.
 * Entrada: texto ou voz (botão de microfone, como o Modo Voz do ChatGPT; Web Speech API).
 *
 * Sessão no navegador: localStorage tutor_ia_session_{role}_{userId}.
 */
(function () {
    'use strict';

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    // ─── Textos (5 idiomas da interface; i18n global quando existir a chave) ────
    const TX = {
        errors_title:   { pt: 'Erros para superar', en: 'Mistakes to overcome', es: 'Errores por superar', fr: 'Erreurs à surmonter', it: 'Errori da superare' },
        pick:           { pt: 'Escolha um erro para começar a entendê-lo com o tutor.', en: 'Pick a mistake to start understanding it with the tutor.', es: 'Elige un error para empezar a entenderlo con el tutor.', fr: 'Choisis une erreur pour commencer à la comprendre avec le tuteur.', it: 'Scegli un errore per iniziare a capirlo con il tutor.' },
        none:           { pt: 'Você não tem erros pendentes. Você pode fazer qualquer pergunta sobre frações; se surgir uma dificuldade nos jogos, o tutor ajuda você a entendê-la.', en: 'You have no pending mistakes. You can ask any question about fractions; if a difficulty appears in the games, the tutor will help you understand it.', es: 'No tienes errores pendientes. Puedes hacer cualquier pregunta sobre fracciones; si surge una dificultad en los juegos, el tutor te ayudará a entenderla.', fr: 'Tu n\'as aucune erreur en attente. Tu peux poser n\'importe quelle question sur les fractions ; si une difficulté apparaît dans les jeux, le tuteur t\'aidera à la comprendre.', it: 'Non hai errori in sospeso. Puoi fare qualsiasi domanda sulle frazioni; se compare una difficoltà nei giochi il tutor ti aiuterà a capirla.' },
        pending:        { pt: 'Pendente', en: 'Pending', es: 'Pendiente', fr: 'En attente', it: 'In sospeso' },
        learning:       { pt: 'Em aprendizagem', en: 'Learning', es: 'Aprendiendo', fr: 'En apprentissage', it: 'In apprendimento' },
        overcome:       { pt: 'Superado', en: 'Overcome', es: 'Superado', fr: 'Surmonté', it: 'Superato' },
        errors_n:       { pt: 'erro(s)', en: 'mistake(s)', es: 'error(es)', fr: 'erreur(s)', it: 'errore/i' },
        attempts_n:     { pt: 'tentativa(s)', en: 'attempt(s)', es: 'intento(s)', fr: 'tentative(s)', it: 'tentativo/i' },
        review_due: { pt: 'Hora de revisar', en: 'Time to review', es: 'Hora de repasar', fr: 'Il est temps de réviser', it: 'È ora di ripassare' },
        overcome_total: { pt: 'erro(s) já superado(s)', en: 'mistake(s) already overcome', es: 'error(es) ya superado(s)', fr: 'erreur(s) déjà surmontée(s)', it: 'errore/i già superato/i' },
        placeholder:    { pt: 'Escreva a sua resposta ou dúvida sobre este erro…', en: 'Write your answer or question about this mistake…', es: 'Escribe tu respuesta o duda sobre este error…', fr: 'Écris ta réponse ou ta question sur cette erreur…', it: 'Scrivi la tua risposta o domanda su questo errore…' },
        placeholder0:   { pt: 'Escolha um erro ou faça uma pergunta sobre frações…', en: 'Pick a mistake or ask a question about fractions…', es: 'Elige un error o haz una pregunta sobre fracciones…', fr: 'Choisis une erreur ou pose une question sur les fractions…', it: 'Scegli un errore o fai una domanda sulle frazioni…' },
        mic:            { pt: 'Falar com o tutor', en: 'Talk to the tutor', es: 'Hablar con el tutor', fr: 'Parler au tuteur', it: 'Parla con il tutor' },
        mic_stop:       { pt: 'Parar e enviar', en: 'Stop and send', es: 'Parar y enviar', fr: 'Arrêter et envoyer', it: 'Ferma e invia' },
        mic_speaking:   { pt: 'Parar a voz do tutor', en: 'Stop the tutor\'s voice', es: 'Parar la voz del tutor', fr: 'Arrêter la voix du tuteur', it: 'Ferma la voce del tutor' },
        mic_no:         { pt: 'O seu navegador não permite gravar voz. Use o Chrome ou o Edge, ou escreva a mensagem.', en: 'Your browser cannot record voice. Use Chrome or Edge, or type your message.', es: 'Tu navegador no permite grabar voz. Usa Chrome o Edge, o escribe el mensaje.', fr: 'Ton navigateur ne peut pas enregistrer la voix. Utilise Chrome ou Edge, ou écris ton message.', it: 'Il tuo browser non può registrare la voce. Usa Chrome o Edge, oppure scrivi il messaggio.' },
        mic_denied:     { pt: 'Permita o uso do microfone no navegador para falar com o tutor.', en: 'Allow microphone access in the browser to talk to the tutor.', es: 'Permite el uso del micrófono en el navegador para hablar con el tutor.', fr: 'Autorise l\'accès au microphone dans le navigateur pour parler au tuteur.', it: 'Consenti l\'uso del microfono nel browser per parlare con il tutor.' },
        mic_empty:      { pt: 'Não ouvi nada. Toque no microfone e fale de novo.', en: 'I did not hear anything. Tap the microphone and speak again.', es: 'No escuché nada. Toca el micrófono y habla de nuevo.', fr: 'Je n\'ai rien entendu. Touche le microphone et parle de nouveau.', it: 'Non ho sentito nulla. Tocca il microfono e parla di nuovo.' },
        clear:          { pt: 'Limpar conversa', en: 'Clear chat', es: 'Borrar conversación', fr: 'Effacer la conversation', it: 'Cancella conversazione' },
        clear_blocked:  { pt: 'Só dá para limpar a conversa depois de superar este erro. O erro continua pendente até você resolver o exercício no chat.', en: 'You can only clear the chat after overcoming this mistake. It stays pending until you solve the exercise in the chat.', es: 'Solo puedes limpiar la conversación después de superar este error. Sigue pendiente hasta que resuelvas el ejercicio en el chat.', fr: 'Tu ne peux effacer la conversation qu\'après avoir surmonté cette erreur. Elle reste en attente tant que tu n\'as pas résolu l\'exercice dans le chat.', it: 'Puoi cancellare la conversazione solo dopo aver superato questo errore. Resta in sospeso finché non risolvi l\'esercizio nella chat.' },
        voice_on:       { pt: 'Modo voz ligado: o tutor lê as respostas em voz alta (toque para desligar)', en: 'Voice mode on: the tutor reads replies aloud (tap to turn off)', es: 'Modo voz activado: el tutor lee las respuestas en voz alta (toca para apagar)', fr: 'Mode voix activé : le tuteur lit les réponses à voix haute (touche pour désactiver)', it: 'Modalità voce attiva: il tutor legge le risposte ad alta voce (tocca per disattivare)' },
        voice_off:      { pt: 'Modo voz desligado: você lê as respostas (toque para ouvi-las em voz alta)', en: 'Voice mode off: you read the replies (tap to hear them aloud)', es: 'Modo voz apagado: tú lees las respuestas (toca para oírlas en voz alta)', fr: 'Mode voix désactivé : tu lis les réponses (touche pour les écouter)', it: 'Modalità voce disattivata: leggi le risposte (tocca per ascoltarle)' },
        listen:         { pt: 'Ouvir esta resposta', en: 'Listen to this reply', es: 'Escuchar esta respuesta', fr: 'Écouter cette réponse', it: 'Ascolta questa risposta' },
        listen_stop:    { pt: 'Parar de ouvir', en: 'Stop listening', es: 'Dejar de escuchar', fr: 'Arrêter d\'écouter', it: 'Smetti di ascoltare' },
        figure_title:   { pt: 'Figura de apoio — observe para entender e responder', en: 'Support figure — look at it to understand and answer', es: 'Figura de apoyo — obsérvala para entender y responder', fr: 'Figure d\'appui — observe-la pour comprendre et répondre', it: 'Figura di supporto — osservala per capire e rispondere' },
        fig_hide:       { pt: 'Recolher figura', en: 'Collapse figure', es: 'Ocultar figura', fr: 'Réduire la figure', it: 'Comprimi figura' },
        fig_show:       { pt: 'Mostrar figura', en: 'Show figure', es: 'Mostrar figura', fr: 'Afficher la figure', it: 'Mostra figura' },
        materials_title:{ pt: 'Materiais da disciplina', en: 'Course materials', es: 'Materiales de la asignatura', fr: 'Supports du cours', it: 'Materiali del corso' },
        materials_hint: { pt: 'Páginas dos materiais sobre sua pergunta. Clique numa página para o tutor explicar o conteúdo dela.', en: 'Material pages about your question. Click a page and the tutor explains its content.', es: 'Páginas de los materiales sobre tu pregunta. Haz clic en una página y el tutor explica su contenido.', fr: 'Pages des supports sur ta question. Clique sur une page et le tuteur explique son contenu.', it: 'Pagine dei materiali sulla tua domanda. Clicca su una pagina e il tutor ne spiega il contenuto.' },
        note_hide:      { pt: 'Esconder explicação', en: 'Hide explanation', es: 'Ocultar explicación', fr: 'Masquer l\'explication', it: 'Nascondi la spiegazione' },
        note_show:      { pt: 'Mostrar explicação', en: 'Show explanation', es: 'Mostrar explicación', fr: 'Afficher l\'explication', it: 'Mostra la spiegazione' },
        page_head:      { pt: 'Página do material', en: 'Material page', es: 'Página del material', fr: 'Page du support', it: 'Pagina del materiale' },
        page_loading:   { pt: 'Lendo a página e preparando a explicação…', en: 'Fetching the page…', es: 'Buscando la página…', fr: 'Recherche de la page…', it: 'Recupero la pagina…' },
        page_error:     { pt: 'Não consegui abrir essa página agora. Tente de novo.', en: 'I could not open that page right now. Try again.', es: 'No pude abrir esa página ahora. Inténtalo de nuevo.', fr: 'Je n\'ai pas pu ouvrir cette page. Réessaie.', it: 'Non sono riuscito ad aprire quella pagina. Riprova.' },
        page_guide:     { pt: 'Observe a página e me diga com suas palavras: o que ela explica? Se tiver dúvida em alguma parte, escreva aqui.', en: 'Look at the page and tell me in your own words: what does it explain? If any part is unclear, write it here.', es: 'Observa la página y dime con tus palabras: ¿qué explica? Si tienes dudas en alguna parte, escríbelo aquí.', fr: 'Regarde la page et dis-moi avec tes mots : qu\'explique-t-elle ? Si une partie n\'est pas claire, écris-le ici.', it: 'Osserva la pagina e dimmi con parole tue: che cosa spiega? Se qualche parte non è chiara, scrivila qui.' },
        materials_none: { pt: 'Escolha um erro para ver os materiais e as páginas sobre ele.', en: 'Pick a mistake to see the materials and pages about it.', es: 'Elige un error para ver los materiales y las páginas sobre él.', fr: 'Choisis une erreur pour voir les supports et les pages à ce sujet.', it: 'Scegli un errore per vedere i materiali e le pagine su di esso.' },
        materials_empty:{ pt: 'Não encontrei páginas nos materiais para este erro.', en: 'I did not find pages in the materials for this mistake.', es: 'No encontré páginas en los materiales para este error.', fr: 'Je n\'ai pas trouvé de pages dans les supports pour cette erreur.', it: 'Non ho trovato pagine nei materiali per questo errore.' },
        page_abbr:      { pt: 'p.', en: 'p.', es: 'p.', fr: 'p.', it: 'p.' },
        has_figure:     { pt: 'tem figura', en: 'has a figure', es: 'tiene figura', fr: 'avec figure', it: 'con figura' },
        voice_mode:     { pt: 'Modo voz', en: 'Voice mode', es: 'Modo voz', fr: 'Mode voix', it: 'Modalità voce' },
        v_explain:      { pt: 'Ouvir explicação', en: 'Listen to the explanation', es: 'Escuchar la explicación', fr: 'Écouter l\'explication', it: 'Ascolta la spiegazione' },
        v_repeat:       { pt: 'Repetir áudio', en: 'Repeat audio', es: 'Repetir audio', fr: 'Répéter l\'audio', it: 'Ripeti audio' },
        v_question:     { pt: 'Ouvir pergunta', en: 'Listen to the question', es: 'Escuchar la pregunta', fr: 'Écouter la question', it: 'Ascolta la domanda' },
        v_stop:         { pt: 'Parar', en: 'Stop', es: 'Parar', fr: 'Arrêter', it: 'Ferma' },
        v_answer:       { pt: 'Responder por voz', en: 'Answer by voice', es: 'Responder por voz', fr: 'Répondre à voix haute', it: 'Rispondi a voce' },
        vconv_on:       { pt: 'Modo voz ligado: o tutor lê as respostas em voz alta (toque para desligar)', en: 'Voice mode on: the tutor reads answers aloud (tap to turn off)', es: 'Modo voz activado: el tutor lee las respuestas en voz alta (toca para apagar)', fr: 'Mode voix activé : le tuteur lit les réponses à voix haute (touche pour désactiver)', it: 'Modalità voce attiva: il tutor legge le risposte ad alta voce (tocca per disattivare)' },
        vconv_label:    { pt: 'Modo voz', en: 'Voice mode', es: 'Modo voz', fr: 'Mode voix', it: 'Modalità voce' },
        vconv_off:      { pt: 'Modo voz: ouvir as respostas do tutor em voz alta', en: 'Voice mode: listen to the tutor\'s answers', es: 'Modo voz: escuchar las respuestas del tutor', fr: 'Mode voix : écouter les réponses du tuteur', it: 'Modalità voce: ascolta le risposte del tutor' },
        fig_click:      { pt: 'Clique na figura para fazer uma pergunta sobre ela', en: 'Click the figure to ask a question about it', es: 'Haz clic en la figura para preguntar sobre ella', fr: 'Clique sur la figure pour poser une question', it: 'Clicca sulla figura per fare una domanda' },
        fig_concept:    { pt: 'Antes da sua pergunta, vamos definir o conceito que você ainda não compreendeu, sem o exercício: ', en: 'Before your question, let us define the concept you have not understood yet, without the exercise: ', es: 'Antes de tu pregunta, definamos el concepto que aún no comprendes, sin el ejercicio: ', fr: 'Avant ta question, définissons le concept que tu n\'as pas encore compris, sans l\'exercice : ', it: 'Prima della tua domanda, definiamo il concetto che non hai ancora capito, senza l\'esercizio: ' },
        fig_choose:     { pt: 'Agora escolha, na figura, o exercício sobre o qual você quer ser orientado: clique nele.', en: 'Now choose, in the figure, the exercise you want guidance on: click it.', es: 'Ahora elige, en la figura, el ejercicio sobre el que quieres orientación: haz clic en él.', fr: 'Maintenant choisis, dans la figure, l\'exercice pour lequel tu veux de l\'aide : clique dessus.', it: 'Ora scegli, nella figura, l\'esercizio su cui vuoi essere guidato: cliccaci sopra.' },
        fig_chosen:     { pt: 'Exercício escolhido. Escreva ou fale agora a sua pergunta sobre ele; vou orientar você sem dar a resposta pronta.', en: 'Exercise chosen. Now write or say your question about it; I will guide you without giving the answer.', es: 'Ejercicio elegido. Escribe o di ahora tu pregunta sobre él; te guiaré sin dar la respuesta.', fr: 'Exercice choisi. Écris ou dis maintenant ta question ; je te guiderai sans donner la réponse.', it: 'Esercizio scelto. Scrivi o di\' ora la tua domanda; ti guiderò senza dare la risposta.' },
        fig_selected:   { pt: 'Figura selecionada para a pergunta', en: 'Figure selected for the question', es: 'Figura seleccionada para la pregunta', fr: 'Figure sélectionnée pour la question', it: 'Figura selezionata per la domanda' },
        gen_button:     { pt: 'Gerar novo exercício de aprendizagem', en: 'Generate a new learning exercise', es: 'Generar un nuevo ejercicio de aprendizaje', fr: 'Générer un nouvel exercice d\'apprentissage', it: 'Genera un nuovo esercizio di apprendimento' },
        steps_title:    { pt: 'Etapas da explicação', en: 'Explanation steps', es: 'Etapas de la explicación', fr: 'Étapes de l\'explication', it: 'Fasi della spiegazione' },
        your_turn:      { pt: 'Sua vez', en: 'Your turn', es: 'Tu turno', fr: 'À toi', it: 'Tocca a te' },
        send:           { pt: 'Enviar', en: 'Send', es: 'Enviar', fr: 'Envoyer', it: 'Invia' },
        you:            { pt: 'Você', en: 'You', es: 'Tú', fr: 'Toi', it: 'Tu' },
        tutor:          { pt: 'iIA-SOCRATES', en: 'iIA-SOCRATES', es: 'iIA-SOCRATES', fr: 'iIA-SOCRATES', it: 'iIA-SOCRATES' },
        thinking:       { pt: 'O tutor está pensando… (pode levar até um minuto e meio)', en: 'The tutor is thinking… (it may take up to a minute and a half)', es: 'El tutor está pensando… (puede tardar hasta un minuto y medio)', fr: 'Le tuteur réfléchit… (cela peut prendre jusqu\'à une minute et demie)', it: 'Il tutor sta pensando… (può richiedere fino a un minuto e mezzo)' },
        understood_total:        { pt: 'Compreensão: total', en: 'Understanding: full', es: 'Comprensión: total', fr: 'Compréhension : totale', it: 'Comprensione: totale' },
        understood_parcial:      { pt: 'Compreensão: parcial', en: 'Understanding: partial', es: 'Comprensión: parcial', fr: 'Compréhension : partielle', it: 'Comprensione: parziale' },
        understood_insuficiente: { pt: 'Compreensão: ainda insuficiente', en: 'Understanding: not yet enough', es: 'Comprensión: aún insuficiente', fr: 'Compréhension : encore insuffisante', it: 'Comprensione: ancora insufficiente' },
        overcome_banner:{ pt: 'Parabéns! Você superou este erro.', en: 'Congratulations! You overcame this mistake.', es: '¡Felicidades! Superaste este error.', fr: 'Bravo ! Tu as surmonté cette erreur.', it: 'Complimenti! Hai superato questo errore.' },
        look:           { pt: 'Observe a figura', en: 'Look at the figure', es: 'Observa la figura', fr: 'Observe la figure', it: 'Osserva la figura' },
        source:         { pt: 'Fonte da imagem', en: 'Image source', es: 'Fuente de la imagen', fr: 'Source de l\'image', it: 'Fonte dell\'immagine' },
        error_generic:  { pt: 'Erro ao gerar resposta', en: 'Error generating the reply', es: 'Error al generar la respuesta', fr: 'Erreur lors de la réponse', it: 'Errore nella risposta' },
        retry_prompt:   { pt: 'Agora que você já pensou sobre isso, que tal tentar de novo um exercício parecido?', en: 'Now that you have thought about it, how about trying a similar exercise again?', es: 'Ahora que ya lo pensaste, ¿qué tal intentar de nuevo un ejercicio parecido?', fr: 'Maintenant que tu y as réfléchi, et si tu réessayais un exercice semblable ?', it: 'Ora che ci hai riflettuto, che ne dici di riprovare un esercizio simile?' },
        retry_button:   { pt: 'Tentar novamente', en: 'Try again', es: 'Intentar de nuevo', fr: 'Réessayer', it: 'Riprova' },
    };

    function lang() {
        const l = (window.i18n && typeof i18n.getLang === 'function') ? i18n.getLang() : 'pt';
        return TX.send[l] ? l : 'pt';
    }
    function t(key) {
        const e = TX[key];
        return e ? (e[lang()] || e.pt) : key;
    }

    // ─── Estado ────────────────────────────────────────────────────────────────
    let cfg = null;
    let sessionId = null;
    let pendingGameResultId = null; // vindo de um exercício (Trilha): conceito inferido do erro dessa jogada
    let currentConcept = null;      // {concept_id, label, status, ...} em estudo
    let pendingList = [];           // erros ainda não superados
    let sending = false;
    let voiceTurn = false;          // a mensagem em curso veio da voz → a resposta é lida em voz alta

    function storageKey() { return `tutor_ia_session_${cfg.role}_${cfg.userId}`; }
    function loadSessionId() { try { return localStorage.getItem(storageKey()) || null; } catch (e) { return null; } }
    function saveSessionId(id) { sessionId = id; try { localStorage.setItem(storageKey(), id); } catch (e) { /* sem localStorage: a sessão dura só esta aba */ } }
    function clearSession() { sessionId = null; try { localStorage.removeItem(storageKey()); } catch (e) { /* idem */ } }

    function apiFetch(action, options) {
        const url = cfg.apiBase.replace(/\/$/, '') + '/' + action;
        return fetch(url, Object.assign({ credentials: 'include' }, options)).then(r => r.text().then(txt => {
            try { return JSON.parse(txt); } catch (e) {
                throw new Error('o servidor respondeu com uma página de erro em vez de dados (HTTP ' + r.status + '). Tente de novo; se continuar, avise o administrador.');
            }
        }));
    }

    // ─── Marcação ──────────────────────────────────────────────────────────────
    const MIC_SVG =
        '<svg class="tia-mic-ico" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 15a3.5 3.5 0 0 0 3.5-3.5v-6a3.5 3.5 0 0 0-7 0v6A3.5 3.5 0 0 0 12 15zm6-3.5a1 1 0 1 0-2 0 4 4 0 0 1-8 0 1 1 0 1 0-2 0 6 6 0 0 0 5 5.92V20H9.5a1 1 0 1 0 0 2h5a1 1 0 1 0 0-2H13v-2.58A6 6 0 0 0 18 11.5z"/></svg>' +
        '<span class="tia-mic-bars" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>';

    /** Botão para apagar o que está escrito no chat (a conversa na tela) e recomeçar. */
    const SPEAKER_SVG = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0 0 14 8v8a4.5 4.5 0 0 0 2.5-4zM14 3.2v2.1a7 7 0 0 1 0 13.4v2.1a9 9 0 0 0 0-17.6z"/></svg>';
    const STOP_SVG = '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M6 6h12v12H6z"/></svg>';
    const VCONV_SVG = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M4 10h2v4H4v-4zm4-3h2v10H8V7zm4-4h2v18h-2V3zm4 3h2v12h-2V6zm4 4h2v4h-2v-4z"/></svg>';
    function voiceToggleHtml() {
        return ''; // botão de ligar a voz do tutor escondido: o aluno não o aciona
        if (!ttsSupported) return '';
        return '<button type="button" id="tutor-ia-voice" class="tia-clear tia-voice" aria-pressed="false">' + SPEAKER_SVG + '</button>';
    }

    function clearBarHtml() {
        return '<div class="tia-toolbar">' + voiceToggleHtml() + '<button type="button" id="tutor-ia-clear" class="tia-clear" title="' + escapeHtml(t('clear')) + '" aria-label="' + escapeHtml(t('clear')) + '">' +
            '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M9 3h6l1 2h4v2H4V5h4l1-2zm-3 6h12l-1 12H7L6 9zm4 2v8h2v-8h-2zm4 0v8h2v-8h-2z"/></svg></button></div>';
    }

    function inputAreaHtml(rows) {
        return '<div class="chat-input-area tia-input">' +
            '<button type="button" id="tutor-ia-mic" class="tia-mic" aria-label="' + escapeHtml(t('mic')) + '" title="' + escapeHtml(t('mic')) + '">' + MIC_SVG + '</button>' +
            '<textarea id="tutor-ia-input" rows="' + rows + '" placeholder="' + escapeHtml(t('placeholder')) + '"></textarea>' +
            '</div>';
    }

    function wireInput(root) {
        const voiceBtn = root.querySelector('#tutor-ia-voice');
        if (voiceBtn) { voiceBtn.addEventListener('click', toggleAutoSpeak); refreshVoiceToggle(); }
        const clearBtn = root.querySelector('#tutor-ia-clear');
        if (clearBtn) clearBtn.addEventListener('click', clearChat);
        // O microfone fica no cabeçalho (canto direito, na linha do título); só preenche a caixa de texto.
        let micBtn = document.getElementById('tutor-ia-mic');
        if (!micBtn) { // sem cabeçalho (ex.: página do professor): mantém o microfone ao lado da caixa de texto
            micBtn = document.createElement('button');
            micBtn.type = 'button'; micBtn.id = 'tutor-ia-mic'; micBtn.className = 'tia-mic';
            root.querySelector('.tia-input').insertBefore(micBtn, root.querySelector('#tutor-ia-input'));
        }
        if (!micBtn.firstChild) micBtn.innerHTML = MIC_SVG;
        micBtn.setAttribute('aria-label', t('mic')); micBtn.title = t('mic');
        micBtn.addEventListener('click', onMicClick);
        setupVoiceMode();
        root.querySelector('#tutor-ia-input').addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                if (recognizer) { sendOnEnd = true; recognizer.stop(); return; } // Enter enquanto grava: encerra a gravação e envia
                voiceTurn = isDictated(); sendMessage();
            }
        });
    }

    /** Botão flutuante + painel deslizante (modo antigo, sem a lista de erros). */
    function injectMarkup() {
        const launcher = document.createElement('div');
        launcher.id = 'tutor-ia-launcher';
        launcher.className = 'tutor-ia-launcher';
        launcher.title = t('tutor');
        launcher.innerHTML = '<span class="glyphicon glyphicon-comment" aria-hidden="true"></span>';

        const panel = document.createElement('div');
        panel.id = 'tutor-ia-panel';
        panel.className = 'tutor-ia-panel';
        panel.style.display = 'none';
        panel.innerHTML =
            '<div class="tutor-ia-panel-header"><span>' + escapeHtml(t('tutor')) + '</span>' +
            '<button type="button" id="tutor-ia-close" aria-label="Fechar">&times;</button></div>' +
            '<div class="chat-container">' +
                '<div id="tutor-ia-messages" class="chat-messages"></div>' +
                '<div id="tutor-ia-processing" class="tutor-ia-processing" style="display:none">' + escapeHtml(t('thinking')) + '</div>' +
                inputAreaHtml(2) +
            '</div>';
        document.body.appendChild(launcher);
        document.body.appendChild(panel);
        launcher.addEventListener('click', togglePanel);
        panel.querySelector('#tutor-ia-close').addEventListener('click', togglePanel);
        wireInput(panel);
    }

    /** Modo página inteira (tutor-ia.html / professor/tutor): lista de erros + chat. */
    function injectEmbedded(containerId) {
        const host = document.getElementById(containerId);
        if (!host) return;
        host.innerHTML =
            '<div class="tia-layout">' +
            '<aside class="tia-side" aria-label="Menu">' +
                '<section id="tutor-ia-errors" class="tia-errors tia-menu-sec" aria-live="polite"></section>' +
                '<section id="tutor-ia-materials" class="tia-materials tia-menu-sec"></section>' +
            '</aside>' +
            '<div class="tia-main">' +
            '<section id="tutor-ia-note" class="tia-note" aria-live="polite" hidden></section>' +
            '<section id="tutor-ia-figure" class="tia-pinned" aria-live="polite" hidden></section>' +
            '<div class="chat-container tia-chat">' +
                clearBarHtml() +
                '<div id="tutor-ia-messages" class="chat-messages"></div>' +
                '<div id="tutor-ia-processing" class="tutor-ia-processing" style="display:none">' + escapeHtml(t('thinking')) + '</div>' +
                inputAreaHtml(1) +
            '</div>' +
            '</div>' +
            '</div>';
        wireInput(host);
        host.querySelector('.tia-side').addEventListener('click', onMenuToggle);
        host.querySelector('.tia-side').addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') onMenuToggle(e); });
        renderMaterials([]);
        setupMicAvailability();
        refreshErrors().then(function () {
            if (cfg.initialQuestion) {
                // Vindo da Trilha ("Receber feedback personalizado"): conversa nova sobre o erro/conceito
                clearSession();
                pendingGameResultId = cfg.initialGameResultId || null;
                document.getElementById('tutor-ia-input').value = cfg.initialQuestion;
                voiceTurn = false;
                sendMessage();
            } else {
                var cid = cfg.initialConceptId || parseInt((new URLSearchParams(window.location.search)).get('conceito'), 10) || 0;
                var alvo = cid ? pendingList.find(function (x) { return x.concept_id === cid; }) : null;
                if (alvo) openConcept(alvo); else resumeSession();
            }
        });
    }

    function togglePanel(forceOpen) {
        const panel = document.getElementById('tutor-ia-panel');
        const shouldOpen = forceOpen === true ? true : panel.style.display === 'none';
        panel.style.display = shouldOpen ? 'flex' : 'none';
        if (shouldOpen && !panel.dataset.loaded) { panel.dataset.loaded = '1'; resumeSession(); }
    }

    // ─── Lista de erros a superar ──────────────────────────────────────────────
    // ─── Menu lateral: seções que abrem e fecham ───────────────────────────────
    function onMenuToggle(e) {
        const head = e.target.closest ? e.target.closest('.tia-menu-head') : null;
        if (!head) return;
        e.preventDefault();
        const sec = head.parentNode;
        const collapsed = sec.classList.toggle('tia-collapsed');
        head.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    }

    /**
     * Materiais da disciplina que o RAG encontra para o erro em estudo, com as PÁGINAS em que o assunto
     * e o exercício aparecem (cada página abre o PDF nela). Ficam no menu à esquerda do chat.
     */
    function renderMaterials(list) {
        const box = document.getElementById('tutor-ia-materials');
        if (!box) return;
        const items = Array.isArray(list) ? list : [];
        let html = '<div class="tia-materials-head tia-menu-head" role="button" tabindex="0" aria-expanded="true"><b>' + escapeHtml(t('materials_title')) + '</b></div>';
        if (!currentConcept && !items.length) {
            html += '<div class="tia-errors-none">' + escapeHtml(t('materials_none')) + '</div>';
        } else if (!items.length) {
            html += '<div class="tia-errors-none">' + escapeHtml(t('materials_empty')) + '</div>';
        } else {
            html += '<div class="tia-errors-hint">' + escapeHtml(t('materials_hint')) + '</div>';
            items.forEach(function (m) {
                const url = safeUrl(m.file_url);
                html += '<div class="tia-mat"><div class="tia-mat-title">' +
                    '<span aria-hidden="true">📖</span> ' +
                    (url ? '<a href="' + escapeHtml(url) + '" target="_blank" rel="noopener noreferrer">' + escapeHtml(m.title) + '</a>' : escapeHtml(m.title)) +
                    ' <span class="tia-mat-lang">' + escapeHtml(String(m.language || '').toUpperCase()) + '</span></div><div class="tia-pages">';
                (m.pages || []).forEach(function (pg) {
                    // a página abre noutra aba, direto no PDF (#page=N)
                    const pageUrl = url ? url.split('#')[0] + '#page=' + (+pg.n) : '';
                    const label = escapeHtml(t('page_abbr')) + ' ' + pg.n + (pg.figure ? ' 🖼' : '');
                    html += pageUrl
                        ? '<a class="tia-page" href="' + escapeHtml(pageUrl) + '" target="_blank" rel="noopener noreferrer"' +
                            (pg.figure ? ' title="' + escapeHtml(t('has_figure')) + '"' : '') + '>' + label + '</a>'
                        : '<span class="tia-page">' + label + '</span>';
                });
                html += '</div></div>';
            });
        }
        const wasCollapsed = box.classList.contains('tia-collapsed');
        box.innerHTML = html;
        if (wasCollapsed) box.querySelector('.tia-menu-head').setAttribute('aria-expanded', 'false');
    }
    function renderErrors(data) {
        const box = document.getElementById('tutor-ia-errors');
        if (!box) return;
        pendingList = (data && data.concepts) || [];
        const done = (data && data.overcome_total) || 0;
        const reviews = (data && data.reviews_due) || [];
        const status = { pendente: t('pending'), em_aprendizagem: t('learning'), superado: t('overcome') };

        let html = '<div class="tia-errors-head tia-menu-head" role="button" tabindex="0" aria-expanded="true"><b>' + escapeHtml(t('errors_title')) + '</b>' +
            (done ? '<span class="tia-done" title="' + escapeHtml(t('overcome_total')) + '">✔ ' + done + ' ' + escapeHtml(t('overcome_total')) + '</span>' : '') + '</div>';
        if (reviews.length) {
            html += '<div class="tia-errors-hint" role="status">⏰ <b>' + escapeHtml(t('review_due')) + ':</b> ' + reviews.map(function (r) { return escapeHtml(r.label || '') + ' (' + escapeHtml(r.interval || '') + ')'; }).join(', ') + '</div>';
        }
        if (!pendingList.length) {
            html += '<div class="tia-errors-none">' + escapeHtml(t('none')) + '</div>';
        } else {
            html += '<div class="tia-errors-hint">' + escapeHtml(t('pick')) + '</div><div class="tia-cards">';
            pendingList.forEach(function (c) {
                const sel = currentConcept && currentConcept.concept_id === c.concept_id ? ' selected' : '';
                html += '<button type="button" class="tia-card ' + escapeHtml(c.status) + sel + '" data-concept="' + c.concept_id + '">' +
                    '<span class="tia-card-label">' + escapeHtml(c.label) + '</span>' +
                    '<span class="tia-badge ' + escapeHtml(c.status) + '">' + escapeHtml(status[c.status] || c.status) + '</span>' +
                    '<span class="tia-card-meta">' + c.errors + ' ' + escapeHtml(t('errors_n')) + (c.attempts ? ' · ' + c.attempts + ' ' + escapeHtml(t('attempts_n')) : '') + '</span>' +
                    '</button>';
            });
            html += '</div>';
        }
        box.innerHTML = html;
        box.querySelectorAll('.tia-card').forEach(function (b) {
            b.addEventListener('click', function () {
                const id = parseInt(b.getAttribute('data-concept'), 10);
                const c = pendingList.find(function (x) { return x.concept_id === id; });
                if (c) openConcept(c);
            });
        });
        const input = document.getElementById('tutor-ia-input');
        if (input) input.placeholder = currentConcept ? t('placeholder') : t('placeholder0');
        updateClearState();
    }

    function refreshErrors() {
        return apiFetch('errors', { method: 'GET' })
            .then(function (resp) { if (resp.success) renderErrors(resp.data); })
            .catch(function () { /* sem lista: o chat continua a funcionar */ });
    }

    /** O aluno escolheu um erro: conversa nova e o tutor abre com uma pergunta orientadora. */
    function openConcept(concept) {
        if (sending) return;
        stopSpeaking();
        clearSession();
        pendingGameResultId = null;
        currentConcept = concept;
        clearFigure();
        hideNote();
        renderMaterials([]);
        document.getElementById('tutor-ia-messages').innerHTML = '';
        renderErrors({ concepts: pendingList, overcome_total: lastOvercomeTotal });
        postChat({ opening: true, concept_id: concept.concept_id });
    }

    let lastOvercomeTotal = 0;

    /** Limpar só fica ativo sem erro pendente em estudo (conversa sem conceito, ou conceito já superado). */
    function updateClearState() {
        const b = document.getElementById('tutor-ia-clear');
        if (!b) return;
        const blocked = false; // sempre ativo: o aluno limpa quando quiser
        b.classList.toggle('blocked', blocked);
        b.setAttribute('aria-disabled', blocked ? 'true' : 'false');
        b.title = blocked ? t('clear_blocked') : t('clear');
    }

    // Modo voz da resposta: ligado = o tutor lê cada resposta em voz alta; desligado = o aluno lê (e pode ouvir uma resposta pelo ícone)
    let autoSpeak = false;
    autoSpeak = false; // sem o botão, a leitura automática fica desligada (o aluno ouve só pelo ícone de cada mensagem ou pelo Modo voz)

    function refreshVoiceToggle() {
        const b = document.getElementById('tutor-ia-voice');
        if (!b) return;
        b.classList.toggle('on', autoSpeak);
        b.setAttribute('aria-pressed', autoSpeak ? 'true' : 'false');
        b.title = autoSpeak ? t('voice_on') : t('voice_off');
        b.setAttribute('aria-label', b.title);
    }

    function toggleAutoSpeak() {
        autoSpeak = !autoSpeak;
        try { localStorage.setItem('tutor_ia_voice', autoSpeak ? '1' : '0'); } catch (e) { /* idem */ }
        if (!autoSpeak) stopSpeaking();
        refreshVoiceToggle();
    }

    /** Apaga o que está escrito: mensagens na tela, texto digitado, voz e sessão; o aluno escolhe um erro de novo. */
    function clearChat() {
        if (sending) return;
        // O aluno pode limpar a conversa quando quiser; o erro continua pendente na lista até ser superado
        stopSpeaking();
        if (recognizer) { try { recognizer.abort ? recognizer.abort() : recognizer.stop(); } catch (e) { /* já parado */ } recognizer = null; setMicState('idle'); }
        clearSession();
        pendingGameResultId = null;
        currentConcept = null;
        voiceTurn = false;
        dictated = '';
        const list = document.getElementById('tutor-ia-messages');
        if (list) list.innerHTML = '';
        clearFigure();
        renderMaterials([]);
        const input = document.getElementById('tutor-ia-input');
        if (input) { input.value = ''; input.focus(); }
        renderErrors({ concepts: pendingList, overcome_total: lastOvercomeTotal });
    }

    // ─── Voz: saída (o tutor fala) e entrada (microfone, como o Modo Voz do ChatGPT) ──
    const SPEECH_LANGS = { pt: 'pt-BR', en: 'en-US', fr: 'fr-FR', es: 'es-ES', it: 'it-IT' };
    const ttsSupported = typeof window !== 'undefined' && 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition || null;
    let speaking = false;
    let speakingBtn = null;         // ícone de «ouvir» da mensagem que está a ser lida
    let recognizer = null;
    let heard = '';
    let dictated = '';              // última transcrição do microfone, à espera do clique em Enviar
    let sendOnEnd = false;          // clique/Enter durante a gravação: ao terminar, envia o que foi ouvido
    function isDictated() { const i = document.getElementById('tutor-ia-input'); return !!(dictated && i && i.value.trim() === dictated); }

    function currentSpeechLang() { return SPEECH_LANGS[lang()] || 'pt-BR'; }

    function pickVoice(langTag) {
        const voices = window.speechSynthesis.getVoices() || [];
        const base = langTag.split('-')[0].toLowerCase();
        return voices.find(v => v.lang && v.lang.toLowerCase() === langTag.toLowerCase())
            || voices.find(v => v.lang && v.lang.toLowerCase().indexOf(base) === 0) || null;
    }

    function speechChunks(text) {
        const clean = String(text || '').replace(/[*_#`>~]+/g, ' ').replace(/\s+/g, ' ').trim();
        if (!clean) return [];
        return (clean.match(/[^.!?;:]+[.!?;:]*/g) || [clean]).map(s => s.trim()).filter(Boolean);
    }

    function setMicState(state) {
        const b = document.getElementById('tutor-ia-mic');
        if (!b) return;
        b.classList.remove('listening', 'speaking');
        if (state === 'listening' || state === 'speaking') b.classList.add(state);
        const label = state === 'listening' ? t('mic_stop') : (state === 'speaking' ? t('mic_speaking') : t('mic'));
        b.setAttribute('aria-label', label);
        b.setAttribute('aria-pressed', state === 'idle' ? 'false' : 'true');
        b.title = label;
    }

    function setListenBtn(btn, on) {
        if (!btn) return;
        btn.classList.toggle('playing', on);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
        if (btn.classList.contains('tia-vbtn')) return; // botões do «Modo voz» da figura têm rótulo fixo
        btn.title = on ? t('listen_stop') : t('listen');
        btn.setAttribute('aria-label', btn.title);
        btn.innerHTML = on ? STOP_SVG : SPEAKER_SVG;
    }

    function stopSpeaking() {
        if (!ttsSupported) return;
        if (window.IfrSpeech) IfrSpeech.stop(); else window.speechSynthesis.cancel();
        setListenBtn(speakingBtn, false);
        speakingBtn = null;
        if (speaking) { speaking = false; setMicState('idle'); }
    }

    /** Lê a resposta do tutor em voz alta (modo voz ligado, aluno falou, ou ícone «ouvir» da mensagem). */
    function speak(text, btn) {
        if (!ttsSupported) return;
        const chunks = speechChunks(text);
        if (!chunks.length) return;
        stopSpeaking();
        speakingBtn = btn || null;
        setListenBtn(speakingBtn, true);
        const langTag = currentSpeechLang();
        speaking = true;
        setMicState('speaking');
        const finish = function () { if (speaking) { speaking = false; setMicState('idle'); setListenBtn(speakingBtn, false); speakingBtn = null; if (voiceConv) setTimeout(resumeVoiceConv, 300); } };
        if (window.IfrSpeech) {
            // auxiliar compartilhado: espera depois do cancel, guarda as falas, escolhe a voz e tenta de novo se nada soar
            if (!IfrSpeech.say(chunks.join(' '), { lang: langTag, rate: 0.95, onend: finish, onerror: finish })) finish();
            return;
        }
        const voice = pickVoice(langTag);
        chunks.forEach(function (chunk, i) {
            const u = new SpeechSynthesisUtterance(chunk);
            u.lang = langTag;
            if (voice) u.voice = voice;
            u.rate = 0.95;
            u.onend = function () { if (i === chunks.length - 1) finish(); };
            u.onerror = function (e) { if (e && (e.error === 'interrupted' || e.error === 'canceled')) return; finish(); };
            window.speechSynthesis.speak(u);
        });
    }
    if (ttsSupported) {
        window.speechSynthesis.getVoices(); // o Chrome carrega a lista de vozes de forma assíncrona
        window.addEventListener('beforeunload', function () { window.speechSynthesis.cancel(); });
    }

    // Modo voz (só ouvir): botão no cabeçalho, na linha do título. Ligado, o tutor LÊ EM VOZ ALTA cada resposta/explicação;
    // não escuta o aluno (para falar a pergunta há o microfone da barra de escrita, que só preenche o texto).
    let voiceConv = false;

    function refreshVoiceConv() {
        const b = document.getElementById('tutor-ia-vconv');
        if (!b) return;
        b.classList.toggle('on', voiceConv);
        b.setAttribute('aria-pressed', voiceConv ? 'true' : 'false');
        b.title = voiceConv ? t('vconv_on') : t('vconv_off');
        b.setAttribute('aria-label', b.title);
        const lab = b.querySelector('.tia-vconv-label');
        if (lab) lab.textContent = t('vconv_label');
    }
    function toggleVoiceConv() {
        voiceConv = !voiceConv;
        if (!voiceConv) stopSpeaking();
        refreshVoiceConv();
    }
    function setupVoiceMode() {
        const b = document.getElementById('tutor-ia-vconv');
        if (!b) return;
        if (!ttsSupported) { b.style.display = 'none'; return; }
        b.style.display = '';
        if (!b.firstChild) b.innerHTML = VCONV_SVG;
        b.onclick = toggleVoiceConv;
        refreshVoiceConv();
    }
    function resumeVoiceConv() { /* modo só ouvir: não volta a escutar */ }

    function setupMicAvailability() {
        const b = document.getElementById('tutor-ia-mic');
        if (b && !SR) { b.classList.add('unsupported'); b.title = t('mic_no'); }
    }

    function onMicClick() {
        if (sending) return;
        if (speaking) { stopSpeaking(); return; }                 // 3º estado: interrompe a voz do tutor
        if (recognizer) { sendOnEnd = true; recognizer.stop(); return; } // 2º estado: para de gravar e ENVIA o que foi ouvido
        if (!SR) { appendNotice(t('mic_no'), 'warning'); return; }
        startListening();
    }

    function startListening() {
        const input = document.getElementById('tutor-ia-input');
        heard = '';
        let finalText = '';
        let failed = false;
        const rec = new SR();
        recognizer = rec;
        rec.lang = currentSpeechLang();
        rec.interimResults = true;      // a transcrição aparece enquanto o aluno fala
        rec.continuous = false;         // termina sozinha quando ele faz uma pausa
        rec.maxAlternatives = 1;
        rec.onstart = function () { setMicState('listening'); input.value = ''; };
        rec.onresult = function (e) {
            let interim = '';
            for (let i = e.resultIndex; i < e.results.length; i++) {
                const r = e.results[i];
                if (r.isFinal) finalText += r[0].transcript; else interim += r[0].transcript;
            }
            heard = (finalText + interim).trim();
            input.value = heard;
        };
        rec.onerror = function (e) {
            failed = true;
            if (e.error === 'aborted') return;
            if (e.error === 'not-allowed' || e.error === 'service-not-allowed') appendNotice(t('mic_denied'), 'warning');
            else if (e.error === 'no-speech') appendNotice(t('mic_empty'), 'info');
            if (voiceConv) { voiceConv = false; refreshVoiceConv(); } // evita laço de escuta sem fala
        };
        rec.onend = function () {
            recognizer = null;
            setMicState('idle');
            const text = (finalText || heard).trim();
            // O microfone só escreve o que o aluno falou: a mensagem só é enviada quando ele clicar em Enviar
            const autoSend = sendOnEnd; sendOnEnd = false;
            if (text && !failed) {
                input.value = text; dictated = text; input.focus();
                if (autoSend && !sending) { voiceTurn = true; sendMessage(); } // clique no microfone (ou Enter) enquanto ouvia = enviar
            }
        };
        try { rec.start(); } catch (e) { recognizer = null; setMicState('idle'); }
    }

    // ─── Mensagens ─────────────────────────────────────────────────────────────
    function senderLabel(role) { return role === 'ia' ? t('tutor') : t('you'); }

    function appendMessage(role, text, understanding) {
        const list = document.getElementById('tutor-ia-messages');
        const wrap = document.createElement('div');
        wrap.className = 'chat-message ' + (role === 'ia' ? 'ia' : 'student');
        let extra = '';
        if (role === 'student' && understanding) {
            extra = '<div class="tia-eval ' + escapeHtml(understanding) + '">' + escapeHtml(t('understood_' + understanding)) + '</div>';
        }
        // Texto do tutor no design do sistema: blocos «Conceito/Explicação/Exemplo… + Sua vez» (mesmo estilo do quadro de orientação);
        // respostas curtas sem títulos ganham negrito/itálico e quebras de linha.
        let bodyHtml = escapeHtml(text);
        let rich = '';
        if (role === 'ia') {
            if (/^\s*(?:\*\*|__)?\s*[A-Za-zÀ-ÿ][A-Za-zÀ-ÿ' ]{2,30}?\s*:\s*(?:\*\*|__)?/m.test(text) && /\n/.test(text)) { bodyHtml = noteHtml(text); rich = ' tia-rich'; }
            else { bodyHtml = inlineMd(text).replace(/\n/g, '<br>'); rich = ' tia-plain'; }
        }
        wrap.innerHTML = '<div class="message-sender">' + escapeHtml(senderLabel(role)) + '</div>' +
            '<div class="message-text' + rich + '">' + bodyHtml + '</div>' + extra;
        if (role === 'ia' && ttsSupported && text) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'tia-listen';
            setListenBtn(btn, false);
            btn.addEventListener('click', function () { if (speakingBtn === btn) stopSpeaking(); else speak(text, btn); });
            wrap.appendChild(btn);
        }
        list.appendChild(wrap);
        list.scrollTop = list.scrollHeight;
        return wrap;
    }

    /** Mostra a avaliação do raciocínio na última mensagem do aluno. */
    function markLastStudentEval(understanding) {
        if (!understanding) return;
        const list = document.getElementById('tutor-ia-messages');
        const mine = list.querySelectorAll('.chat-message.student');
        const last = mine[mine.length - 1];
        if (!last || last.querySelector('.tia-eval')) return;
        const d = document.createElement('div');
        d.className = 'tia-eval ' + understanding;
        d.textContent = t('understood_' + understanding);
        last.appendChild(d);
    }

    function appendNotice(text, type) {
        const list = document.getElementById('tutor-ia-messages');
        if (!list) return;
        const div = document.createElement('div');
        div.className = 'alert alert-' + (type || 'warning');
        div.style.fontSize = '13px';
        div.textContent = text;
        list.appendChild(div);
        list.scrollTop = list.scrollHeight;
    }

    /**
     * Clique numa página dos materiais: o tutor EXPLICA o conteúdo dela (só texto, sem imagem), no mesmo quadro e no mesmo formato
     * das explicações dos erros para superar. O chat continua vazio até o aluno responder ou perguntar.
     */
    function explainPage(mid, page, btn) {
        if (!mid || !page || sending) return;
        document.querySelectorAll('.tia-page.tia-page-on').forEach(function (n) { n.classList.remove('tia-page-on'); });
        if (btn) btn.classList.add('tia-page-on');
        stopSpeaking();
        const note = document.getElementById('tutor-ia-note');
        if (!note) return;
        note.hidden = false;
        note.innerHTML = '<div class="tia-note-text"><p class="tia-note-loading">' + escapeHtml(t('page_loading')) + '</p></div>';
        setSending(true);
        apiFetch('material_explain', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ material_id: mid, page: page, language: lang() }),
        }).then(function (r) {
            setSending(false);
            if (!r.success || !r.data || !r.data.response) throw new Error(r.message || 'erro');
            showNote(r.data.response, voiceConv || autoSpeak);
        }).catch(function (err) {
            setSending(false);
            note.innerHTML = '<div class="tia-note-text"><p class="tia-note-loading">' + escapeHtml(err && err.message && err.message.length < 120 ? err.message : t('page_error')) + '</p></div>';
        });
    }
    function safeUrl(url) { return typeof url === 'string' && /^https?:\/\//i.test(url) ? url : null; }

    /**
     * Figuras pedagógicas: cada uma com a explicação (legenda) e a pergunta orientadora.
     *   exercise  o exercício que o aluno errou (js/fraction-bars.js)
     *   image     figura do jogo      external  imagem de fonte externa (https)
     */
    /** Desenha uma figura no elemento. Devolve false se não houver como desenhá-la. */
    function renderVisual(holder, v) {
        if (v.kind === 'concept' && v.spec && typeof window.renderTutorFigure === 'function') {
            return window.renderTutorFigure(holder, v.spec);
        }
        if (v.kind === 'exercise' && v.visual_data) {
            if (typeof window.renderTutorExercise === 'function') return window.renderTutorExercise(holder, v.visual_data);
            if (typeof window.renderFractionBars === 'function') { window.renderFractionBars(holder, v.visual_data); return true; }
            return false;
        }
        if ((v.kind === 'image' || v.kind === 'external') && v.src && (v.kind === 'image' || safeUrl(v.src))) {
            const img = document.createElement('img');
            img.src = v.src;
            img.alt = v.caption || '';
            img.referrerPolicy = 'no-referrer';
            img.loading = 'lazy';
            holder.appendChild(img);
            return true;
        }
        return false;
    }

    /**
     * «Modo voz» de cada figura: o aluno ouve a explicação própria da figura, repete o áudio ou ouve a pergunta
     * orientadora. O primeiro clique abre as opções e já lê a explicação; clicar de novo fecha e para o áudio.
     * Usa a voz do navegador (Web Speech API) no idioma da interface; sem suporte, o controle não aparece.
     */
    function voiceControls(v) {
        if (!ttsSupported || !(v.caption || v.question)) return null;
        let lastText = null;
        const box = document.createElement('div');
        box.className = 'tia-voice-ctl';

        const mode = document.createElement('button');
        mode.type = 'button';
        mode.className = 'tia-vmode';
        mode.setAttribute('aria-expanded', 'false');
        mode.innerHTML = SPEAKER_SVG + '<span>' + escapeHtml(t('voice_mode')) + '</span>';

        const opts = document.createElement('div');
        opts.className = 'tia-vopts';
        opts.hidden = true;

        const make = function (label, icon) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'tia-vbtn';
            b.setAttribute('aria-pressed', 'false');
            b.innerHTML = icon + '<span>' + escapeHtml(label) + '</span>';
            opts.appendChild(b);
            return b;
        };
        const REPEAT_SVG = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M12 5V2L8 6l4 4V7a5 5 0 1 1-5 5H5a7 7 0 1 0 7-7z"/></svg>';
        const ASK_SVG = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M11 18h2v-2h-2v2zm1-16a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm0 18a8 8 0 1 1 0-16 8 8 0 0 1 0 16zm0-14a4 4 0 0 0-4 4h2a2 2 0 1 1 3 1.7c-1 .6-2 1.3-2 3.3h2c0-1.3.6-1.6 1.4-2.2A4 4 0 0 0 12 6z"/></svg>';
        const PLAY_SVG = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M8 5v14l11-7z"/></svg>';
        const bExplain = make(t('v_explain'), PLAY_SVG);
        const bRepeat = make(t('v_repeat'), REPEAT_SVG);
        const bAsk = make(t('v_question'), ASK_SVG);
        // cada «Modo voz» tem o seu próprio botão de resposta: o aluno responde, por voz, à pergunta DESTA figura
        const bAnswer = make(t('v_answer'), '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M12 15a3.5 3.5 0 0 0 3.5-3.5v-6a3.5 3.5 0 0 0-7 0v6A3.5 3.5 0 0 0 12 15zm6-3.5a1 1 0 1 0-2 0 4 4 0 0 1-8 0 1 1 0 1 0-2 0 6 6 0 0 0 5 5.92V20h-1.5a1 1 0 1 0 0 2h5a1 1 0 1 0 0-2H13v-2.58A6 6 0 0 0 18 11.5z"/></svg>');
        bAnswer.addEventListener('click', function () {
            if (sending) return;
            if (recognizer) { recognizer.stop(); return; }
            stopSpeaking();
            if (!SR) { appendNotice(t('mic_no'), 'warning'); return; }
            focusFigure = { kind: v.kind, src: v.kind === 'image' || v.kind === 'external' ? v.src : undefined, caption: v.caption, question: v.question };
            selectFigureCard(box.closest('.tia-figure'));
            startListening();
        });

        // fala o texto neste botão; clicar de novo no botão que está falando para o áudio
        const play = function (text, btn) {
            if (!text) return;
            if (speakingBtn === btn) { stopSpeaking(); return; }
            lastText = text;
            speak(text, btn);
        };
        bExplain.addEventListener('click', function () { play(v.caption, bExplain); });
        bAsk.addEventListener('click', function () { play(v.question, bAsk); });
        bRepeat.addEventListener('click', function () { play(lastText || v.caption, bRepeat); });
        mode.addEventListener('click', function () {
            const opening = opts.hidden;
            opts.hidden = !opening;
            mode.setAttribute('aria-expanded', opening ? 'true' : 'false');
            mode.classList.toggle('on', opening);
            if (opening) play(v.caption, bExplain); else stopSpeaking();
        });

        box.appendChild(mode);
        box.appendChild(opts);
        return box;
    }
    /** Uma figura com legenda explicativa e pergunta orientadora. */
    function figureCard(v, className) {
        const wrap = document.createElement('div');
        wrap.className = className;
        const holder = document.createElement('div');
        holder.className = 'tia-figure-art';
        wrap.appendChild(holder);
        if (!renderVisual(holder, v)) return null;
        if (document.getElementById('tutor-ia-figure')) {
            // a figura é clicável: o aluno escolhe sobre qual figura/exercício quer perguntar
            holder.classList.add('tia-clickable');
            holder.tabIndex = 0;
            holder.setAttribute('role', 'button');
            holder.title = t('fig_click');
            holder.setAttribute('aria-label', t('fig_click'));
            holder.addEventListener('click', function () { onFigureClick(v, wrap); });
            holder.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onFigureClick(v, wrap); } });
            if (focusFigure && focusFigure.src === v.src && focusFigure.caption === v.caption) wrap.classList.add('tia-fig-selected');
        }
        const cap = document.createElement('div');
        cap.className = 'tia-figure-caption';
        cap.innerHTML = '<b>' + escapeHtml(t('look')) + '.</b> ' + escapeHtml(v.caption || '');
        wrap.appendChild(cap);
        if (v.question) {
            const q = document.createElement('div');
            q.className = 'tia-figure-question';
            q.textContent = v.question;
            wrap.appendChild(q);
        }
        const vc = voiceControls(v);
        if (vc) wrap.appendChild(vc);
        if (v.kind === 'external' && v.source) {
            const s = document.createElement('div');
            s.className = 'tia-figure-source';
            s.textContent = t('source') + ': ' + v.source;
            wrap.appendChild(s);
        }
        return wrap;
    }

    let figureCollapsed = true;     // a figura de apoio começa escondida; o aluno abre quando quiser

    /** Painel fixo com a figura de apoio: fica à vista enquanto o aluno lê e responde. */
    function setFigure(list) {
        const box = document.getElementById('tutor-ia-figure');
        if (!box) return;
        currentFigures = Array.isArray(list) ? list : [];
        box.innerHTML = '';
        const cards = (Array.isArray(list) ? list : []).map(function (v) { return figureCard(v, 'tia-figure tia-figure-pinned'); }).filter(Boolean);
        if (!cards.length) { box.hidden = true; return; }
        const head = document.createElement('div');
        head.className = 'tia-pinned-head';
        head.innerHTML = '<b>' + escapeHtml(t('figure_title')) + '</b>';
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'tia-pinned-toggle';
        const body = document.createElement('div');
        body.className = 'tia-pinned-body';
        cards.forEach(function (c) { body.appendChild(c); });
        const apply = function () {
            body.hidden = figureCollapsed;
            toggle.textContent = figureCollapsed ? t('fig_show') : t('fig_hide');
        };
        toggle.addEventListener('click', function () { figureCollapsed = !figureCollapsed; apply(); });
        head.appendChild(toggle);
        box.appendChild(head);
        box.appendChild(body);
        apply();
        box.hidden = false;
    }

    function clearFigure() { focusFigure = null; conceptExplainedFor = null; hideNote(); const st = document.getElementById('tutor-ia-steps'); if (st) { st.hidden = true; st.innerHTML = ''; } setFigure([]); }

    /**
     * Orientação do tutor ANTES de o aluno escrever (explicação do conceito, pergunta de abertura): vai para um
     * quadro fora do chat. O chat só recebe texto depois que o aluno responde ou pergunta.
     */
    /** **negrito** simples, depois de escapar o HTML. */
    function inlineMd(s) { return escapeHtml(s).replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>').replace(/\*([^*\n]+)\*/g, '<i>$1</i>'); }

    /**
     * Abertura do tutor em blocos: «Conceito», «Antes de começar», «Explicação», «Exemplo» (cada título «Rótulo:» no início de uma
     * linha, com ou sem **negrito**) e, no fim, a pergunta para o aluno aplicar («Sua vez»).
     */
    function noteHtml(text) {
        const raw = String(text || '').replace(/\r/g, '').trim();
        const head = /^\s*(?:\*\*|__)?\s*([A-Za-zÀ-ÿ][A-Za-zÀ-ÿ' ]{2,30}?)\s*:\s*(?:\*\*|__)?\s*(.*)$/;
        const secs = [];
        let cur = null;
        raw.split('\n').forEach(function (line) {
            const m = head.exec(line);
            if (m && m[1].split(' ').length <= 4) { cur = { title: m[1], body: [] }; secs.push(cur); if (m[2].trim()) cur.body.push(m[2].trim()); }
            else if (line.trim()) { if (!cur) { cur = { title: '', body: [] }; secs.push(cur); } cur.body.push(line.trim()); }
        });
        // a última frase, se for pergunta, vira o convite «Sua vez»
        let question = '';
        const last = secs[secs.length - 1];
        const tail = last && last.body.length > 1 ? last.body[last.body.length - 1] : '';
        if (tail && !/[.!?:;]\s*$/.test(tail)) {
            // pedido final sem pontuação («Consegue explicar isso com as suas palavras…»): é a pergunta do aluno
            question = tail + '?';
            last.body.pop();
        } else if (last && last.body.length) {
            const joined = last.body.join(' ');
            const parts = joined.split(/(?<=[.!?])\s+/);
            const q = parts[parts.length - 1];
            if (/\?\s*$/.test(q)) { question = q; const rest = parts.slice(0, -1).join(' ').trim(); last.body = rest ? [rest] : []; }
        }
        let n = 0;
        let html = '';
        secs.forEach(function (s) {
            if (!s.title && !s.body.length) return;
            n += 1;
            html += '<div class="tia-sec">' + (s.title ? '<span class="tia-sec-n">' + n + '</span>' : '') +
                '<div class="tia-sec-b">' + (s.title ? '<b class="tia-sec-t">' + escapeHtml(s.title) + '</b>' : '') +
                (s.body.length ? '<p>' + s.body.map(inlineMd).join('</p><p>') + '</p>' : '') + '</div></div>';
        });
        if (question) html += '<div class="tia-ask"><b>' + escapeHtml(t('your_turn')) + '</b><p>' + inlineMd(question) + '</p></div>';
        return html || '<p>' + inlineMd(raw) + '</p>';
    }

    let noteHidden = true;          // a explicação (Conceito · Antes de começar · Explicação) começa escondida; o aluno pode esconder/mostrar a explicação (o estado vale para as próximas)
    function applyNoteVisibility(box) {
        const body = box.querySelector('.tia-note-text'), btn = box.querySelector('.tia-note-toggle');
        if (body) body.hidden = noteHidden;
        const listen = box.querySelector('.tia-listen'); if (listen) listen.hidden = noteHidden;
        if (btn) { btn.setAttribute('aria-expanded', noteHidden ? 'false' : 'true'); btn.textContent = (noteHidden ? '▸ ' + t('note_show') : '▾ ' + t('note_hide')); }
        box.classList.toggle('tia-note-collapsed', noteHidden);
    }
    function showNote(text, speakIt) {
        const box = document.getElementById('tutor-ia-note');
        if (!box) return false;
        box.innerHTML = '';
        const tg = document.createElement('button');
        tg.type = 'button';
        tg.className = 'tia-note-toggle';
        tg.addEventListener('click', function () { noteHidden = !noteHidden; applyNoteVisibility(box); });
        box.appendChild(tg);
        const p = document.createElement('div');
        p.className = 'tia-note-text';
        p.innerHTML = noteHtml(text);
        box.appendChild(p);
        if (ttsSupported && text) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'tia-listen';
            setListenBtn(btn, false);
            btn.addEventListener('click', function () { if (speakingBtn === btn) stopSpeaking(); else speak(text, btn); });
            box.appendChild(btn);
            if (speakIt) speak(text, btn);
        }
        box.hidden = false;
        applyNoteVisibility(box);
        return true;
    }
    function hideNote() { const b = document.getElementById('tutor-ia-note'); if (b) { b.hidden = true; b.innerHTML = ''; } }

    // Figura/exercício escolhido pelo aluno para a pergunta (só o texto vai ao tutor — nunca a imagem)
    let focusFigure = null;
    let conceptExplainedFor = null;

    function selectFigureCard(wrap) {
        document.querySelectorAll('.tia-fig-selected').forEach(function (n) { n.classList.remove('tia-fig-selected'); });
        if (wrap) wrap.classList.add('tia-fig-selected');
    }

    /**
     * Clique na figura: 1) o tutor define o conceito que o aluno não compreende, sem o exercício;
     * 2) pede que ele escolha, na figura, o exercício para ser orientado; 3) o clique no exercício fixa a pergunta.
     */
    function onFigureClick(v, wrap) {
        if (sending) return;
        const key = currentConcept ? currentConcept.concept_id : 0;
        const ref = { kind: v.kind, src: v.kind === 'image' || v.kind === 'external' ? v.src : undefined, caption: v.caption, question: v.question };
        if (conceptExplainedFor === key && v.kind === 'exercise') {
            focusFigure = ref;
            selectFigureCard(wrap);
            // Exercício escolhido: apaga tudo o que está no chat e começa o diálogo socrático — o tutor só pergunta,
            // o aluno responde por escrito ou por voz, e as perguntas seguem até ele encontrar a resposta.
            stopSpeaking();
            clearSession();
            pendingGameResultId = null;
            const list = document.getElementById('tutor-ia-messages');
            if (list) list.innerHTML = '';
            hideNote();
            const input = document.getElementById('tutor-ia-input');
            if (input) { input.value = ''; input.focus(); }
            const body = { opening: true, focus_figure: { kind: ref.kind, caption: ref.caption, question: ref.question } };
            if (currentConcept) body.concept_id = currentConcept.concept_id;
            postChat(body);
            return;
        }
        // o exercício só pode ser escolhido depois da definição e da explicação do conceito
        focusFigure = v.kind === 'exercise' ? null : ref;
        selectFigureCard(v.kind === 'exercise' ? null : wrap);
        explainConcept();
    }

    /**
     * Define e explica o conceito (sem o exercício) e só então pede que o aluno escolha o exercício na figura.
     * A explicação vem do erro em estudo e da legenda da figura de CONCEITO (nunca dos números do exercício).
     */
    function explainConcept(silent) {
        const key = currentConcept ? currentConcept.concept_id : 0;
        if (conceptExplainedFor === key) return;
        conceptExplainedFor = key;
        const label = currentConcept && currentConcept.label ? currentConcept.label : '';
        const defs = currentFigures.filter(function (f) { return f.kind !== 'exercise' && f.caption; }).map(function (f) { return f.caption; });
        const text = (t('fig_concept') + (label ? '«' + label + '». ' : '') + defs.join(' ') + ' ' + t('fig_choose')).replace(/\s+/g, ' ').trim();
        showNote(text, !silent && (voiceConv || autoSpeak));
    }
    let currentFigures = [];

    /** Figura de apoio apareceu: se há exercício para escolher, o conceito é explicado antes, sem esperar o clique. */
    function maybeExplainConcept() {
        if (currentConcept && currentFigures.some(function (f) { return f.kind === 'exercise'; })) explainConcept(true);
    }

    function appendVisuals(visuals) {
        if (!Array.isArray(visuals) || !visuals.length) return;
        if (document.getElementById('tutor-ia-figure')) return; // as figuras ficam só no painel de apoio, não vão para o chat
        const list = document.getElementById('tutor-ia-messages');
        visuals.forEach(function (v) {
            const wrap = figureCard(v, 'chat-message ia tutor-ia-visual tia-figure');
            if (wrap) list.appendChild(wrap);
        });
        list.scrollTop = list.scrollHeight;
    }

    /** ETAPA 9: parabeniza e sugere gerar um novo exercício de aprendizagem (Gerar novos exercícios do jogo). */
    function genCtaHtml() {
        if (!cfg.gameUrl) return '';
        let url = '#';
        try { const u = new URL(cfg.gameUrl, window.location.href); u.hash = 'gerar'; url = u.toString(); } catch (e) { /* sem URL do jogo */ }
        return '<div style="margin-top:8px"><a class="btn btn-sm btn-success" href="' + escapeHtml(url) + '">' + escapeHtml(t('gen_button')) + '</a></div>';
    }

    /** Trilha das 9 etapas da explicação (a etapa em curso vem do servidor). */
    function renderSteps(etapa) {
        const box = document.getElementById('tutor-ia-steps');
        if (!box || !etapa || !Array.isArray(etapa.steps)) return;
        let html = '<ol class="tia-steps" aria-label="' + escapeHtml(t('steps_title')) + '">';
        etapa.steps.forEach(function (s) {
            const cls = s.n < etapa.n ? 'done' : (s.n === etapa.n ? 'current' : '');
            html += '<li class="' + cls + '"' + (s.n === etapa.n ? ' aria-current="step"' : '') + '><span class="tia-step-n">' + (s.n < etapa.n ? '✔' : s.n) + '</span><span class="tia-step-t">' + escapeHtml(s.name) + '</span></li>';
        });
        box.innerHTML = html + '</ol>';
        box.hidden = false;
    }

    function appendOvercome(label) {
        const list = document.getElementById('tutor-ia-messages');
        const div = document.createElement('div');
        div.className = 'tia-overcome';
        div.innerHTML = '<span aria-hidden="true">✔</span> ' + escapeHtml(t('overcome_banner')) + (label ? ' <b>' + escapeHtml(label) + '</b>' : '') + genCtaHtml();
        list.appendChild(div);
        list.scrollTop = list.scrollHeight;
    }

    /** Convite para tentar de novo no jogo (depois de algumas trocas, 1x por conversa). */
    function appendRetryCta(gameName, operator, difficulty) {
        const list = document.getElementById('tutor-ia-messages');
        const div = document.createElement('div');
        div.className = 'alert alert-success tutor-ia-retry-cta';
        div.style.fontSize = '13px';
        const text = document.createElement('div');
        text.textContent = t('retry_prompt');
        div.appendChild(text);
        if (cfg.gameUrl) {
            const menuOperations = {
                squareOne: { plus: 'plus', minus: 'minus' },
                circleOne: { plus: 'plus', minus: 'minus', mixed: 'mixed' },
                squareTwo: { equal: 'minus', minus: 'minus' },
                squareThree: { times: 'times' },
                squareFour: { divide: 'divide', div: 'divide' },
                planeOne: { first: 'first', full: 'full', plane: 'first' },
                mixedOne: { mixed: 'mixed' },
            };
            const url = new URL(cfg.gameUrl, window.location.href);
            const menuOperation = menuOperations[gameName] && menuOperations[gameName][operator];
            if (menuOperation) {
                const maxLevel = gameName === 'squareTwo' ? 5 : 3;
                const level = Math.max(1, Math.min(maxLevel, Number(difficulty) || 1));
                url.hash = `jogar=${encodeURIComponent(gameName)}:${encodeURIComponent(menuOperation)}:${level}`;
            }
            const link = document.createElement('a');
            link.href = url.toString();
            link.className = 'btn btn-sm btn-success';
            link.style.marginTop = '6px';
            link.textContent = t('retry_button');
            div.appendChild(document.createElement('br'));
            div.appendChild(link);
        }
        list.appendChild(div);
        list.scrollTop = list.scrollHeight;
    }

    function resumeSession() {
        sessionId = loadSessionId();
        if (!sessionId) return;
        apiFetch('history?session_id=' + encodeURIComponent(sessionId), { method: 'GET' })
            .then(resp => {
                if (!resp.success || !resp.data) return;
                let started = false;
                (resp.data.messages || []).forEach(m => {
                    const isIa = m.sender_role === 'ia';
                    // a abertura do tutor (antes de o aluno escrever) fica no quadro, não no chat
                    if (isIa && !started && document.getElementById('tutor-ia-note')) { showNote(m.message, false); return; }
                    started = true;
                    appendMessage(isIa ? 'ia' : 'student', m.message, m.understanding);
                });
                const cid = resp.data.concept_id;
                if (cid) {
                    currentConcept = pendingList.find(c => c.concept_id === cid) || null;
                    renderErrors({ concepts: pendingList, overcome_total: lastOvercomeTotal });
                    // retoma a figura de apoio do conceito em estudo
                    if (currentConcept) apiFetch('materials?concept_id=' + cid + '&language=' + encodeURIComponent(lang()), { method: 'GET' }).then(function (r) { if (r.success && r.data) renderMaterials(r.data.materials); }).catch(function () { /* sem materiais: segue */ });
                    if (currentConcept) apiFetch('figure?concept_id=' + cid + '&language=' + encodeURIComponent(lang()), { method: 'GET' }).then(function (r) { if (r.success && r.data) setFigure(r.data.figure); }).catch(function () { /* sem figura: segue */ });
                }
            })
            .catch(() => { /* sessão pode ter expirado — começa do zero */ });
    }

    function setSending(isSending) {
        sending = isSending;
        const send = document.getElementById('tutor-ia-send');
        const input = document.getElementById('tutor-ia-input');
        const mic = document.getElementById('tutor-ia-mic');
        if (send) send.disabled = isSending;
        if (input) input.disabled = isSending;
        if (mic) mic.classList.toggle('busy', isSending);
        const clr = document.getElementById('tutor-ia-clear');
        if (clr) clr.disabled = isSending;
        updateClearState();
        const proc = document.getElementById('tutor-ia-processing');
        if (proc) proc.style.display = isSending ? 'block' : 'none';
    }

    function sendMessage() {
        if (sending) return;
        const input = document.getElementById('tutor-ia-input');
        const question = input.value.trim();
        if (!question) return;
        stopSpeaking();
        hideNote();
        appendMessage(cfg.role, question);
        input.value = '';
        const body = { question: question };
        if (currentConcept) body.concept_id = currentConcept.concept_id;
        if (focusFigure) body.focus_figure = { kind: focusFigure.kind, caption: focusFigure.caption, question: focusFigure.question }; // só texto, sem imagem
        postChat(body);
    }

    /** Envia ao tutor (mensagem do aluno ou abertura de um erro) e desenha a resposta. */
    function postChat(body) {
        setSending(true);
        body.session_id = sessionId;
        body.language = lang();
        if (pendingGameResultId) body.game_result_id = pendingGameResultId;
        const viaVoice = voiceTurn;
        voiceTurn = false;
        if (viaVoice) body.voice = true; // métrica: uso da voz

        apiFetch('chat', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        }).then(resp => {
            setSending(false);
            if (!resp.success) {
                const code = resp.data && resp.data.code;
                const unavailable = code === 'LLM_UNAVAILABLE' || /indispon/i.test(resp.message || '');
                appendNotice(resp.message || t('error_generic'), unavailable || code === 'OUT_OF_SCOPE' ? 'warning' : 'danger');
                return;
            }
            const d = resp.data || {};
            pendingGameResultId = null; // só valia para a 1ª mensagem
            if (d.session_id) saveSessionId(d.session_id);
            if (d.concept && d.concept.concept_id) currentConcept = d.concept.status === 'superado' ? null : d.concept;
            if (typeof d.overcome_total === 'number') lastOvercomeTotal = d.overcome_total;

            markLastStudentEval(d.understanding);
            if (d.overcome || d.action === 'no_errors' || d.action === 'choose_concept') clearFigure(); else if (d.figure) setFigure(d.figure);
            if (Array.isArray(d.materials)) renderMaterials(d.materials);
            if (d.overcome || d.action === 'no_errors' || d.action === 'choose_concept') renderMaterials([]);
            appendVisuals(d.visuals);
            // Abertura (sem o aluno ter escrito nada): a pergunta fica no quadro, o chat continua vazio
            let toNote = !!body.opening && !d.overcome && d.action !== 'no_errors' && d.action !== 'choose_concept' && !!document.getElementById('tutor-ia-note');
            let iaWrap = null;
            if (toNote) { if (!showNote(d.response || '', false)) toNote = false; }
            if (!toNote) iaWrap = appendMessage('ia', d.response || '');
            if (!d.overcome && !conceptExplainedFor && !toNote) maybeExplainConcept();
            if (d.etapa) renderSteps(d.etapa);
            if (d.data_notice && !window.__tiaNoticeShown) { window.__tiaNoticeShown = true; appendNotice(d.data_notice, 'warning'); } // provedor de IA externo (LGPD)
            if (d.overcome) appendOvercome(d.concept && d.concept.label);
            if (d.suggest_retry) appendRetryCta(d.retry_game_name, d.retry_operator, d.retry_game_difficulty);
            if (Array.isArray(d.pending)) renderErrors({ concepts: d.pending, overcome_total: lastOvercomeTotal });
            else refreshErrors();
            if (d.action === 'no_errors' || d.action === 'choose_concept') currentConcept = null;
            // Modo voz: quem fala, ou ligou o modo voz, ouve a resposta; os outros leem (e podem ouvir pelo ícone)
            if ((viaVoice || autoSpeak || voiceConv) && d.response) speak(d.response, iaWrap ? iaWrap.querySelector('.tia-listen') : (document.querySelector('#tutor-ia-note .tia-listen')));
        }).catch(err => {
            setSending(false);
            appendNotice('Erro de rede: ' + err.message, 'danger');
        });
    }

    /** config: {apiBase, role, userId?, embedContainerId?, gameUrl?, initialQuestion?, initialGameResultId?} */
    window.initTutorIaChat = function (config) {
        cfg = Object.assign({ role: 'student' }, config);
        if (!cfg.userId) {
            try { cfg.userId = JSON.parse(localStorage.getItem('user_data') || '{}').user_id || 0; } catch (e) { cfg.userId = 0; }
        }
        if (!cfg.apiBase) return;
        if (cfg.embedContainerId) injectEmbedded(cfg.embedContainerId); else injectMarkup();
    };

    /** Abre o painel flutuante (modo antigo). */
    window.tutorIaOpen = function () {
        if (!cfg) return;
        togglePanel(true);
        const i = document.getElementById('tutor-ia-input');
        if (i) i.focus();
    };

    /** Envia uma pergunta pronta ao tutor. opts: {newSession?, gameResultId?, notice?} */
    window.tutorIaAsk = function (question, opts) {
        if (!cfg || !question || sending) return false;
        const o = opts || {};
        const input = document.getElementById('tutor-ia-input');
        if (!input) return false;
        if (o.newSession) { clearSession(); currentConcept = null; document.getElementById('tutor-ia-messages').innerHTML = ''; }
        pendingGameResultId = o.gameResultId || (o.newSession ? null : pendingGameResultId);
        if (o.notice) appendNotice(o.notice, 'info');
        input.value = String(question).slice(0, 600);
        voiceTurn = false;
        sendMessage();
        return true;
    };

    /** Sessão nova escopada a um exercício errado específico (o conceito vem do erro dessa jogada). */
    window.tutorIaAskAboutExercise = function (gameResultId) {
        if (!cfg) return;
        clearSession();
        currentConcept = null;
        pendingGameResultId = gameResultId;
        const m = document.getElementById('tutor-ia-messages');
        if (m) m.innerHTML = '';
        togglePanel(true);
    };
})();
