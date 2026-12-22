@extends('catalog::layouts.app')

@section('title', 'Panier | '.config('app.name'))

@section('content')
<section class="container page">
    <h1>Votre panier</h1>

    @if (session('success'))
        <p class="notice">{{ session('success') }}</p>
    @endif
    @if (session('error'))
        <p class="notice notice-error">{{ session('error') }}</p>
    @endif

    @if ($lines === [])
        <div class="empty-state">
            <p>Votre panier est vide.</p>
            <a class="btn" href="{{ route('home') }}">Voir les produits</a>
        </div>
    @else
        @include('commerce::cart.free-shipping')
        <table class="cart-table">
            <thead>
                <tr><th>Produit</th><th>Prix</th><th>Quantité</th><th>Total</th><th><span class="sr-only">Retirer</span></th></tr>
            </thead>
            <tbody>
            @foreach ($lines as $line)
                <tr>
                    <td>
                        {{ $line['item']['title'] }}
                        @if ($line['variant']?->isOnOrder())
                            <span class="line-note">Sur commande · livraison sous {{ \App\Modules\Commerce\Domain\Models\CommerceSetting::onOrderDelay() }}</span>
                        @endif
                    </td>
                    <td>{{ number_format($line['item']['price_minor'], 0, ',', ' ') }} XAF</td>
                    <td>
                        <form method="POST" action="{{ route('cart.update', $line['item']['variant_id']) }}" class="qty-form">
                            @csrf @method('PATCH')
                            <label class="sr-only" for="qty-{{ $line['item']['variant_id'] }}">Quantité de {{ $line['item']['title'] }}</label>
                            <input id="qty-{{ $line['item']['variant_id'] }}" type="number" name="quantity" value="{{ $line['item']['quantity'] }}" min="0" max="99">
                            <button type="submit" class="btn">Mettre à jour</button>
                        </form>
                    </td>
                    <td>{{ number_format($line['item']['price_minor'] * $line['item']['quantity'], 0, ',', ' ') }} XAF</td>
                    <td>
                        <form method="POST" action="{{ route('cart.remove', $line['item']['variant_id']) }}">
                            @csrf @method('DELETE')
                            <button type="submit" class="link-danger">Retirer</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <div class="cart-summary">
            <p>Sous-total : <strong>{{ number_format($subtotal, 0, ',', ' ') }} XAF</strong></p>
            <p>Livraison (Brazzaville) : <strong>{{ $shipping > 0 ? number_format($shipping, 0, ',', ' ').' XAF' : 'Offerte' }}</strong></p>
            <p class="cart-total">Total : <strong>{{ number_format($total, 0, ',', ' ') }} XAF</strong></p>
            @if (config('commerce.whatsapp.enabled'))
                @php
                    // Items GA4 pour l'événement ecommerce add_to_cart (nommage recommandé par Google).
                    $gaItems = \App\Modules\Commerce\Application\Ga4Items::fromCartLines($lines);
                @endphp
                <form method="POST" action="{{ route('whatsapp.order.cart') }}">
                    @csrf
                    <button type="submit" class="btn-whatsapp btn-whatsapp-lg"
                            data-ga-event="whatsapp_commande"
                            data-ga-params="{{ json_encode(['emplacement' => 'panier', 'value' => $subtotal, 'currency' => 'XAF', 'articles' => count($lines)]) }}"
                            data-ga-ecommerce="add_to_cart"
                            data-ga-currency="XAF"
                            data-ga-items="{{ json_encode($gaItems) }}">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20l1.3-3.9A8 8 0 1 1 8 19.3L4 20Z"/></svg>
                        Commander sur WhatsApp
                    </button>
                </form>
                <p class="muted cart-note">Vous convenez avec nous de la livraison et du paiement (à la livraison ou par Mobile Money) sur WhatsApp. Rien n'est payé sur le site.</p>
            @else
                <a href="{{ route('checkout.show') }}" class="btn btn-lg">Passer commande</a>
            @endif
        </div>
    @endif
</section>
@endsection
