/*
 * Panneau latéral du panier : le bouton « Panier » de l'en-tête l'ouvre à droite au lieu de changer de page.
 * Son contenu vient de /panier/panneau ; quantités et retraits s'y font sans quitter la page.
 * Expose window.NasandeCart (setCount, toast, open) pour la fiche produit (nasande-cart-fly.js).
 * Sans JavaScript, le bouton mène toujours à la page panier.
 */
(function () {
    'use strict';

    var drawer = document.getElementById('cart-drawer');
    var content = drawer ? drawer.querySelector('.drawer-content') : null;
    var panel = drawer ? drawer.querySelector('.drawer-panel') : null;
    var lastFocus = null;
    var closeTimer = null;

    function cartLink() {
        return document.querySelector('.cart-link');
    }

    function setCount(count) {
        var link = cartLink();
        if (!link) return;
        var badge = link.querySelector('.cart-count');
        if (count <= 0) {
            if (badge) badge.remove();
            return;
        }
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'cart-count';
            link.appendChild(badge);
        }
        badge.textContent = String(count);
        var sr = document.createElement('span');
        sr.className = 'sr-only';
        sr.textContent = ' article' + (count > 1 ? 's' : '');
        badge.appendChild(sr);
    }

    var toastEl = null;
    var toastTimer = null;
    function toast(message, isError) {
        if (!toastEl) {
            toastEl = document.createElement('div');
            toastEl.className = 'cart-toast';
            toastEl.setAttribute('role', 'status');
            document.body.appendChild(toastEl);
        }
        toastEl.textContent = message;
        toastEl.classList.toggle('is-error', !!isError);
        // Laisser le navigateur poser l'état de départ avant la transition.
        requestAnimationFrame(function () { toastEl.classList.add('is-visible'); });
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { toastEl.classList.remove('is-visible'); }, 3200);
    }

    function render(html, refresh) {
        // Jauge de livraison offerte : après une modification, le camion repart de sa position précédente.
        var before = refresh ? content.querySelector('.ship-progress') : null;
        content.classList.toggle('is-refresh', !!refresh);
        content.innerHTML = html;
        var after = content.querySelector('.ship-progress');
        if (before && after) after.style.setProperty('--from', before.getAttribute('data-progress') + '%');
        content.querySelectorAll('.drawer-line').forEach(function (line, i) {
            line.style.setProperty('--i', i);
        });
        var body = content.querySelector('[data-cart-count]');
        if (body) setCount(parseInt(body.getAttribute('data-cart-count'), 10) || 0);
    }

    function load(refresh) {
        if (!refresh) content.innerHTML = '<div class="drawer-loading" aria-label="Chargement du panier"><span></span></div>';
        return fetch(drawer.getAttribute('data-src'), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
            .then(function (res) {
                if (!res.ok) throw new Error(String(res.status));
                return res.text();
            })
            .then(function (html) { render(html, refresh); })
            .catch(function () {
                content.innerHTML = '<div class="drawer-empty"><p>Le panier n\'a pas pu être chargé.</p>'
                    + '<a class="btn" href="' + cartLink().getAttribute('href') + '">Ouvrir la page panier</a></div>';
            });
    }

    function open() {
        if (!drawer) return false;
        clearTimeout(closeTimer);
        lastFocus = document.activeElement;
        drawer.hidden = false;
        // Lecture forcée de la mise en page : la transition part bien de l'état fermé.
        void panel.offsetWidth;
        drawer.classList.add('is-open');
        document.documentElement.style.overflow = 'hidden';
        var link = cartLink();
        if (link) link.setAttribute('aria-expanded', 'true');
        drawer.querySelector('.drawer-close').focus({ preventScroll: true });
        load(false);
        return true;
    }

    function close() {
        if (!drawer || drawer.hidden) return;
        drawer.classList.remove('is-open');
        document.documentElement.style.overflow = '';
        var link = cartLink();
        if (link) link.setAttribute('aria-expanded', 'false');
        closeTimer = setTimeout(function () { drawer.hidden = true; }, 460);
        if (lastFocus && lastFocus.focus) lastFocus.focus({ preventScroll: true });
    }

    window.NasandeCart = { setCount: setCount, toast: toast, open: open };

    if (!drawer || !window.fetch) return;

    var link = cartLink();
    if (link) {
        link.setAttribute('aria-haspopup', 'dialog');
        link.setAttribute('aria-controls', 'cart-drawer');
        link.setAttribute('aria-expanded', 'false');
    }

    document.addEventListener('click', function (e) {
        var target = e.target.closest ? e.target.closest('.cart-link, [data-drawer-close]') : null;
        if (!target) return;
        if (target.hasAttribute('data-drawer-close')) {
            close();
            return;
        }
        // Ctrl/Cmd-clic, clic du milieu : ouvrir la page panier dans un onglet, comme un lien normal.
        if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        open();
    });

    document.addEventListener('keydown', function (e) {
        if (drawer.hidden) return;
        if (e.key === 'Escape') {
            close();
            return;
        }
        if (e.key !== 'Tab') return;
        // Le focus reste dans le panneau tant qu'il est ouvert.
        var focusables = panel.querySelectorAll('a[href], button:not([disabled]), input:not([type="hidden"])');
        if (!focusables.length) return;
        var first = focusables[0];
        var last = focusables[focusables.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    });

    // Quantité et retrait dans le panneau : envoi en arrière-plan, puis contenu rechargé.
    drawer.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.hasAttribute('data-cart-action')) return;
        e.preventDefault();
        var body = content.querySelector('.drawer-body');
        if (body) {
            if (body.classList.contains('is-busy')) return;
            body.classList.add('is-busy');
        }
        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        })
            .then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (data) {
                    if (res.ok) return load(true);
                    if (body) body.classList.remove('is-busy');
                    var error = content.querySelector('.drawer-error');
                    if (error) {
                        error.textContent = res.status === 419
                            ? 'Votre session a expiré : rechargez la page.'
                            : (data.message || 'La modification n\'a pas pu être enregistrée.');
                        error.hidden = false;
                    }
                });
            })
            .catch(function () {
                // Réseau coupé ou session expirée : envoi classique du formulaire.
                form.submit();
            });
    });

    window.addEventListener('pageshow', function (e) {
        if (e.persisted) close();
    });
})();
