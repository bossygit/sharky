@extends('catalog::layouts.app')

@section('title', config('app.name').' — Parapharmacie et cosmétique à Brazzaville')
@section('meta_description', 'Découvrez plus de 700 produits de parapharmacie, cosmétique et soin disponibles à Brazzaville. Livraison rapide. Paiement Airtel Money, MTN MoMo ou à la livraison.')

@section('content')
    @php
        $whatsAppOn = (bool) config('commerce.whatsapp.enabled');
        // Rayons mis en avant dans le bandeau d'accueil (affichés seulement s'ils existent).
        $topAisles = $categories->whereIn('name', ['Visage', 'Cheveux', 'Peau', 'Bébé', 'Hygiène', 'Protection soleil', 'Déodorants et Parfums']);
        // Index des rayons par lettre (accents ignorés : « Écran » sous E).
        $aisleGroups = $categories->groupBy(fn ($c) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(\Illuminate\Support\Str::ascii($c->name), 0, 1)));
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
                    <ul class="chips" aria-label="Rayons les plus demandés">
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
                        Bonjour nasande.cg, je souhaite passer cette commande&nbsp;:<br>
                        @if ($sample)
                            – {{ $sample->title }} × 1&nbsp;: {{ $sample->formattedPrice() }}{{ $sampleVariant?->isOnOrder() ? ' (sur commande)' : '' }}<br>
                        @endif
                        <span class="field">Mon nom&nbsp;:</span><br>
                        <span class="field">Quartier et adresse de livraison&nbsp;:</span>
                    </p>
                    <p class="bubble in">Bien reçu&nbsp;! Nous vérifions la disponibilité, puis nous convenons avec vous de la livraison et du paiement.</p>
                    <figcaption>Sur chaque fiche, le bouton WhatsApp prépare ce message pour vous&nbsp;: il ne reste qu'à l'envoyer.</figcaption>
                </figure>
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
                <h2 id="titre-rayons">Tous les rayons</h2>
                <p>{{ $categories->count() }} rayons, de A à Z</p>
            </div>
            <div class="aisles">
                @foreach ($aisleGroups as $letter => $group)
                    <div class="aisle-group">
                        <p class="aisle-letter" aria-hidden="true">{{ $letter }}</p>
                        <ul>
                            @foreach ($group as $c)
                                <li><a href="/product/{{ $c->slug }}">{{ $c->name }}</a></li>
                            @endforeach
                        </ul>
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
