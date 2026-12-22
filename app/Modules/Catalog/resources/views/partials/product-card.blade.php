@php
    /** @var \App\Modules\Catalog\Domain\Models\Product $product */
    $img = $product->primaryImage();
    $price = $product->formattedPrice();
    $defaultVariant = $product->variants->firstWhere('is_default', true) ?? $product->variants->first();
@endphp
<article class="product-card" itemscope itemtype="https://schema.org/Product">
    <a href="{{ $product->canonical_path }}" class="thumb" aria-label="{{ $product->title }}">
        @if ($img)
            <picture>
            @if ($webp = $img->webpSrcset())
                <source type="image/webp" srcset="{{ $webp }}" sizes="{{ $img->sizes('card') }}">
            @endif
            <img src="{{ $img->url }}" srcset="{{ $img->srcset() }}" sizes="{{ $img->sizes('card') }}"
                 alt="{{ $img->alt_text ?: $product->title }}"
                 loading="lazy" decoding="async" itemprop="image"
                 width="{{ $img->width ?: 320 }}" height="{{ $img->height ?: 320 }}">
            </picture>
        @else
            <span class="no-image" aria-hidden="true">nasande</span>
        @endif
        {{-- Sur commande : pas d'étiquette sur les cartes (la fiche donne le délai avant de commander). --}}
        @if ($defaultVariant && ! $defaultVariant->isOrderable())
            <span class="tag-out">Indisponible</span>
        @endif
    </a>
    <div class="body">
        @if ($product->brand)
            <span class="brand-name" itemprop="brand" itemscope itemtype="https://schema.org/Brand">
                <span itemprop="name">{{ $product->brand->name }}</span>
            </span>
        @endif
        <h3 class="title">
            <a href="{{ $product->canonical_path }}" itemprop="url">
                <span itemprop="name">{{ $product->title }}</span>
            </a>
        </h3>
        @if ($price)
            <p class="price" itemprop="offers" itemscope itemtype="https://schema.org/Offer">
                <span itemprop="price" content="{{ $product->priceMinor() }}">{{ $price }}</span>
                <meta itemprop="priceCurrency" content="XAF">
            </p>
        @endif
    </div>
</article>
