/**
 * Tutor Socrático (Neo4j) — widget leve para o caminho pedagógico adicional
 * (Neo4j + LLPhant), em paralelo ao Tutor IA em Python (js/tutor-ia-chat.js,
 * que continua intocado). Reaproveita as classes .chat-container/.chat-messages
 * /.chat-message já usadas lá para consistência visual.
 *
 * Diferente do Tutor IA em Python: aqui não há sessão/histórico persistido
 * (LLPhant é stateless por chamada) — cada pergunta já vem com o contexto
 * cognitivo completo recuperado do Neo4j na hora.
 */
(function () {
    'use strict';

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    function appendMessage(listEl, role, text) {
        const wrap = document.createElement('div');
        wrap.className = 'chat-message ' + (role === 'ia' ? 'ia' : 'student');
        wrap.innerHTML =
            '<div class="message-sender">' + (role === 'ia' ? 'Tutor (Neo4j)' : 'Você') + '</div>' +
            '<div class="message-text">' + escapeHtml(text) + '</div>';
        listEl.appendChild(wrap);
        listEl.scrollTop = listEl.scrollHeight;
    }

    /** @param {string} containerId @param {{apiBase: string}} config */
    window.initNeo4jTutor = function (containerId, config) {
        const host = document.getElementById(containerId);
        if (!host) return;
        const apiBase = config.apiBase.replace(/\/$/, '');

        host.innerHTML =
            '<div class="chat-container" style="height:50vh">' +
                '<div id="neo4j-tutor-messages" class="chat-messages"></div>' +
                '<div id="neo4j-tutor-processing" class="tutor-ia-processing" style="display:none">Consultando o grafo de conhecimento...</div>' +
                '<div class="chat-input-area">' +
                    '<textarea id="neo4j-tutor-input" placeholder="Digite sua pergunta..." rows="2"></textarea>' +
                    '<button type="button" id="neo4j-tutor-send" class="btn btn-primary btn-block" style="margin-top:8px">Enviar</button>' +
                '</div>' +
            '</div>';

        const messagesEl = document.getElementById('neo4j-tutor-messages');
        const inputEl = document.getElementById('neo4j-tutor-input');
        const sendBtn = document.getElementById('neo4j-tutor-send');
        const processingEl = document.getElementById('neo4j-tutor-processing');

        function send() {
            const question = inputEl.value.trim();
            if (!question) return;
            appendMessage(messagesEl, 'student', question);
            inputEl.value = '';
            sendBtn.disabled = true;
            inputEl.disabled = true;
            processingEl.style.display = 'block';

            fetch(apiBase + '/chat', {
                method: 'POST',
                credentials: 'include',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ question: question }),
            })
                .then(r => r.json())
                .then(resp => {
                    sendBtn.disabled = false;
                    inputEl.disabled = false;
                    processingEl.style.display = 'none';
                    if (!resp.success) {
                        appendMessage(messagesEl, 'ia', resp.message || 'Erro ao gerar resposta.');
                        return;
                    }
                    appendMessage(messagesEl, 'ia', (resp.data && resp.data.response) || '');
                })
                .catch(err => {
                    sendBtn.disabled = false;
                    inputEl.disabled = false;
                    processingEl.style.display = 'none';
                    appendMessage(messagesEl, 'ia', 'Erro de rede: ' + err.message);
                });
        }

        sendBtn.addEventListener('click', send);
        inputEl.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); }
        });
    };
})();
