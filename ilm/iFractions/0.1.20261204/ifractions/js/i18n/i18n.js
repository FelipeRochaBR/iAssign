/**
 * iFrações – Motor de internacionalização (i18n)
 * LInE - Free Education, Private Data
 *
 * Uso nos templates HTML:
 *   Texto:        <span data-i18n="nav.play">Jogar</span>
 *   Placeholder:  <input data-i18n-ph="login.user_ph" ...>
 *   Title/tip:    <button data-i18n-title="nav.logout" ...>
 *   Value:        <button data-i18n-val="login.btn" ...>
 */

(function() {

  // ── helpers ──────────────────────────────────────────────────────────────────
  function normalizeLang(lang) {
    const value = String(lang || '').trim().toLowerCase().replace('-', '_');
    const map = {
      pt: 'pt', pt_br: 'pt', pt_pt: 'pt',
      en: 'en', en_us: 'en',
      fr: 'fr', fr_fr: 'fr',
      es: 'es', es_es: 'es', es_pe: 'es',
      it: 'it', it_it: 'it'
    };
    return map[value] || (value ? value.slice(0, 2) : 'pt');
  }

  function getLang() {
    let saved = null;
    try {
      saved = localStorage.getItem('lang') || localStorage.getItem('langCode');
    } catch (_) {}
    return normalizeLang(saved || getCookie('lang') || navigator.language || 'pt');
  }

  function getCookie(name) {
    const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    return m ? decodeURIComponent(m[1]) : null;
  }

  function t(key) {
    const lang = getLang();
    const dict = (window.I18N || {})[lang] || (window.I18N || {})['pt'] || {};
    return Object.prototype.hasOwnProperty.call(dict, key) ? dict[key] : key;
  }

  // ── aplicar traduções ─────────────────────────────────────────────────────────
  function applyAll() {
    document.querySelectorAll('[data-i18n]').forEach(el => {
      el.textContent = t(el.dataset.i18n);
    });
    document.querySelectorAll('[data-i18n-html]').forEach(el => {
      el.innerHTML = t(el.dataset.i18nHtml);
    });
    document.querySelectorAll('[data-i18n-ph]').forEach(el => {
      el.setAttribute('placeholder', t(el.dataset.i18nPh));
    });
    document.querySelectorAll('[data-i18n-title]').forEach(el => {
      el.setAttribute('title', t(el.dataset.i18nTitle));
    });
    document.querySelectorAll('[data-i18n-val]').forEach(el => {
      el.value = t(el.dataset.i18nVal);
    });
    document.querySelectorAll('[data-i18n-alt]').forEach(el => {
      el.setAttribute('alt', t(el.dataset.i18nAlt));
    });
    document.querySelectorAll('[data-i18n-doc-title]').forEach(el => {
      document.title = t(el.dataset.i18nDocTitle);
    });
    const lang = getLang();
    document.documentElement.lang = ({
      pt: 'pt-BR', en: 'en', fr: 'fr', es: 'es', it: 'it'
    })[lang] || 'pt-BR';
  }

  // ── API pública ───────────────────────────────────────────────────────────────
  window.i18n = {
    t,
    getLang,
    setLang: function(lang) {
      const normalized = normalizeLang(lang);
      const mapping = { pt: 'pt_BR', en: 'en_US', fr: 'fr_FR', es: 'es_ES', it: 'it_IT' };
      try {
        localStorage.setItem('lang', normalized);
        localStorage.setItem('langCode', mapping[normalized] || 'pt_BR');
      } catch (_) {}
      document.cookie = 'lang=' + normalized + '; path=/; max-age=31536000; SameSite=Lax';
      applyAll();
      window.dispatchEvent(new CustomEvent('i18n:changed', {
        detail: { lang: normalized, langCode: mapping[normalized] || 'pt_BR' }
      }));
    },
    apply: applyAll,
  };

  // Auto-apply quando o DOM estiver pronto
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', applyAll);
  } else {
    applyAll();
  }

  if (typeof MutationObserver !== 'undefined') {
    // applyAll() altera o proprio DOM (textContent); por isso o observador e desligado enquanto
    // traduz, senao cada traducao disparava outra e a pagina entrava em laco infinito (travada).
    let pending = false;
    const observer = new MutationObserver(function(mutations) {
      const hasAddedElements = mutations.some(function(mutation) {
        return mutation.type === 'childList' && Array.prototype.some.call(mutation.addedNodes, function(n) { return n.nodeType === 1; });
      });
      if (!hasAddedElements || pending) return;
      pending = true;
      setTimeout(function() {
        pending = false;
        observer.disconnect();
        try { applyAll(); } finally {
          observer.observe(document.documentElement, { childList: true, subtree: true });
        }
      }, 0);
    });
    observer.observe(document.documentElement, { childList: true, subtree: true });
  }
})();
