/**
 * Botão de menu para janelas estreitas (< 960 px) — o menu fica numa só linha acima disso.
 * Funciona em qualquer página com <nav class="navbar"> (estudante, professor); CSS em style/IFractions.css.
 */
(function () {
    'use strict';
    function init() {
        var nav = document.querySelector('nav.navbar');
        if (!nav || nav.querySelector('.ifr-nav-toggle')) return;
        var header = nav.querySelector('.navbar-header');
        if (!header || !nav.querySelector('.navbar-nav')) return;
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'ifr-nav-toggle';
        b.setAttribute('aria-label', 'Menu'); b.setAttribute('aria-expanded', 'false');
        b.innerHTML = '<span></span><span></span><span></span>';
        header.insertBefore(b, header.firstChild);
        b.addEventListener('click', function () {
            var open = nav.classList.toggle('ifr-nav-open');
            b.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
        window.addEventListener('resize', function () {
            if (getComputedStyle(b).display === 'none' && nav.classList.contains('ifr-nav-open')) {
                nav.classList.remove('ifr-nav-open'); b.setAttribute('aria-expanded', 'false');
            }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
