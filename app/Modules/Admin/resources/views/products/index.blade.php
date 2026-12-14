@extends('admin::layouts.app')

@section('title', 'Produits')

@php
    use App\Modules\Catalog\Domain\Models\Product;
    $missing = ['image' => 'Publiés sans image', 'description' => 'Publiés sans description'][request('missing')] ?? null;
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Produits</h1>
            <p class="muted">{{ $products->total() }} produit(s)</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.products.create') }}">Nouveau produit</a>
    </div>

    <div class="card">
        <form method="GET" class="filters" role="search">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Rechercher un titre" aria-label="Rechercher un titre">
            <select name="status" aria-label="Statut">
                <option value="">Tous les statuts</option>
                @foreach (Product::STATUS_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="origin" aria-label="Origine">
                <option value="">Toutes les origines</option>
                <option value="drupal_migration" @selected(request('origin') === 'drupal_migration')>Ancien site</option>
                <option value="backoffice" @selected(request('origin') === 'backoffice')>Ajoutés ici</option>
            </select>
            @if ($missing)
                <input type="hidden" name="missing" value="{{ request('missing') }}">
            @endif
            <button class="btn" type="submit">Filtrer</button>
        </form>
        @if ($missing)
            <p class="muted" style="margin:.75rem 0 0;">{{ $missing }} uniquement. <a href="{{ route('admin.products.index') }}">Voir tous les produits</a></p>
        @endif
    </div>

    <div class="card">
        <table class="stack">
            <thead>
            <tr><th>Produit</th><th>Statut</th><th class="num">Prix</th><th><span hidden>Actions</span></th></tr>
            </thead>
            <tbody>
            @forelse ($products as $product)
                @php
                    $variant = $product->variants->firstWhere('is_default', true) ?? $product->variants->first();
                    $image = $product->primaryImage();
                @endphp
                <tr>
                    <td>
                        <div class="product-cell">
                            @if ($image)
                                <img class="thumb" src="{{ $image->url }}" alt="" width="44" height="44" loading="lazy">
                            @else
                                <span class="thumb thumb-empty" title="Sans image"></span>
                            @endif
                            <div>
                                <a href="{{ route('admin.products.edit', $product) }}"><strong>{{ $product->title }}</strong></a>
                                @if ($product->brand)<div class="muted">{{ $product->brand->name }}</div>@endif
                            </div>
                        </div>
                    </td>
                    <td><span class="badge badge-{{ $product->status }}">{{ Product::STATUS_LABELS[$product->status] ?? $product->status }}</span></td>
                    <td class="num">{{ $variant?->formatted_price ?? '—' }}</td>
                    <td class="row-actions">
                        <a href="{{ route('admin.products.edit', $product) }}">Éditer</a>
                        @if ($product->status === 'published')
                            <a href="{{ $product->canonical_path }}" target="_blank" rel="noopener">Voir</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Aucun produit ne correspond. <a href="{{ route('admin.products.index') }}">Effacer les filtres</a></td></tr>
            @endforelse
            </tbody>
        </table>
        {{ $products->onEachSide(1)->links('admin::partials.pagination') }}
    </div>
@endsection
