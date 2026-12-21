/*
 * Fiche produit : « Ajouter au panier » envoie le produit en arrière-plan, sans quitter la page.
 * Pendant l'envoi, la photo du produit vole jusqu'au panier de l'en-tête ; à l'arrivée le panier rebondit,
 * son compteur prend la valeur renvoyée par le serveur et le bouton confirme l'ajout.
 * « Réduire les animations » : même ajout, sans le vol. Sans JavaScript : envoi classique vers la page panier.
 * Le bouton « Commander sur WhatsApp » (formaction) n'est pas concerné.
 */
(function () {
    'use strict';

    if (!window.fetch) return;

    var DURATION = 750;
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var canAnimate = !reduceMotion && !!Element.prototype.animate;

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.classList || !form.classList.contains('buy-form')) return;
        var submitter = e.submitter;
        if (submitter && submitter.hasAttribute('formaction')) return;

        var cart = document.querySelector('.cart-link');
        if (!cart) return;

        e.preventDefault();
        // L'ajout est en cours : un second clic ne le relance pas.
        if (form.dataset.adding) return;
        form.dataset.adding = '1';
        var button = submitter || form.querySelector('button[type="submit"]:not([formaction])');
        if (button) button.setAttribute('aria-busy', 'true');

        var request = fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                return { ok: res.ok, status: res.status, data: data };
            });
        });

        var flight = canAnimate ? fly(cart, button) : Promise.resolve();

        Promise.all([request, flight]).then(function (results) {
            var result = results[0];
            finish(form, button);
            if (result.ok) {
                setCount(result.data.count);
                bump(cart);
                confirm(button);
            } else if (result.status === 419) {
                // Session expirée : l'envoi classique recharge le jeton et affiche le panier.
                form.submit();
            } else {
                notify(result.data.message || 'Le produit n\'a pas pu être ajouté au panier.', true);
            }
        }, function () {
            // Réseau coupé : envoi classique du formulaire, comme sans JavaScript.
            finish(form, button);
            form.submit();
        });
    });

    function finish(form, button) {
        delete form.dataset.adding;
        if (button) button.removeAttribute('aria-busy');
    }

    function setCount(count) {
        if (window.NasandeCart) window.NasandeCart.setCount(Number(count) || 0);
    }

    function notify(message, isError) {
        if (window.NasandeCart) window.NasandeCart.toast(message, isError);
        else window.alert(message);
    }

    // Le bouton dit « Ajouté au panier ✓ » un instant, puis reprend son texte.
    function confirm(button) {
        if (!button) return;
        if (!button.dataset.label) button.dataset.label = button.innerHTML;
        button.innerHTML = 'Ajouté au panier <span aria-hidden="true">✓</span>';
        button.classList.add('is-added');
        clearTimeout(button._addedTimer);
        button._addedTimer = setTimeout(function () {
            button.innerHTML = button.dataset.label;
            button.classList.remove('is-added');
        }, 1800);
    }

    function fly(cart, button) {
        var source = document.querySelector('.product-gallery .gallery-main img');
        var form = document.querySelector('.buy-form');
        var start = (source || form).getBoundingClientRect();
        // Photo hors de l'écran (bouton fixe sur mobile, page défilée) : le vol part du bouton.
        if (button && (start.bottom <= 0 || start.top >= window.innerHeight)) {
            var from = button.getBoundingClientRect();
            start = { left: from.left + from.width / 2 - 45, top: from.top - 45, width: 90, height: 90 };
        }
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

        return new Promise(function (resolve) {
            setTimeout(function () {
                flyer.outer.remove();
                resolve();
            }, DURATION);
        });
    }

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

    function bump(cart) {
        if (!canAnimate) return;
        cart.animate(
            [
                { transform: 'scale(1)' },
                { transform: 'scale(1.22) rotate(-6deg)' },
                { transform: 'scale(.94) rotate(3deg)' },
                { transform: 'scale(1)' }
            ],
            { duration: 420, easing: 'ease-out' }
        );
        var badge = cart.querySelector('.cart-count');
        if (badge) {
            badge.animate(
                [
                    { transform: 'scale(.4)', backgroundColor: 'var(--ink, #0E3B3D)', color: '#fff' },
                    { transform: 'scale(1.35)', offset: 0.5 },
                    { transform: 'scale(1)' }
                ],
                { duration: 420, easing: 'cubic-bezier(.3, 1.6, .5, 1)' }
            );
        }
    }
})();
