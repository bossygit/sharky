{{-- Panneau latéral du panier : fragment chargé par /js/nasande-cart-drawer.js dans #cart-drawer. --}}
<div class="drawer-body" data-cart-count="{{ $count }}">
    @if ($lines === [])
        <div class="drawer-empty">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 13H7L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
            <p>Votre panier est vide.</p>
            <a class="btn" href="{{ route('home') }}">Voir les produits</a>
        </div>
    @else
        @include('commerce::cart.free-shipping')
        <ul class="drawer-lines">
            @foreach ($lines as $line)
                @php
                    $item = $line['item'];
                    $product = $line['variant']?->product;
                    $image = $product?->primaryImage();
                @endphp
                <li class="drawer-line">
                    <span class="drawer-thumb">
                        @if ($image)
                            <picture>
                                @if ($webp = $image->webpSrcset())
                                    <source type="image/webp" srcset="{{ $webp }}" sizes="72px">
                                @endif
                                <img src="{{ $image->url }}" srcset="{{ $image->srcset() }}" sizes="72px" alt="" loading="lazy" decoding="async">
                            </picture>
                        @endif
                    </span>
                    <div class="drawer-info">
                        @if ($product)
                            <a href="{{ url($product->canonical_path) }}" class="drawer-title">{{ $item['title'] }}</a>
                        @else
                            <span class="drawer-title">{{ $item['title'] }}</span>
                        @endif
                        @if ($line['variant']?->isOnOrder())
                            <span class="line-note">Sur commande · livraison sous {{ \App\Modules\Commerce\Domain\Models\CommerceSetting::onOrderDelay() }}</span>
                        @endif
                        <div class="drawer-qty">
                            <form method="POST" action="{{ route('cart.update', $item['variant_id']) }}" data-cart-action>
                                @csrf @method('PATCH')
                                <input type="hidden" name="quantity" value="{{ $item['quantity'] - 1 }}">
                                <button type="submit" aria-label="Retirer un {{ $item['title'] }}">−</button>
                            </form>
                            <span aria-label="Quantité">{{ $item['quantity'] }}</span>
                            <form method="POST" action="{{ route('cart.update', $item['variant_id']) }}" data-cart-action>
                                @csrf @method('PATCH')
                                <input type="hidden" name="quantity" value="{{ min(99, $item['quantity'] + 1) }}">
                                <button type="submit" aria-label="Ajouter un {{ $item['title'] }}">+</button>
                            </form>
                        </div>
                    </div>
                    <div class="drawer-side">
                        <strong>{{ number_format($item['price_minor'] * $item['quantity'], 0, ',', ' ') }} XAF</strong>
                        <form method="POST" action="{{ route('cart.remove', $item['variant_id']) }}" data-cart-action>
                            @csrf @method('DELETE')
                            <button type="submit" class="link-danger">Retirer</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
        <p class="drawer-error notice notice-error" role="alert" hidden></p>
        <div class="drawer-summary">
            <p><span>Sous-total</span> <strong>{{ number_format($subtotal, 0, ',', ' ') }} XAF</strong></p>
            <p><span>Livraison (Brazzaville)</span> <strong>{{ $shipping > 0 ? number_format($shipping, 0, ',', ' ').' XAF' : 'Offerte' }}</strong></p>
            <p class="cart-total"><span>Total</span> <strong>{{ number_format($total, 0, ',', ' ') }} XAF</strong></p>
            @if (config('commerce.whatsapp.enabled'))
                @php
                    // Items GA4 pour l'événement ecommerce add_to_cart (nommage recommandé par Google).
                    $gaItems = \App\Modules\Commerce\Application\Ga4Items::fromCartLines($lines);
                @endphp
                <form method="POST" action="{{ route('whatsapp.order.cart') }}">
                    @csrf
                    <button type="submit" class="btn-whatsapp btn-whatsapp-lg"
                            data-ga-event="whatsapp_commande"
                            data-ga-params="{{ json_encode(['emplacement' => 'panneau_panier', 'value' => $subtotal, 'currency' => 'XAF', 'articles' => count($lines)]) }}"
                            data-ga-ecommerce="add_to_cart"
                            data-ga-currency="XAF"
                            data-ga-items="{{ json_encode($gaItems) }}">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20l1.3-3.9A8 8 0 1 1 8 19.3L4 20Z"/></svg>
                        Commander sur WhatsApp
                    </button>
                </form>
            @else
                <a href="{{ route('checkout.show') }}" class="btn btn-lg drawer-cta">Passer commande</a>
            @endif
            <a href="{{ route('cart.show') }}" class="drawer-link">Voir le panier en détail</a>
        </div>
    @endif
</div>
