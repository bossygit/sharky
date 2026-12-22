@extends('catalog::layouts.app')

@php
    /** @var \App\Modules\Catalog\Domain\Models\Product $product */
    /** @var \App\Modules\Catalog\Domain\Models\Variant|null $variant */
    $primaryImage = $product->primaryImage();
    $images = $product->images->where('is_available', true);
    $title = trim(($product->meta_title ?: $product->title).' | '.config('app.name'));
    $metaDesc = $product->meta_description ?: \Illuminate\Support\Str::limit(strip_tags((string) $product->short_description_html ?: (string) $product->description_html), 160);
    $features = $product->displayFeatures();
    $faqs = $product->displayFaqs();
@endphp

@section('title', $title)
@section('meta_description', $metaDesc)
@section('canonical', url($product->canonical_path))
@section('og_type', 'product')
@if ($variant && $variant->isOrderable())
    @section('body_class', 'has-buy-bar')
@endif
@section('og_title', $product->title)
@section('og_description', $metaDesc)
@if ($primaryImage)
    @section('og_image', $primaryImage->url)
@endif

@section('breadcrumb')
    <nav class="container breadcrumb" aria-label="Fil d'Ariane">
        <ol itemscope itemtype="https://schema.org/BreadcrumbList">
            <li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                <a itemprop="item" href="{{ route('home') }}"><span itemprop="name">Accueil</span></a>
                <meta itemprop="position" content="1">
            </li>
            @if ($firstCat = $product->categories->first())
                <li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">
                    <a itemprop="item" href="/product/{{ $firstCat->slug }}"><span itemprop="name">{{ $firstCat->name }}</span></a>
                    <meta itemprop="position" content="2">
                </li>
            @endif
            <li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem" aria-current="page">
                <span itemprop="name">{{ $product->title }}</span>
                <meta itemprop="position" content="{{ $product->categories->isNotEmpty() ? 3 : 2 }}">
            </li>
        </ol>
    </nav>
@endsection

@section('content')
    <article class="container product-detail" itemscope itemtype="https://schema.org/Product">

        <div class="product-gallery">
            @if ($primaryImage)
                <div class="gallery-main">
                <picture>
                @if ($webp = $primaryImage->webpSrcset())
                    <source type="image/webp" srcset="{{ $webp }}" sizes="{{ $primaryImage->sizes('detail') }}">
                @endif
                <img src="{{ $primaryImage->url }}"
                     srcset="{{ $primaryImage->srcset() }}"
                     sizes="{{ $primaryImage->sizes('detail') }}"
                     alt="{{ $primaryImage->alt_text ?: $product->title }}"
                     width="{{ $primaryImage->width ?: 600 }}"
                     height="{{ $primaryImage->height ?: 600 }}"
                     itemprop="image" fetchpriority="high">
                </picture>
                </div>
            @endif
            @if ($images->count() > 1)
                <div class="thumbs">
                    @foreach ($images->take(8) as $img)
                        <span class="thumb-frame"><picture>
                        @if ($webp = $img->webpSrcset())
                            <source type="image/webp" srcset="{{ $webp }}" sizes="120px">
                        @endif
                        <img src="{{ $img->url }}" srcset="{{ $img->srcset() }}" sizes="120px"
                             alt="{{ $img->alt_text ?: $product->title }}"
                             loading="lazy" decoding="async"></picture></span>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="product-meta">
            @if ($product->brand)
                <p class="brand-name" itemprop="brand" itemscope itemtype="https://schema.org/Brand">
                    <span itemprop="name">{{ $product->brand->name }}</span>
                </p>
            @endif

            <h1 itemprop="name">{{ $product->title }}</h1>

            @if ($variant && $variant->sku)
                <p class="muted sku">
                    Référence : <span itemprop="sku">{{ $variant->sku }}</span>
                </p>
            @endif

            @if ($product->short_description_html)
                <div class="short-description" itemprop="description">
                    {!! $product->short_description_html !!}
                </div>
            @endif

            @if ($variant)
                <div class="price-block" itemprop="offers" itemscope itemtype="https://schema.org/Offer">
                    <span itemprop="price" content="{{ $variant->price_minor }}">{{ $variant->formatted_price }}</span>
                    <meta itemprop="priceCurrency" content="{{ $variant->currency_code }}">
                    <meta itemprop="availability" content="https://schema.org/{{ $variant->availability() }}">
                    <meta itemprop="url" content="{{ url($product->canonical_path) }}">
                    @if ($variant->isOnOrder())
                        <span class="badge on-order">Sur commande</span>
                    @elseif ($variant->isInStock())
                        <span class="badge">En stock</span>
                    @else
                        <span class="badge out">Indisponible</span>
                    @endif
                </div>

                @if ($variant->isOnOrder())
                    {{-- Catalogue sans stock propre : la boutique fait venir le produit après la commande. --}}
                    <p class="lead-time">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                        <span>Nous le faisons venir pour vous&nbsp;: livraison sous <strong>{{ \App\Modules\Commerce\Domain\Models\CommerceSetting::onOrderDelay() }}</strong>{{ config('commerce.whatsapp.enabled') ? ', après confirmation de la disponibilité sur WhatsApp' : '' }}.</span>
                    </p>
                @endif

                @if ($variant->isOrderable())
                    <form method="POST" action="{{ route('cart.add') }}" class="buy-form">
                        @csrf
                        <input type="hidden" name="variant_id" value="{{ $variant->id }}">
                        <div class="qty">
                            <label for="qty">Quantité</label>
                            <input id="qty" type="number" name="quantity" value="1" min="1" max="99">
                        </div>
                        {{-- Mobile : barre fixée en bas de l'écran, toujours visible. Ordinateur : simple bouton du formulaire. --}}
                        <div class="buy-bar">
                            <span class="buy-bar-price">{{ $variant->formatted_price }}</span>
                            <button type="submit" class="btn btn-lg">
                                Ajouter au panier
                            </button>
                        </div>
                        @if (config('commerce.whatsapp.enabled'))
                            {{-- Même formulaire (produit et quantité) : la commande part sur WhatsApp. --}}
                            {{-- data-ga-* : clic compté dans Google Analytics (script du layout), valeur = prix × quantité. --}}
                            @php
                                // Item GA4 pour l'événement ecommerce add_to_cart (nommage recommandé par Google).
                                $gaItem = \App\Modules\Commerce\Application\Ga4Items::fromProductVariant($product, $variant);
                            @endphp
                            <button type="submit" formaction="{{ route('whatsapp.order.product') }}" class="btn-whatsapp btn-whatsapp-lg"
                                    data-ga-event="whatsapp_commande"
                                    data-ga-params="{{ json_encode(['emplacement' => 'fiche_produit', 'produit' => $product->title, 'currency' => $variant->currency_code]) }}"
                                    data-ga-unit-value="{{ $variant->price_minor }}"
                                    data-ga-ecommerce="add_to_cart"
                                    data-ga-currency="{{ $variant->currency_code }}"
                                    data-ga-items="{{ json_encode([$gaItem]) }}">
                                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20l1.3-3.9A8 8 0 1 1 8 19.3L4 20Z"/></svg>
                                Commander sur WhatsApp
                            </button>
                        @endif
                    </form>
                    @if (config('commerce.whatsapp.enabled'))
                        <p class="buy-note">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                            <span>Rien n'est payé sur le site&nbsp;: vous convenez avec nous de la livraison et du paiement (à la livraison ou par Mobile Money) sur WhatsApp.</span>
                        </p>
                    @endif
                @else
                    {{-- Rupture : alerte « retour en stock » par WhatsApp (StockAlertService). --}}
                    <form method="POST" action="{{ route('stock-alert.store') }}" class="stock-alert" id="alerte-stock">
                        @csrf
                        <input type="hidden" name="variant_id" value="{{ $variant->id }}">
                        <p class="stock-alert-title">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0"/></svg>
                            <strong>Prévenez-moi sur WhatsApp quand il revient</strong>
                        </p>
                        @if (session('stock_alert'))
                            <p class="stock-alert-done" role="status">{{ session('stock_alert') }}</p>
                        @else
                            <div class="stock-alert-row">
                                <label for="stock-alert-phone" class="sr-only">Votre numéro WhatsApp</label>
                                <input id="stock-alert-phone" type="tel" name="phone" inputmode="tel" autocomplete="tel" required maxlength="32"
                                       placeholder="Votre numéro WhatsApp (ex. 06 993 74 91)" value="{{ old('phone') }}"
                                       @if ($errors->stockAlert->has('phone')) aria-invalid="true" aria-describedby="stock-alert-error" @endif>
                                {{-- Champ piège pour les robots, invisible pour les visiteurs. --}}
                                <input type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" class="stock-alert-trap">
                                <button type="submit" class="btn" data-ga-event="alerte_stock"
                                        data-ga-params="{{ json_encode(['produit' => $product->title]) }}">M'alerter</button>
                            </div>
                            @if ($errors->stockAlert->has('phone'))
                                <p class="stock-alert-error" id="stock-alert-error" role="alert">{{ $errors->stockAlert->first('phone') }}</p>
                            @endif
                            <p class="muted stock-alert-note">Un seul message, dès que le produit est de nouveau disponible. Votre numéro ne sert qu'à cela.</p>
                        @endif
                    </form>
                @endif

                @if ($variant && ! $variant->isOrderable() && config('commerce.whatsapp.enabled'))
                    {{-- Rupture : plutôt qu'une impasse, une conversation (commande possible, retour en stock, équivalent). --}}
                    @inject('whatsAppMessage', \App\Modules\Commerce\Application\WhatsAppOrderMessage::class)
                    <div class="whatsapp-request">
                        <p class="muted">Une question, ou besoin d'un équivalent tout de suite ? Écrivez-nous.</p>
                        <a class="btn-whatsapp" target="_blank" rel="noopener nofollow"
                           href="{{ $whatsAppMessage->productRequestUrl($product->title, url($product->canonical_path)) }}"
                           data-ga-event="whatsapp_rupture"
                           data-ga-params="{{ json_encode(['produit' => $product->title]) }}">
                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20l1.3-3.9A8 8 0 1 1 8 19.3L4 20Z"/></svg>
                            Demander sur WhatsApp
                        </a>
                    </div>
                @endif
            @endif

            @if ($product->description_html)
                <section class="product-description">
                    <h2>Description</h2>
                    <div class="long-description">
                        {!! $product->description_html !!}
                    </div>
                </section>
            @endif

            {{-- Texte brut (enrichissement relu en admin) : toujours échappé. --}}
            @if ($features !== [])
                <section class="product-features" aria-labelledby="points-cles">
                    <h2 id="points-cles">Points clés</h2>
                    <ul>
                        @foreach ($features as $feature)
                            <li>{{ $feature }}</li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($product->categories->isNotEmpty())
                <p class="muted product-cats">
                    Catégories :
                    @foreach ($product->categories as $c)
                        <a href="/product/{{ $c->slug }}">{{ $c->name }}</a>{{ ! $loop->last ? ', ' : '' }}
                    @endforeach
                </p>
            @endif
        </div>
    </article>

    {{-- En bas de page, pleine largeur. Accordéon natif (<details>) : sans JavaScript, accessible au
         clavier, et le texte replié reste lu par les moteurs de recherche. --}}
    @if ($faqs !== [])
        <section class="container product-faq" aria-labelledby="questions-frequentes">
            <h2 id="questions-frequentes">Questions fréquentes</h2>
            @foreach ($faqs as $faq)
                <details>
                    <summary>{{ $faq['q'] }}</summary>
                    <p>{{ $faq['a'] }}</p>
                </details>
            @endforeach
        </section>
    @endif
@endsection

@push('jsonld')
    <script type="application/ld+json">
    @php
        $jsonld = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->title,
            'sku' => $variant?->sku,
            'url' => url($product->canonical_path),
            'description' => $metaDesc,
        ];
        if ($product->brand) {
            $jsonld['brand'] = ['@type' => 'Brand', 'name' => $product->brand->name];
        }
        if ($primaryImage) {
            $jsonld['image'] = $images->pluck('url')->filter()->values()->all();
        }
        if ($variant) {
            $jsonld['offers'] = [
                '@type' => 'Offer',
                'priceCurrency' => $variant->currency_code,
                'price' => (string) $variant->price_minor,
                'availability' => 'https://schema.org/'.$variant->availability(),
                'url' => url($product->canonical_path),
                'seller' => ['@type' => 'Organization', 'name' => 'nasande.cg'],
            ];
        }
    @endphp
    {!! json_encode($jsonld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PRETTY_PRINT) !!}
    </script>

    {{-- BreadcrumbList JSON-LD --}}
    <script type="application/ld+json">
    @php
        $breadcrumbs = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Accueil', 'item' => url('/')]];
        $pos = 2;
        if ($firstCat = $product->categories->first()) {
            $breadcrumbs[] = ['@type' => 'ListItem', 'position' => $pos++, 'name' => $firstCat->name, 'item' => url('/product/'.$firstCat->slug)];
        }
        $breadcrumbs[] = ['@type' => 'ListItem', 'position' => $pos, 'name' => $product->title, 'item' => url($product->canonical_path)];
        $breadcrumbJsonld = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $breadcrumbs];
    @endphp
    {!! json_encode($breadcrumbJsonld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
    </script>
@endpush

@if ($variant && $variant->isOrderable())
    {{-- « Ajouter au panier » : la photo du produit vole jusqu'au panier de l'en-tête avant l'envoi. --}}
    @push('scripts')
        <script src="/js/nasande-cart-fly.js?v={{ filemtime(public_path('js/nasande-cart-fly.js')) }}" defer></script>
    @endpush
@endif
