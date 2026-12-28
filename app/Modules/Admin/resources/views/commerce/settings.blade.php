@extends('admin::layouts.app')

@section('title', 'Paramètres commerce')

@section('content')
    <h1>Paramètres commerce</h1>
    <form method="POST" action="{{ route('admin.commerce.settings.update') }}" class="card">
        @csrf @method('PUT')
        <p class="muted">Livraison : {{ $deliveryCity }} uniquement (V1).</p>
        <label for="shipping_fee_minor">Frais de livraison (XAF)</label>
        <input id="shipping_fee_minor" type="number" name="shipping_fee_minor" min="0" value="{{ old('shipping_fee_minor', $shippingFee) }}" required>
        <label for="free_shipping_threshold_minor">Livraison offerte à partir de (XAF)</label>
        <input id="free_shipping_threshold_minor" type="number" name="free_shipping_threshold_minor" min="0" value="{{ old('free_shipping_threshold_minor', $freeShippingThreshold) }}" required aria-describedby="free_shipping_threshold_help">
        <p class="muted" id="free_shipping_threshold_help">Montant des produits (hors livraison) à partir duquel la livraison est gratuite. 0 : jamais gratuite.</p>
        <label for="on_order_delay">Délai des produits sur commande</label>
        <input id="on_order_delay" name="on_order_delay" maxlength="40" value="{{ old('on_order_delay', $onOrderDelay) }}" required aria-describedby="on_order_delay_help">
        <p class="muted" id="on_order_delay_help">S'affiche après « livraison sous » sur les fiches, dans le panier et dans le message WhatsApp. Exemple : 2 à 5 jours.</p>
        @if ($canManageRecipients)
            <label for="order_notification_emails">E-mails prévenus à chaque commande</label>
            <input id="order_notification_emails" name="order_notification_emails" maxlength="1000" value="{{ old('order_notification_emails', $notificationEmails) }}" placeholder="vous@exemple.com" aria-describedby="order_notification_emails_help">
            <p class="muted" id="order_notification_emails_help">Plusieurs adresses possibles, séparées par une virgule. Vide : les comptes administrateurs. Destinataires actuels : {{ $currentRecipients === [] ? 'aucun' : implode(', ', $currentRecipients) }}.</p>
        @endif
        <button class="btn btn-primary" type="submit" style="margin-top:1rem;">Enregistrer</button>
    </form>
    @if ($canManageRecipients)
        <form method="POST" action="{{ route('admin.commerce.settings.test-email') }}" class="card">
            @csrf
            <p class="muted">Vérifiez que les e-mails de commande arrivent bien (enregistrez d'abord l'adresse).</p>
            <button class="btn" type="submit">Envoyer un e-mail de test</button>
        </form>
    @endif
@endsection
