@extends('admin::layouts.app')

@section('title', 'Tableau de bord')

@php
    $user = auth()->user();
    $catalog = $user->can('manage-catalog');
    // Ce qui attend une action, commandes d'abord. Les lignes à zéro disparaissent.
    $todo = array_filter([
        ['count' => $user->can('view-orders') ? $stats['orders_pending'] : 0, 'label' => 'Commandes à confirmer', 'url' => route('admin.orders.index', ['status' => 'pending'])],
        ['count' => $user->can('review-enrichment') ? $stats['enrichment_review'] : 0, 'label' => 'Textes IA à relire', 'url' => route('admin.enrichment.index')],
        ['count' => $stats['products_no_image'], 'label' => 'Produits publiés sans image', 'url' => $catalog ? route('admin.products.index', ['missing' => 'image']) : null],
        ['count' => $stats['products_no_description'], 'label' => 'Produits publiés sans description', 'url' => $catalog ? route('admin.products.index', ['missing' => 'description']) : null],
        ['count' => $stats['products_draft'], 'label' => 'Brouillons non publiés', 'url' => $catalog ? route('admin.products.index', ['status' => 'draft']) : null],
    ], fn (array $item) => $item['count'] > 0);
    $totals = [
        'Produits' => $stats['products_total'],
        'Publiés' => $stats['products_published'],
        'Ajoutés ici' => $stats['products_backoffice'],
        'Marques' => $stats['brands'],
        'Catégories' => $stats['categories'],
    ];
@endphp

@push('head')
<style>
    .dash { display:grid; grid-template-columns:minmax(0,2fr) minmax(220px,1fr); gap:1rem; align-items:start; }
    @media (max-width:900px) { .dash { grid-template-columns:minmax(0,1fr); } }
    .todo, .totals { list-style:none; margin:0; padding:0; }
    .todo li + li, .totals li + li { border-top:1px solid var(--border); }
    .todo li > * { display:grid; grid-template-columns:4.5rem 1fr auto; align-items:baseline; gap:.75rem; padding:.7rem .25rem; color:var(--text); }
    .todo a:hover { background:#F6FAF9; text-decoration:none; }
    .todo .count { font-family:"Bodoni Moda",Georgia,serif; font-size:1.9rem; line-height:1; color:var(--ink); text-align:right; }
    .todo .go { color:var(--deep); font-size:.875rem; }
    .totals li { display:flex; justify-content:space-between; padding:.5rem 0; font-variant-numeric:tabular-nums; }
</style>
@endpush

@section('content')
    <div class="page-head">
        <h1>Tableau de bord</h1>
        @can('manage-catalog')
            <a class="btn btn-primary" href="{{ route('admin.products.create') }}">Nouveau produit</a>
        @endcan
    </div>

    <div class="dash">
        <section class="card">
            <h2>À faire</h2>
            <ul class="todo">
                @forelse ($todo as $item)
                    <li>
                        @if ($item['url'])
                            <a href="{{ $item['url'] }}"><span class="count">{{ $item['count'] }}</span><span>{{ $item['label'] }}</span><span class="go">Ouvrir</span></a>
                        @else
                            <div><span class="count">{{ $item['count'] }}</span><span>{{ $item['label'] }}</span></div>
                        @endif
                    </li>
                @empty
                    <li class="muted">Rien en attente.</li>
                @endforelse
            </ul>
        </section>

        <section class="card">
            <h2>Catalogue</h2>
            <ul class="totals">
                @foreach ($totals as $label => $value)
                    <li><span>{{ $label }}</span><strong>{{ number_format($value, 0, ',', ' ') }}</strong></li>
                @endforeach
            </ul>
        </section>
    </div>

    <section class="card">
        <h2>Brouillons récents</h2>
        @if ($recentDrafts->isEmpty())
            <p class="muted">Aucun brouillon. Un nouveau produit reste ici tant qu'il n'est pas publié.</p>
        @else
            <table>
                <thead><tr><th>Titre</th><th>Créé</th><th><span hidden>Actions</span></th></tr></thead>
                <tbody>
                @foreach ($recentDrafts as $p)
                    <tr>
                        <td>{{ $p->title }}</td>
                        <td>{{ $p->created_at?->diffForHumans() }}</td>
                        <td class="row-actions">@can('manage-catalog')<a href="{{ route('admin.products.edit', $p) }}">Éditer</a>@endcan</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
