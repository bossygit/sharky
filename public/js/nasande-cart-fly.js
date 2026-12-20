/*
 * Fiche produit : « Ajouter au panier » fait voler la photo du produit jusqu'au panier de l'en-tête,
 * le panier rebondit et son compteur augmente, puis le formulaire part comme avant (redirection vers le panier).
 * Sans JavaScript, sans Web Animations ou avec « réduire les animations » : envoi immédiat, sans effet.
 * Le bouton « Commander sur WhatsApp » (formaction) n'est pas concerné.
 */
(function () {
    'use strict';

    var DURATION = 750;

    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduceMotion || !Element.prototype.animate) return;

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.classList || !form.classList.contains('buy-form')) return;
        var submitter = e.submitter;
        if (submitter && submitter.hasAttribute('formaction')) return;

        var cart = document.querySelector('.cart-link');
        if (!cart) return;

        e.preventDefault();
        // Le formulaire est déjà en route : un second clic ne relance ni l'animation ni l'envoi.
        if (form.dataset.flying) return;
        form.dataset.flying = '1';
        if (submitter) submitter.setAttribute('aria-busy', 'true');

        var quantity = form.elements.quantity ? parseInt(form.elements.quantity.value, 10) || 1 : 1;
        var source = document.querySelector('.product-gallery .gallery-main img');
        var start = (source || submitter || form).getBoundingClientRect();
        var icon = cart.querySelector('svg') || cart;
        var end = icon.getBoundingClientRect();

        var flyer = buildFlyer(source, start);
        document.body.appendChild(flyer.outer);

        var dx = end.left + end.width / 2 - (start.left + start.width / 2);
        var dy = end.top + end.height / 2 - (start.top + start.height / 2);
        var endScale = Math.max(0.04, Math.min(26 / start.width, 1));
        var midScale = Math.max(endScale, Math.min(90 / start.width, 1));

        // Trajectoire en courbe : trois calques animés séparément. L'horizontale démarre doucement puis accélère,
        // la verticale part vite puis ralentit : la photo s'élève d'abord, puis file vers le panier.
        flyer.outer.animate(
            [{ transform: 'translateX(0)' }, { transform: 'translateX(' + dx + 'px)' }],
            { duration: DURATION, easing: 'cubic-bezier(.6, 0, .9, .55)', fill: 'forwards' }
        );
        flyer.middle.animate(
            [{ transform: 'translateY(0)' }, { transform: 'translateY(' + dy + 'px)' }],
            { duration: DURATION, easing: 'cubic-bezier(.2, .6, .35, 1)', fill: 'forwards' }
        );
        // La photo se soulève, rétrécit vite en pastille, puis disparaît dans le panier.
        flyer.inner.animate(
            [
                { transform: 'scale(1) rotate(0deg)', opacity: 1, borderRadius: '12px', easing: 'ease-out' },
                { transform: 'scale(1.06) rotate(-4deg)', opacity: 1, borderRadius: '14px', offset: 0.12, easing: 'cubic-bezier(.3, 0, .2, 1)' },
                { transform: 'scale(' + midScale + ') rotate(8deg)', opacity: 1, borderRadius: '50%', offset: 0.55, easing: 'ease-in' },
                { transform: 'scale(' + endScale + ') rotate(18deg)', opacity: 0.4, borderRadius: '50%' }
            ],
            { duration: DURATION, fill: 'forwards' }
        );

        var landed = false;
        function land() {
            if (landed) return;
            landed = true;
            flyer.outer.remove();
            bumpCart(cart, quantity);
            // Laisser voir le rebond et le nouveau compteur avant de partir vers la page panier.
            setTimeout(function () { form.submit(); }, 380);
        }
        setTimeout(land, DURATION);
    });

    function buildFlyer(source, rect) {
        var outer = document.createElement('div');
        outer.setAttribute('aria-hidden', 'true');
        outer.style.cssText = 'position:fixed;z-index:1000;pointer-events:none;left:' + rect.left + 'px;top:' + rect.top + 'px;width:' + rect.width + 'px;height:' + rect.height + 'px;';

        var middle = document.createElement('div');
        middle.style.cssText = 'width:100%;height:100%;';
        outer.appendChild(middle);

        var inner;
        if (source) {
            inner = document.createElement('img');
            inner.src = source.currentSrc || source.src;
            inner.alt = '';
            inner.style.cssText = 'width:100%;height:100%;object-fit:contain;background:#fff;';
        } else {
            // Pas de photo : une pastille aux couleurs de la boutique.
            inner = document.createElement('div');
            inner.style.cssText = 'width:100%;height:100%;background:var(--aqua, #85CED1);';
        }
        inner.style.cssText += 'display:block;border-radius:12px;box-shadow:0 12px 30px rgba(14,59,61,.28);transform-origin:center;will-change:transform,opacity;';
        middle.appendChild(inner);
        return { outer: outer, middle: middle, inner: inner };
    }

    function bumpCart(cart, quantity) {
        var badge = cart.querySelector('.cart-count');
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'cart-count';
            cart.appendChild(badge);
        }
        var current = parseInt(badge.textContent, 10) || 0;
        var total = current + quantity;
        badge.textContent = String(total);
        var sr = document.createElement('span');
        sr.className = 'sr-only';
        sr.textContent = ' article' + (total > 1 ? 's' : '');
        badge.appendChild(sr);

        cart.animate(
            [
                { transform: 'scale(1)' },
                { transform: 'scale(1.22) rotate(-6deg)' },
                { transform: 'scale(.94) rotate(3deg)' },
                { transform: 'scale(1)' }
            ],
            { duration: 420, easing: 'ease-out' }
        );
        badge.animate(
            [
                { transform: 'scale(.4)', backgroundColor: 'var(--ink, #0E3B3D)', color: '#fff' },
                { transform: 'scale(1.35)', offset: 0.5 },
                { transform: 'scale(1)' }
            ],
            { duration: 420, easing: 'cubic-bezier(.3, 1.6, .5, 1)' }
        );
    }

    // Retour arrière depuis le panier (cache du navigateur) : le formulaire redevient utilisable.
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        document.querySelectorAll('.buy-form[data-flying]').forEach(function (form) {
            delete form.dataset.flying;
            var busy = form.querySelector('[aria-busy]');
            if (busy) busy.removeAttribute('aria-busy');
        });
    });
})();
