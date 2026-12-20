<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin') — {{ config('app.name') }}</title>
    <style>
        /* Mêmes teintes que la vitrine (Aqua Splash, Surf Spray). */
        @font-face { font-family:"Bodoni Moda"; font-weight:500; font-display:swap; src:url("/fonts/bodoni-moda-latin-500-normal.woff2") format("woff2"); }
        :root { --ink:#0E3B3D; --deep:#1F6F72; --aqua:#85CED1; --surf:#B4C8C2; --bg:#EFF4F3; --card:#fff; --text:#14292A; --muted:#566A6B; --border:#D8E3E1; --danger:#B42318; --ok:#0A6F64; }
        * { box-sizing:border-box; }
        body { margin:0; font-family:system-ui,-apple-system,"Segoe UI",sans-serif; background:var(--bg); color:var(--text); font-size:.95rem; line-height:1.5; }
        a { color:var(--deep); text-decoration:none; }
        a:hover { text-decoration:underline; }
        :focus-visible { outline:2px solid var(--deep); outline-offset:2px; }
        h1, h2, h3, h4 { line-height:1.25; color:var(--ink); }
        h1 { font-family:"Bodoni Moda",Georgia,serif; font-weight:500; font-size:2rem; margin:0 0 .25rem; }
        h1 + .card { margin-top:1rem; }
        h2 { font-size:1.1rem; margin:0 0 .75rem; }
        td code { white-space:nowrap; font-size:.85rem; }
        h3 { font-size:1rem; }
        .wrap { display:grid; grid-template-columns:232px minmax(0,1fr); min-height:100vh; }
        .sidebar { background:var(--ink); color:#fff; padding:1.25rem .75rem; position:sticky; top:0; height:100vh; overflow-y:auto; display:flex; flex-direction:column; }
        .sidebar :focus-visible { outline-color:var(--aqua); }
        .brand { font-family:"Bodoni Moda",Georgia,serif; font-size:1.35rem; padding:0 .75rem 1rem; }
        .sidebar nav a { color:#DCEBEA; display:block; padding:.4rem .75rem; border-left:3px solid transparent; border-radius:0 6px 6px 0; white-space:nowrap; }
        .sidebar nav a:hover { background:rgba(255,255,255,.08); color:#fff; text-decoration:none; }
        .sidebar nav a.active { border-left-color:var(--aqua); background:rgba(133,206,209,.16); color:#fff; font-weight:600; }
        .nav-group { color:var(--surf); font-size:.8rem; padding:1rem .75rem .25rem; }
        .logout { margin-top:auto; padding-top:1.5rem; }
        .logout .btn { width:100%; background:transparent; border-color:rgba(255,255,255,.3); color:#fff; }
        .main { padding:2rem clamp(1rem,3vw,2.5rem) 3rem; max-width:1240px; width:100%; }
        .page-head { display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; margin-bottom:1.25rem; }
        .page-head p { margin:0; }
        .card { background:var(--card); border:1px solid var(--border); border-radius:10px; padding:1.1rem 1.25rem; margin-bottom:1rem; }
        .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:1rem; }
        .stat { font-size:1.75rem; font-weight:700; color:var(--ink); font-variant-numeric:tabular-nums; }
        .muted { color:var(--muted); font-size:.875rem; }
        .error { color:var(--danger); font-size:.875rem; margin-top:.25rem; }
        .btn { display:inline-block; padding:.5rem 1rem; border-radius:6px; border:1px solid var(--border); background:#fff; color:var(--ink); cursor:pointer; font:inherit; line-height:1.4; }
        .btn:hover { border-color:var(--deep); text-decoration:none; }
        .btn-primary { background:var(--deep); color:#fff; border-color:var(--deep); }
        .btn-primary:hover { background:var(--ink); }
        .btn-danger { background:var(--danger); color:#fff; border-color:var(--danger); }
        .btn-ok { background:var(--ok); color:#fff; border-color:var(--ok); }
        .alert { padding:.75rem 1rem; border-radius:6px; margin-bottom:1rem; }
        .alert-success { background:#E6F5F0; color:#065F46; border:1px solid #A7DCCB; }
        .alert-error { background:#FEF2F2; color:#991B1B; border:1px solid #FECACA; }
        table { width:100%; border-collapse:collapse; font-variant-numeric:tabular-nums; }
        th, td { text-align:left; padding:.65rem .6rem; border-bottom:1px solid var(--border); vertical-align:middle; }
        th { font-size:.82rem; font-weight:600; color:var(--muted); }
        tbody tr:hover { background:#F6FAF9; }
        tbody tr:last-child td { border-bottom:0; }
        .num { text-align:right; white-space:nowrap; }
        .row-actions { text-align:right; white-space:nowrap; }
        .row-actions a + a { margin-left:.9rem; }
        .product-cell { display:flex; align-items:center; gap:.75rem; }
        .thumb { flex:none; width:44px; height:44px; border-radius:6px; border:1px solid var(--border); background:#fff; object-fit:contain; }
        .thumb-empty { background:var(--bg); border-style:dashed; }
        label { display:block; font-weight:600; margin:.75rem 0 .25rem; }
        input, select, textarea { width:100%; padding:.5rem .65rem; border:1px solid var(--border); border-radius:6px; font:inherit; background:#fff; color:var(--text); }
        input[type=checkbox], input[type=radio] { width:auto; margin-right:.4rem; accent-color:var(--deep); }
        textarea { min-height:120px; }
        .filters { display:flex; gap:.6rem; flex-wrap:wrap; align-items:center; }
        .filters input, .filters select { width:auto; }
        .filters input[type=search] { flex:1 1 220px; max-width:360px; }
        .row { display:grid; grid-template-columns:1fr 1fr; gap:1rem; }
        .badge { display:inline-block; padding:.1rem .55rem; border-radius:999px; font-size:.78rem; background:#E4EEEC; white-space:nowrap; }
        .badge-draft { background:#FDF0C4; color:#6B4E00; }
        .badge-published { background:#D7F0E5; color:#0B5C45; }
        .badge-archived { background:#FBE0DE; color:#8A1C13; }
        .badge-whatsapp { background:#E2F4EE; color:var(--ok); }
        .badge-urgency-low { background:#E5E7EB; }
        .badge-urgency-medium { background:#FEF3C7; }
        .badge-urgency-high { background:#FED7AA; }
        .badge-urgency-viral { background:#FECACA; color:#991B1B; }
        .actions { display:flex; gap:.5rem; flex-wrap:wrap; align-items:center; }
        .img-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(100px,1fr)); gap:.75rem; margin-top:.75rem; }
        .img-grid img { width:100%; aspect-ratio:1; object-fit:cover; border:1px solid var(--border); border-radius:6px; }
        .pager { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.75rem; margin-top:1rem; padding-top:1rem; border-top:1px solid var(--border); }
        .pager ul { display:flex; flex-wrap:wrap; gap:.3rem; list-style:none; margin:0; padding:0; }
        .pager a, .pager span[data-page] { display:inline-block; min-width:2.25rem; text-align:center; padding:.35rem .65rem; border:1px solid var(--border); border-radius:6px; }
        .pager a:hover { border-color:var(--deep); text-decoration:none; }
        .pager [aria-current] { background:var(--ink); border-color:var(--ink); color:#fff; }
        .pager [aria-disabled] { color:#8A9A9B; }
        @media (max-width:900px) {
            .wrap { grid-template-columns:minmax(0,1fr); align-content:start; }
            .sidebar { position:static; height:auto; padding:.75rem; }
            .brand { padding-bottom:.5rem; }
            .sidebar nav { display:flex; gap:.25rem; overflow-x:auto; padding-bottom:.25rem; }
            .sidebar nav a { border-left:0; border-bottom:3px solid transparent; border-radius:6px 6px 0 0; }
            .sidebar nav a.active { border-bottom-color:var(--aqua); }
            .nav-group { display:none; }
            .logout { position:absolute; top:.6rem; right:.75rem; padding:0; }
            .row { grid-template-columns:1fr; }
            .card { overflow-x:auto; }
        }
        /* Téléphone : chaque produit sur deux lignes, prix et actions toujours visibles. */
        @media (max-width:600px) {
            table.stack thead { display:none; }
            table.stack, table.stack tbody, table.stack td[colspan] { display:block; width:100%; }
            table.stack tr { display:flex; flex-wrap:wrap; align-items:center; gap:.4rem .75rem; padding:.75rem 0; border-bottom:1px solid var(--border); }
            table.stack td { border:0; padding:0; }
            table.stack td:first-child { flex:0 0 100%; }
            table.stack .row-actions { margin-left:auto; }
        }
    </style>
    @stack('head')
</head>
<body>
<div class="wrap">
    <aside class="sidebar">
        <div class="brand">Nasande</div>
        <nav aria-label="Administration">
            @can('view-dashboard')
                <a href="{{ route('admin.dashboard') }}" @class(['active' => request()->routeIs('admin.dashboard')])>Tableau de bord</a>
            @endcan
            @canany(['view-orders', 'manage-commerce-settings'])
                <div class="nav-group">Ventes</div>
            @endcanany
            @can('view-orders')
                <a href="{{ route('admin.orders.index') }}" @class(['active' => request()->routeIs('admin.orders.*')])>Commandes</a>
            @endcan
            @can('view-customer-data')
                <a href="{{ route('admin.stock-alerts.index') }}" @class(['active' => request()->routeIs('admin.stock-alerts.*')])>Alertes stock</a>
            @endcan
            @can('manage-commerce-settings')
                <a href="{{ route('admin.commerce.settings') }}" @class(['active' => request()->routeIs('admin.commerce.*')])>Commerce</a>
            @endcan
            @canany(['manage-catalog', 'review-enrichment'])
                <div class="nav-group">Catalogue</div>
            @endcanany
            @can('manage-catalog')
                <a href="{{ route('admin.products.index') }}" @class(['active' => request()->routeIs('admin.products.*')])>Produits</a>
                <a href="{{ route('admin.brands.index') }}" @class(['active' => request()->routeIs('admin.brands.*')])>Marques</a>
                <a href="{{ route('admin.categories.index') }}" @class(['active' => request()->routeIs('admin.categories.*')])>Catégories</a>
            @endcan
            @can('review-enrichment')
                <a href="{{ route('admin.enrichment.index') }}" @class(['active' => request()->routeIs('admin.enrichment.*')])>Enrichissement IA</a>
            @endcan
            @canany(['manage-search', 'view-demand'])
                <div class="nav-group">Recherche</div>
            @endcanany
            @can('manage-search')
                <a href="{{ route('admin.search.synonyms') }}" @class(['active' => request()->routeIs('admin.search.*')])>Synonymes</a>
            @endcan
            @can('view-demand')
                <a href="{{ route('admin.demand.index') }}" @class(['active' => request()->routeIs('admin.demand.*')])>Demande</a>
            @endcan
            <div class="nav-group">Boutique</div>
            <a href="{{ route('home') }}" target="_blank" rel="noopener">Voir le site</a>
        </nav>
        <form method="POST" action="{{ route('admin.logout') }}" class="logout">
            @csrf
            <button type="submit" class="btn">Déconnexion</button>
        </form>
    </aside>
    <main class="main">
        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-error">{{ session('error') }}</div>
        @endif
        @yield('content')
    </main>
</div>
<script>
    // Sur téléphone, le menu défile horizontalement : garder la page courante visible.
    document.querySelector('.sidebar a.active')?.scrollIntoView({ inline: 'center', block: 'nearest' });
</script>
@stack('scripts')
</body>
</html>
