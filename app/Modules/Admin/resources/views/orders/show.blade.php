@extends('admin::layouts.app')

@section('title', 'Commande '.$order->order_number)

@php
    use App\Modules\Commerce\Domain\OrderStatus;
    use App\Modules\Commerce\Domain\PaymentStatus;
    $status = $order->statusEnum();
    $paymentStatus = $order->paymentStatusEnum();
    $requiresTransactionId = in_array($order->payment_method, ['airtel_money', 'mtn_momo'], true);
@endphp

@section('content')
    <div class="actions" style="justify-content:space-between;">
        <h1 style="margin:0;">Commande {{ $order->order_number }}</h1>
        <a class="btn" href="{{ route('admin.orders.index') }}">← Retour</a>
    </div>

    <div class="grid" style="margin:1rem 0;">
        <div class="card"><div class="stat" style="font-size:1.1rem;">{{ $order->customer_name }}</div><div class="muted">{{ $order->customer_email }} · {{ $order->customer_phone }}</div></div>
        <div class="card"><div class="stat" style="font-size:1.1rem;">{{ $order->formattedTotal() }}</div><div class="muted">{{ $order->payment_method }} · paiement {{ $paymentStatus?->label() ?? $order->payment_status }}</div></div>
        <div class="card"><div class="stat" style="font-size:1.1rem;">{{ $status?->label() ?? $order->status }}</div><div class="muted">Statut commande</div></div>
    </div>

    <div class="card">
        <p><strong>Adresse :</strong> {{ $order->delivery_address_text }}, {{ $order->delivery_city }}</p>
        @if ($order->customer_notes)<p><strong>Notes :</strong> {{ $order->customer_notes }}</p>@endif
        <h3>Articles</h3>
        <table>
            <thead><tr><th>Produit</th><th>SKU</th><th>Qté</th><th>Total</th></tr></thead>
            <tbody>
            @foreach ($order->items as $item)
                <tr>
                    <td>{{ $item->title }}</td>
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
                    @foreach ($paymentStatus?->manualTransitions() ?? [] as $next)
                        <option value="{{ $next->value }}">{{ $next->label() }}</option>
                    @endforeach
                </select>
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
