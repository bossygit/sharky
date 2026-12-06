@php($whatsAppOn = (bool) config('commerce.whatsapp.enabled'))
@if ($whatsAppOn)
    @inject('whatsAppContact', \App\Modules\Commerce\Application\WhatsAppOrderMessage::class)
    <div class="topbar">
        <div class="container">
            <p class="topbar-note">Commande sur WhatsApp · Livraison à Brazzaville</p>
            <p>
                Une question ?
                <a href="{{ $whatsAppContact->contactUrl() }}" target="_blank" rel="noopener nofollow"
                   data-ga-event="whatsapp_contact" data-ga-params="{{ json_encode(['emplacement' => 'bandeau']) }}">
                    WhatsApp {{ $whatsAppContact->displayNumber() }}
                </a>
            </p>
        </div>
    </div>
@endif
<header class="site-header" role="banner">
    <div class="container bar">
        <a href="{{ route('home') }}" class="brand" aria-label="Accueil {{ config('app.name') }}">nasande<span>.cg</span></a>

        <div class="search-wrap" role="search">
            <form method="GET" action="{{ route('search') }}">
                <label for="header-search" class="sr-only">Rechercher</label>
                <input id="header-search" name="q" type="search" placeholder="Un produit, une marque, un soin…" autocomplete="off"
                       hx-get="{{ route('search.suggest') }}"
                       hx-trigger="keyup[this.value.trim().length>=2] changed delay:150ms, keyup[this.value.trim().length<2] delay:150ms, search"
                       hx-target="#search-suggest"
                       hx-swap="innerHTML">
            </form>
            <div id="search-suggest" aria-live="polite"></div>
        </div>

        <nav aria-label="Navigation principale">
            @php($cartCount = app(\App\Modules\Commerce\Application\CartService::class)->count())
            <a href="{{ route('cart.show') }}" class="cart-link">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 13H7L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
                Panier
                @if ($cartCount > 0)
                    <span class="cart-count">{{ $cartCount }}<span class="sr-only"> article{{ $cartCount > 1 ? 's' : '' }}</span></span>
                @endif
            </a>
        </nav>
    </div>
</header>
