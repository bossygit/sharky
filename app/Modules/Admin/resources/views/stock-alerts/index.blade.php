@extends('admin::layouts.app')

@section('title', 'Alertes stock')

@section('content')
    <h1>Alertes « retour en stock »</h1>
    <p class="muted">
        Les visiteurs laissent leur numéro WhatsApp sur la fiche d'un produit indisponible. Quand le produit redevient
        disponible (stock remis, « sur commande », produit réactivé), leurs alertes passent « à prévenir ».
        @if ($automatic)
            L'envoi WhatsApp est <strong>automatique</strong> ; seuls les envois en échec restent dans « À prévenir ».
        @else
            Envoi <strong>depuis le WhatsApp de la boutique</strong> : « Envoyer » ouvre la conversation avec le message
            pré-rempli et marque l'alerte comme envoyée. (Envoi automatique : configurer l'API WhatsApp Cloud.)
        @endif
    </p>

    <div class="grid" style="margin-bottom:1.5rem;">
        <div class="card"><div class="stat">{{ $counts['ready'] ?? 0 }}</div><div class="muted">À prévenir</div></div>
        <div class="card"><div class="stat">{{ $counts['pending'] ?? 0 }}</div><div class="muted">En attente du retour</div></div>
        <div class="card"><div class="stat">{{ $counts['notified'] ?? 0 }}</div><div class="muted">Prévenus</div></div>
    </div>

    @if ($waited !== [])
        <div class="card">
            <h2 style="margin-top:0;">Produits les plus attendus</h2>
            <table>
                <thead><tr><th>Produit</th><th class="num">Visiteurs en attente</th><th></th></tr></thead>
                <tbody>
                @foreach ($waited as $variantId => $total)
                    @php($waitedVariant = $waitedVariants->get($variantId))
                    <tr>
                        <td>
                            {{ $waitedVariant?->product?->title ?? 'Produit supprimé' }}
                            @if ($waitedVariant?->title && $waitedVariant->title !== $waitedVariant->product?->title)
                                <span class="muted">({{ $waitedVariant->title }})</span>
                            @endif
                        </td>
                        <td class="num">{{ $total }}</td>
                        <td>
                            @if ($waitedVariant?->product)
                                @can('manage-catalog')
                                    <a href="{{ route('admin.products.edit', $waitedVariant->product) }}">Modifier le stock</a>
                                @endcan
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="card">
        <form method="GET" class="filters">
            <select name="status" aria-label="Statut">
                <option value="ready" @selected($status === 'ready')>À prévenir</option>
                <option value="pending" @selected($status === 'pending')>En attente du retour</option>
                <option value="notified" @selected($status === 'notified')>Prévenus</option>
            </select>
            <button class="btn" type="submit">Filtrer</button>
        </form>
    </div>

    <div class="card">
        <table>
            <thead><tr><th>Produit</th><th>WhatsApp</th><th>Inscrit le</th><th>{{ $status === 'notified' ? 'Prévenu le' : 'Disponibilité' }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($alerts as $alert)
                <tr>
                    <td>
                        @if ($alert->variant?->product)
                            <a href="{{ url($alert->variant->product->canonical_path) }}" target="_blank" rel="noopener">{{ $alert->variant->product->title }}</a>
                        @else
                            Produit supprimé
                        @endif
                    </td>
                    <td>{{ $alert->displayPhone() }}</td>
                    <td>{{ $alert->created_at?->format('d/m/Y H:i') }}</td>
                    <td>
                        @if ($status === 'notified')
                            {{ $alert->notified_at?->format('d/m/Y H:i') }}
                            <span class="muted">{{ $alert->notified_via === 'whatsapp_api' ? '(automatique)' : '(à la main)' }}</span>
                        @elseif ($alert->variant && $service->isAvailable($alert->variant))
                            <span class="badge">Disponible</span>
                        @else
                            <span class="badge">Indisponible</span>
                        @endif
                        @if ($alert->last_error && $status === 'ready')
                            <br><span class="muted" title="{{ $alert->last_error }}">Envoi automatique en échec</span>
                        @endif
                    </td>
                    <td class="row-actions">
                        @can('manage-orders')
                            @if ($status !== 'pending')
                                <form method="POST" action="{{ route('admin.stock-alerts.send', $alert) }}" target="_blank" style="display:inline;">
                                    @csrf
                                    <button class="btn {{ $status === 'ready' ? 'btn-primary' : '' }}" type="submit">{{ $status === 'ready' ? 'Envoyer sur WhatsApp' : 'Renvoyer' }}</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('admin.stock-alerts.destroy', $alert) }}" style="display:inline;">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-danger" type="submit">Supprimer</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">Aucune alerte.</td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $alerts->onEachSide(1)->links('admin::partials.pagination') }}
    </div>
@endsection
