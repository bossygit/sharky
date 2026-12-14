@extends('admin::layouts.app')

@section('title', 'Commandes')

@section('content')
    <h1>Commandes</h1>
    <div class="card">
        <form method="GET" class="filters">
            <select name="status" aria-label="Statut">
                <option value="">Tous les statuts</option>
                @foreach (\App\Modules\Commerce\Domain\OrderStatus::cases() as $case)
                    <option value="{{ $case->value }}" @selected(request('status') === $case->value)>{{ $case->label() }}</option>
                @endforeach
            </select>
            <button class="btn" type="submit">Filtrer</button>
        </form>
    </div>
    <div class="card">
        <table>
            <thead><tr><th>N°</th><th>Client</th><th class="num">Total</th><th>Statut</th><th>Paiement</th><th>Date</th><th></th></tr></thead>
            <tbody>
            @foreach ($orders as $order)
                <tr>
                    <td><code>{{ $order->order_number }}</code>@if ($order->isWhatsApp())<br><span class="badge badge-whatsapp">WhatsApp</span>@endif</td>
                    @can('view-customer-data')
                        <td>{{ $order->customer_name ?? '—' }}<br><span class="muted">{{ $order->customer_email ?? $order->customer_phone ?? ($order->isWhatsApp() ? 'coordonnées à compléter' : '') }}</span></td>
                    @else
                        {{-- Analyste : données personnelles masquées --}}
                        <td>{{ $order->maskedCustomerName() }}<br><span class="muted">{{ $order->maskedCustomerEmail() }}</span></td>
                    @endcan
                    <td class="num">{{ $order->formattedTotal() }}</td>
                    <td><span class="badge">{{ $order->statusEnum()?->label() ?? $order->status }}</span></td>
                    <td>{{ $order->paymentMethodLabel() }}</td>
                    <td>{{ $order->placed_at?->format('d/m/Y H:i') }}</td>
                    <td>@can('view-customer-data')<a href="{{ route('admin.orders.show', $order) }}">Voir</a>@endcan</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $orders->onEachSide(1)->links('admin::partials.pagination') }}
    </div>
@endsection
