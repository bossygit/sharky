@extends('catalog::layouts.app')

@section('title', 'Commande '.$order->order_number)
{{-- Page personnelle (lien non devinable) : jamais dans les moteurs de recherche. --}}
@section('robots', 'noindex, nofollow')

@section('content')
<section class="container" style="padding-top:2rem; padding-bottom:2rem; max-width:720px;">
    @if (session('success'))
        <p style="color:var(--c-success);">{{ session('success') }}</p>
    @endif

    @if ($order->isWhatsApp())
        @if ($order->status === \App\Modules\Commerce\Domain\OrderStatus::Pending->value)
            <h1>Dernière étape : envoyez votre commande sur WhatsApp</h1>
            <p>Votre commande <strong>{{ $order->order_number }}</strong> est prête. Envoyez-la-nous sur WhatsApp : nous confirmons avec vous la livraison et le paiement (à la livraison ou par Mobile Money).</p>
            <p style="margin:1.25rem 0;">
                <a class="btn-whatsapp btn-whatsapp-lg" href="{{ route('order.whatsapp', $order->uuid) }}" rel="nofollow">Envoyer ma commande sur WhatsApp</a>
            </p>
            <p class="muted">Le message est déjà rédigé : il ne reste qu'à l'envoyer. Rien n'est payé sur le site.</p>
        @else
            <h1>Commande {{ $order->order_number }}</h1>
            <p><strong>Statut :</strong> {{ $order->statusEnum()?->label() ?? $order->status }}</p>
            <p><a class="btn-whatsapp" href="{{ route('order.whatsapp', $order->uuid) }}" rel="nofollow">Nous écrire sur WhatsApp</a></p>
        @endif

        <div style="border:1px solid var(--c-border); border-radius:8px; padding:1.25rem; margin:1.5rem 0;">
            <h2 style="font-size:1.1rem; margin-top:0;">Récapitulatif</h2>
            <ul style="padding-left:1.25rem;">
                @foreach ($order->items as $item)
                    <li>{{ $item->title }} × {{ $item->quantity }} — {{ number_format($item->line_total_minor, 0, ',', ' ') }} XAF</li>
                @endforeach
            </ul>
            <p>Sous-total : {{ number_format($order->subtotal_minor, 0, ',', ' ') }} XAF</p>
            <p>Livraison ({{ $order->delivery_city }}) : {{ $order->shipping_minor > 0 ? number_format($order->shipping_minor, 0, ',', ' ').' XAF' : 'offerte' }}</p>
            <p style="font-size:1.15rem;"><strong>Total : {{ $order->formattedTotal() }}</strong></p>
        </div>
    @else
        <h1>Merci pour votre commande</h1>

        <div style="border:1px solid var(--c-border); border-radius:8px; padding:1.25rem; margin:1rem 0;">
            <p><strong>Numéro :</strong> {{ $order->order_number }}</p>
            <p><strong>Total :</strong> {{ $order->formattedTotal() }}</p>
            {{-- Libellés issus des enums du domaine (les codes bruts comme « awaiting_payment » étaient affichés au client). --}}
            <p><strong>Statut :</strong> {{ $order->statusEnum()?->label() ?? $order->status }}</p>
            <p><strong>Paiement :</strong> {{ $order->paymentMethodLabel() }} ({{ $order->paymentStatusEnum()?->label() ?? $order->payment_status }})</p>
            <p><strong>Livraison :</strong> {{ $order->delivery_city }}</p>
            <p><strong>Adresse :</strong> {{ $order->delivery_address_text }}</p>
        </div>

        @if ($instructions)
            <div style="background:#fffbeb; border:1px solid #fcd34d; padding:1rem; border-radius:8px; margin:1rem 0;">
                <h2 style="font-size:1.1rem; margin-top:0;">Instructions de paiement</h2>
                <p>{{ $instructions }}</p>
            </div>
        @endif

        <h2>Articles</h2>
        <ul>
            @foreach ($order->items as $item)
                <li>{{ $item->title }} × {{ $item->quantity }} — {{ number_format($item->line_total_minor, 0, ',', ' ') }} XAF</li>
            @endforeach
        </ul>

        @if ($order->customer_email)
            <p class="muted" style="margin-top:2rem;">Un email de confirmation a été envoyé à {{ $order->customer_email }}.</p>
        @endif
    @endif

    <a href="{{ route('home') }}">Retour à l'accueil</a>
</section>
@endsection
