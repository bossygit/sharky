@extends('catalog::layouts.app')

@section('title', ($category->meta_title ?: $category->name).' | '.config('app.name'))
@section('meta_description', $category->meta_description ?: 'Découvrez les produits de la catégorie '.$category->name.' sur nasande.cg.')

@section('breadcrumb')
    <nav class="container breadcrumb" aria-label="Fil d'Ariane">
        <ol>
            <li><a href="{{ route('home') }}">Accueil</a></li>
            <li aria-current="page">{{ $category->name }}</li>
        </ol>
    </nav>
@endsection

@section('content')
    <section class="container page">
        <header class="listing-head">
            <h1>{{ $category->name }}</h1>
            @if ($category->description)
                <div class="muted listing-desc">{!! $category->description !!}</div>
            @endif
            <p class="listing-count">{{ $products->total() }} produit{{ $products->total() > 1 ? 's' : '' }}</p>
        </header>

        @if ($products->isEmpty())
            <p>Aucun produit dans cette catégorie pour le moment.</p>
        @else
            <div class="product-grid">
                @foreach ($products as $product)
                    @include('catalog::partials.product-card', ['product' => $product])
                @endforeach
            </div>

            {{ $products->onEachSide(1)->links() }}
        @endif
    </section>
@endsection
