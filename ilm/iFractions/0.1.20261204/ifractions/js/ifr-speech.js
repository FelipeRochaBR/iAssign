/**
 * Voz do navegador (síntese de fala) — auxiliar compartilhado por todos os «modos de voz»:
 * Tutor IA (ouvir resposta, Modo voz das figuras) e dashboards (Ouvir resumo, Modo voz da próxima atividade).
 *
 * Corrige os motivos mais comuns de o navegador ficar mudo:
 *   1. cancel() seguido logo de speak() faz o Chrome descartar a fala → espera um instante antes de falar;
 *   2. a fala é coletada pelo «lixo» do JavaScript e para no meio → mantém referência às falas em curso;
 *   3. a lista de vozes chega depois (voiceschanged) → escolhe a voz certa quando ela existir;
 *   4. o Chrome interrompe falas longas (~15 s) e pode ficar em «pausa» → texto em frases curtas, resume() e
 *      pausa/continua periódico;
 *   5. se nada começou a falar, tenta de novo uma vez, sem escolher voz (voz padrão do sistema).
 *
 * IfrSpeech.say(texto, { lang: 'pt-BR', rate: 0.95, onstart, onend, onerror }) → true se o navegador sabe falar
 * IfrSpeech.stop()   · IfrSpeech.supported   · IfrSpeech.speaking()
 */
(function () {
    'use strict';
    var supported = 'speechSynthesis' in window && 'SpeechSynthesisUtterance' in window;
    var synth = supported ? window.speechSynthesis : null;
    var voices = [];
    var keep = [];          // referências às falas em curso (evita a coleta de lixo)
    var gen = 0;            // «geração»: uma nova fala invalida a anterior
    var keepAlive = null;

    function loadVoices() { try { voices = synth.getVoices() || []; } catch (e) { voices = []; } }
    if (supported) {
        loadVoices();
        if (synth.addEventListener) synth.addEventListener('voiceschanged', loadVoices);
        else synth.onvoiceschanged = loadVoices;
    }

    function pick(tag) {
        if (!voices.length) loadVoices();
        var t = String(tag || 'pt-BR').toLowerCase(), base = t.split('-')[0];
        var exact = voices.filter(function (v) { return v.lang && v.lang.toLowerCase().replace('_', '-') === t; });
        var near = voices.filter(function (v) { return v.lang && v.lang.toLowerCase().indexOf(base) === 0; });
        var pool = exact.length ? exact : near;
        return pool.filter(function (v) { return v.localService; })[0] || pool[0] || null; // voz local = mais estável
    }

    function chunks(text) {
        var clean = String(text || '').replace(/[*_#`>~«»]+/g, ' ').replace(/\s+/g, ' ').trim();
        if (!clean) return [];
        var parts = clean.match(/[^.!?;:]+[.!?;:]*/g) || [clean];
        var out = [];
        parts.forEach(function (p) {
            p = p.trim();
            while (p.length > 180) { // frases enormes: corta em vírgula/espaço
                var cut = p.lastIndexOf(', ', 180); if (cut < 60) cut = p.lastIndexOf(' ', 180); if (cut < 60) cut = 180;
                out.push(p.slice(0, cut + 1).trim()); p = p.slice(cut + 1).trim();
            }
            if (p) out.push(p);
        });
        return out;
    }

    function clearKeepAlive() { if (keepAlive) { clearInterval(keepAlive); keepAlive = null; } }

    function stop() {
        gen++; keep = []; clearKeepAlive();
        if (supported) { try { synth.cancel(); } catch (e) { /* ignora */ } }
    }

    function say(text, opts) {
        if (!supported) return false;
        opts = opts || {};
        var list = chunks(text);
        if (!list.length) return false;
        stop();
        var my = gen;
        var tag = opts.lang || 'pt-BR';
        var started = false, finished = false;

        function finish(err) {
            if (finished || my !== gen) return;
            finished = true; clearKeepAlive(); keep = [];
            if (err && opts.onerror) opts.onerror(err); else if (opts.onend) opts.onend();
        }

        function speakAll(useVoice) {
            keep = list.map(function (chunk, i) {
                var u = new SpeechSynthesisUtterance(chunk);
                u.lang = tag; u.rate = opts.rate || 0.95; u.pitch = 1; u.volume = 1;
                var v = useVoice ? pick(tag) : null; if (v) u.voice = v;
                if (i === 0) u.onstart = function () { if (my !== gen) return; started = true; if (opts.onstart) opts.onstart(); };
                u.onend = function () { if (i === list.length - 1) finish(); };
                u.onerror = function (e) {
                    if (my !== gen) return;
                    if (e && (e.error === 'interrupted' || e.error === 'canceled')) return;
                    if (!started && useVoice) return; // a nova tentativa (sem voz escolhida) cuida disso
                    finish(e && e.error || 'erro');
                };
                return u;
            });
            keep.forEach(function (u) { synth.speak(u); });
        }

        // espera um instante depois do cancel(): o Chrome descarta falas pedidas na mesma hora
        setTimeout(function () {
            if (my !== gen) return;
            try { if (synth.paused) synth.resume(); } catch (e) { /* ignora */ }
            speakAll(true);
            // se nada começou, tenta de novo com a voz padrão do sistema
            setTimeout(function () {
                if (my !== gen || started || finished) return;
                try { synth.cancel(); } catch (e) { /* ignora */ }
                setTimeout(function () { if (my === gen && !started && !finished) speakAll(false); }, 80);
            }, 1200);
            // falas longas: o Chrome para depois de ~15 s; pausar e continuar de tempos em tempos evita isso
            clearKeepAlive();
            keepAlive = setInterval(function () {
                if (my !== gen) { clearKeepAlive(); return; }
                if (synth.speaking && !synth.paused) { synth.pause(); synth.resume(); }
            }, 10000);
        }, 120);
        return true;
    }

    window.IfrSpeech = { supported: supported, say: say, stop: stop, speaking: function () { return supported && (synth.speaking || synth.pending); } };
    window.addEventListener('beforeunload', stop);
})();
