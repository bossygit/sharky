@extends('admin::layouts.app')

@section('title', 'Commande '.$order->order_number)

@php
    use App\Modules\Commerce\Application\ManualPaymentConfirmation;
    use App\Modules\Commerce\Domain\OrderStatus;
    use App\Modules\Commerce\Domain\PaymentStatus;
    $status = $order->statusEnum();
    $paymentStatus = $order->paymentStatusEnum();
    $requiresTransactionId = ManualPaymentConfirmation::requiresTransactionId($order);
    $canMarkPaid = ! in_array($paymentStatus, [null, PaymentStatus::Paid, PaymentStatus::Refunded], true) && $status !== OrderStatus::Cancelled;
    $customerContact = implode(' · ', array_filter([$order->customer_email, $order->customer_phone]));
@endphp

@section('content')
    <div class="actions" style="justify-content:space-between;">
        <h1 style="margin:0;">Commande {{ $order->order_number }}@if ($order->isWhatsApp()) <span class="badge" style="background:#e7f6ee; color:#0f7b4d; vertical-align:middle;">WhatsApp</span>@endif</h1>
        <a class="btn" href="{{ route('admin.orders.index') }}">← Retour</a>
    </div>

    <div class="grid" style="margin:1rem 0;">
        <div class="card"><div class="stat" style="font-size:1.1rem;">{{ $order->customer_name ?? 'Client WhatsApp' }}</div><div class="muted">{{ $customerContact !== '' ? $customerContact : 'Coordonnées à compléter (voir la conversation WhatsApp)' }}</div></div>
        <div class="card"><div class="stat" style="font-size:1.1rem;">{{ $order->formattedTotal() }}</div><div class="muted">{{ $order->paymentMethodLabel() }} · paiement {{ $paymentStatus?->label() ?? $order->payment_status }}</div></div>
        <div class="card"><div class="stat" style="font-size:1.1rem;">{{ $status?->label() ?? $order->status }}</div><div class="muted">Statut commande</div></div>
    </div>

    <div class="card">
        @if ($order->isWhatsApp())
            <p>
                <strong>Commande WhatsApp</strong> préparée sur le site le {{ $order->placed_at?->format('d/m/Y à H:i') }} —
                @if ($order->whatsapp_opened_at)
                    le client a ouvert WhatsApp le {{ $order->whatsapp_opened_at->format('d/m/Y à H:i') }} : cherchez le message « Commande {{ $order->order_number }} ».
                @else
                    <span style="color:#b45309;">le client n'a pas encore ouvert WhatsApp</span> (commande peut-être abandonnée).
                @endif
            </p>
            <p class="muted">
                Stock :
                @if ($order->stock_reserved_at)
                    décompté le {{ $order->stock_reserved_at->format('d/m/Y à H:i') }}{{ $order->stock_released_at ? ', restitué le '.$order->stock_released_at->format('d/m/Y à H:i') : '' }}.
                @else
                    pas encore décompté. Il le sera quand vous confirmerez la commande (nouveau statut ou paiement confirmé).
                @endif
                @if ($order->items->contains(fn ($item) => $item->variant?->isOnOrder()))
                    Les articles <strong>sur commande</strong> ne décomptent pas de stock : faites-les venir avant de confirmer la livraison au client.
                @endif
            </p>
        @endif
        <p><strong>Adresse :</strong> {{ $order->delivery_address_text ?? 'à compléter' }}, {{ $order->delivery_city }}</p>
        @if ($order->customer_notes)<p><strong>Notes :</strong> {{ $order->customer_notes }}</p>@endif
        <h3>Articles</h3>
        <table>
            <thead><tr><th>Produit</th><th>SKU</th><th>Qté</th><th>Total</th></tr></thead>
            <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td>
                        {{ $item->title }}
                        @if ($item->variant?->isOnOrder())
                            <span class="badge">sur commande</span>
                        @endif
                    </td>
                    <td>{{ $item->sku }}</td>
                    <td>{{ $item->quantity }}</td>
                    <td>{{ number_format($item->line_total_minor, 0, ',', ' ') }} XAF</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="card">
        <h3>Paiements</h3>
        <table>
            <thead><tr><th>Moyen</th><th>Référence</th><th>Transaction opérateur</th><th>Montant reçu</th><th>Statut</th><th>Confirmé par</th></tr></thead>
            <tbody>
            @forelse ($order->payments as $payment)
                <tr>
                    <td>{{ $payment->provider }}</td>
                    <td><code>{{ $payment->provider_reference }}</code></td>
                    <td>{{ $payment->provider_transaction_id ?? '—' }}</td>
                    <td>{{ $payment->amount_received_minor !== null ? number_format($payment->amount_received_minor, 0, ',', ' ').' '.$payment->currency_code : '—' }}</td>
                    <td><span class="badge">{{ $payment->status }}</span></td>
                    <td>{{ $payment->confirmedBy?->name ?? ($payment->webhook_received_at ? 'opérateur (webhook)' : '—') }} {{ $payment->confirmed_at?->format('d/m/Y H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">Aucun paiement enregistré.</td></tr>
            @endforelse
            </tbody>
        </table>

        @can('manage-orders')
            @if ($order->payment_status !== PaymentStatus::Paid->value && $order->status !== OrderStatus::Cancelled->value)
                <h4>Confirmer le paiement reçu</h4>
                <p class="muted">
                    @if ($requiresTransactionId)
                        Paiement Mobile Money par USSD : vérifiez la réception sur le compte marchand, puis saisissez
                        l'identifiant de transaction opérateur (obligatoire, utilisable une seule fois).
                    @elseif ($order->isWhatsApp())
                        Commande WhatsApp : saisissez le montant encaissé (espèces ou Mobile Money ; identifiant de
                        transaction ou référence de reçu facultatifs).
                    @else
                        Paiement à la livraison : saisissez le montant encaissé (référence de reçu facultative).
                    @endif
                </p>
                <form method="POST" action="{{ route('admin.orders.payment.confirm', $order) }}">
                    @csrf
                    <label for="transaction_id">Identifiant de transaction{{ $requiresTransactionId ? ' (obligatoire)' : '' }}</label>
                    <input id="transaction_id" name="transaction_id" maxlength="128" value="{{ old('transaction_id') }}" @required($requiresTransactionId)>
                    <label for="amount_received_minor">Montant reçu (FCFA)</label>
                    <input id="amount_received_minor" name="amount_received_minor" type="number" min="0" required value="{{ old('amount_received_minor', $order->total_minor) }}">
                    <label for="confirm_note">Note</label>
                    <input id="confirm_note" name="note" maxlength="1000" value="{{ old('note') }}">
                    <button class="btn btn-ok" type="submit" style="margin-top:1rem;">Confirmer le paiement</button>
                </form>
            @endif
        @endcan
    </div>

    @can('manage-orders')
        @if ($order->isWhatsApp())
            <div class="card">
                <h3>Coordonnées du client</h3>
                <p class="muted">Reprenez-les de la conversation WhatsApp, pour la livraison et l'historique.</p>
                <form method="POST" action="{{ route('admin.orders.customer', $order) }}">
                    @csrf
                    <label for="customer_name">Nom</label>
                    <input id="customer_name" name="customer_name" maxlength="255" value="{{ old('customer_name', $order->customer_name) }}">
                    <label for="customer_phone">Téléphone</label>
                    <input id="customer_phone" name="customer_phone" maxlength="32" value="{{ old('customer_phone', $order->customer_phone) }}">
                    <label for="delivery_address_text">Quartier et adresse de livraison</label>
                    <textarea id="delivery_address_text" name="delivery_address_text" maxlength="2000">{{ old('delivery_address_text', $order->delivery_address_text) }}</textarea>
                    <label for="customer_email">Email (facultatif)</label>
                    <input id="customer_email" name="customer_email" type="email" maxlength="255" value="{{ old('customer_email', $order->customer_email) }}">
                    <button class="btn btn-primary" type="submit">Enregistrer les coordonnées</button>
                </form>
            </div>
        @endif
        <div class="card">
            <h3>Mettre à jour le statut</h3>
            <form method="POST" action="{{ route('admin.orders.status', $order) }}">
                @csrf
                <label for="status">Statut commande</label>
                <select id="status" name="status">
                    <option value="{{ $order->status }}" selected>{{ $status?->label() ?? $order->status }} (actuel)</option>
                    @foreach ($status?->allowedTransitions() ?? [] as $next)
                        @if ($next !== OrderStatus::Paid)
                            <option value="{{ $next->value }}">{{ $next->label() }}</option>
                        @endif
                    @endforeach
                </select>
                <label for="payment_status">Statut paiement</label>
                <select id="payment_status" name="payment_status">
                    <option value="">— inchangé —</option>
                    @if ($canMarkPaid)
                        <option value="{{ PaymentStatus::Paid->value }}">{{ PaymentStatus::Paid->label() }} (total de {{ $order->formattedTotal() }} reçu)</option>
                    @endif
                    @foreach ($paymentStatus?->manualTransitions() ?? [] as $next)
                        <option value="{{ $next->value }}">{{ $next->label() }}</option>
                    @endforeach
                </select>
                @if ($canMarkPaid && $requiresTransactionId)
                    <label for="status_transaction_id">Identifiant de transaction Mobile Money (obligatoire si « payé »)</label>
                    <input id="status_transaction_id" name="transaction_id" maxlength="128">
                @endif
                <label for="status_note">Note (motif)</label>
                <input id="status_note" name="note" maxlength="1000">
                <button class="btn btn-primary" type="submit" style="margin-top:1rem;">Enregistrer</button>
            </form>
        </div>
    @endcan

    <div class="card">
        <h3>Historique</h3>
        <table>
            <thead><tr><th>Date</th><th>Commande</th><th>Paiement</th><th>Source</th><th>Par</th><th>Note</th></tr></thead>
            <tbody>
            @forelse ($order->statusHistory as $entry)
                <tr>
                    <td>{{ $entry->created_at?->format('d/m/Y H:i') }}</td>
                    <td>{{ $entry->from_status ?? '—' }} → {{ $entry->to_status }}</td>
                    <td>{{ $entry->from_payment_status ?? '—' }} → {{ $entry->to_payment_status }}</td>
                    <td>{{ $entry->source }}</td>
                    <td>{{ $entry->actor?->name ?? '—' }}</td>
                    <td>{{ $entry->note }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">Aucun historique (commande antérieure au suivi).</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if ($webhookEvents->isNotEmpty())
        <div class="card">
            <h3>Notifications opérateur</h3>
            <table>
                <thead><tr><th>Reçue</th><th>Statut opérateur</th><th>Résultat</th></tr></thead>
                <tbody>
                @foreach ($webhookEvents as $event)
                    <tr>
                        <td>{{ $event->received_at?->format('d/m/Y H:i:s') }}</td>
                        <td>{{ $event->normalized_status }}</td>
                        <td><code>{{ $event->outcome }}</code></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
