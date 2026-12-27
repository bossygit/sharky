@extends('catalog::layouts.app')

@section('title', config('app.name').' — Parapharmacie et cosmétique à Brazzaville')
@section('meta_description', 'Découvrez plus de 700 produits de parapharmacie, cosmétique et soin disponibles à Brazzaville. Livraison rapide. Paiement Airtel Money, MTN MoMo ou à la livraison.')

@section('content')
    @php
        $whatsAppOn = (bool) config('commerce.whatsapp.enabled');
        // Familles mises en avant dans le bandeau d'accueil.
        $topAisles = $categories->take(8);
        // Exemple de message : un vrai produit de la sélection, avec son prix du jour.
        $sampleable = function ($p) {
            $v = $p->variants->firstWhere('is_default', true) ?? $p->variants->first();

            return $v !== null && $v->price_minor > 0 && $v->isOrderable();
        };
        $sample = $featured->first($sampleable) ?? $latest->first($sampleable);
        $sampleVariant = $sample ? ($sample->variants->firstWhere('is_default', true) ?? $sample->variants->first()) : null;
    @endphp

    <section class="hero">
        <div class="container">
            <div>
                <p class="eyebrow">Parapharmacie · Cosmétique · Brazzaville</p>
                @if ($whatsAppOn)
                    <h1>Vos soins du quotidien, commandés <em>en un message</em>.</h1>
                    <p class="hero-lead">Plus de 700 produits de soin, de beauté et d'hygiène. Choisissez, envoyez votre commande sur WhatsApp&nbsp;: nous confirmons avec vous et livrons à Brazzaville.</p>
                @else
                    <h1>Vos soins du quotidien, <em>livrés à Brazzaville</em>.</h1>
                    <p class="hero-lead">Plus de 700 produits de soin, de beauté et d'hygiène. Paiement Airtel Money, MTN MoMo ou à la livraison.</p>
                @endif
                @if ($topAisles->isNotEmpty())
                    <ul class="chips" aria-label="Nos rayons">
                        @foreach ($topAisles as $c)
                            <li><a href="/product/{{ $c->slug }}">{{ $c->name }}</a></li>
                        @endforeach
                        <li><a href="#rayons">Tous les rayons</a></li>
                    </ul>
                @endif
            </div>

            @if ($whatsAppOn)
                @inject('whatsAppContact', \App\Modules\Commerce\Application\WhatsAppOrderMessage::class)
                <figure class="chat" aria-label="Exemple de commande sur WhatsApp">
                    <div class="chat-head">
                        <span class="chat-avatar" aria-hidden="true">n</span>
                        <div>
                            <strong>nasande.cg</strong>
                            <small>WhatsApp · {{ $whatsAppContact->displayNumber() }}</small>
                        </div>
                    </div>
                    <p class="bubble out">
                        <span class="chat-line">Bonjour nasande.cg, je souhaite passer cette commande&nbsp;:</span>
                        @if ($sample)
                            <span class="chat-line">– {{ $sample->title }} × 1&nbsp;: {{ $sample->formattedPrice() }}{{ $sampleVariant?->isOnOrder() ? ' (sur commande)' : '' }}</span>
                        @endif
                        <span class="chat-line field">Mon nom&nbsp;:</span>
                        <span class="chat-line field">Quartier et adresse de livraison&nbsp;:</span>
                        <svg class="chat-ticks" aria-hidden="true" viewBox="0 0 18 10" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="m1 5.5 3 3L11 1.5"/><path d="m7.5 8.5L14.5 1.5"/></svg>
                    </p>
                    <div class="chat-reply">
                        <span class="chat-typing" aria-hidden="true"><i></i><i></i><i></i></span>
                        <p class="bubble in">Bien reçu&nbsp;! Nous vérifions la disponibilité, puis nous convenons avec vous de la livraison et du paiement.</p>
                    </div>
                    <figcaption>Sur chaque fiche, le bouton WhatsApp prépare ce message pour vous&nbsp;: il ne reste qu'à l'envoyer.</figcaption>
                </figure>
                {{-- Joue la conversation une seule fois, quand elle devient visible. Sans JS, ou si le
                     visiteur a réduit les animations, elle reste affichée en entier. --}}
                <script>
                    (function () {
                        var chat = document.querySelector('.hero .chat');
                        if (!chat || !('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
                        chat.classList.add('is-waiting');
                        new IntersectionObserver(function (entries, observer) {
                            if (!entries.some(function (e) { return e.isIntersecting; })) return;
                            observer.disconnect();
                            chat.classList.replace('is-waiting', 'is-playing');
                        }, { threshold: .5 }).observe(chat.querySelector('.bubble.out'));
                    })();
                </script>
            @endif
        </div>
    </section>

    @if ($featured->isNotEmpty())
        <section class="container section" aria-labelledby="titre-selection">
            <div class="section-head">
                <h2 id="titre-selection">Notre sélection</h2>
            </div>
            <div class="product-grid">
                @foreach ($featured as $product)
                    @include('catalog::partials.product-card', ['product' => $product])
                @endforeach
            </div>
        </section>
    @endif

    @if ($categories->isNotEmpty())
        <section class="container section" id="rayons" aria-labelledby="titre-rayons">
            <div class="section-head">
                <h2 id="titre-rayons">Nos rayons</h2>
            </div>
            <div class="aisles">
                @foreach ($categories as $family)
                    <div class="aisle-group">
                        <h3><a href="/product/{{ $family->slug }}">{{ $family->name }}</a></h3>
                        @if ($family->children->isNotEmpty())
                            <ul>
                                @foreach ($family->children as $c)
                                    <li><a href="/product/{{ $c->slug }}">{{ $c->name }}</a></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if ($latest->isNotEmpty())
        <section class="container section" aria-labelledby="titre-nouveautes">
            <div class="section-head">
                <h2 id="titre-nouveautes">Nouveautés</h2>
            </div>
            <div class="product-grid">
                @foreach ($latest as $product)
                    @include('catalog::partials.product-card', ['product' => $product])
                @endforeach
            </div>
        </section>
    @endif

    @if ($brands->isNotEmpty())
        <section class="container section" aria-labelledby="titre-marques">
            <div class="section-head">
                <h2 id="titre-marques">Marques</h2>
            </div>
            <ul class="brand-list">
                @foreach ($brands as $brand)
                    <li><a href="/brand/{{ $brand->slug }}">{{ $brand->name }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection

@push('jsonld')
    @php
        $orgJsonld = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => config('app.name'),
            'url' => url('/'),
            'logo' => url('/favicon.svg'),
            'address' => [
                '@type' => 'PostalAddress',
                'addressLocality' => 'Brazzaville',
                'addressCountry' => 'CG',
            ],
            'areaServed' => ['@type' => 'City', 'name' => 'Brazzaville'],
        ];
        $websiteJsonld = [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => config('app.name'),
            'url' => url('/'),
            'inLanguage' => 'fr-CG',
        ];
    @endphp
    <script type="application/ld+json">
    {!! json_encode($orgJsonld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
    </script>

    <script type="application/ld+json">
    {!! json_encode($websiteJsonld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
    </script>
@endpush
