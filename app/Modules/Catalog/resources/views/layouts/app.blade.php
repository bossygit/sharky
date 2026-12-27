<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#85CED1">

    <title>@yield('title', config('app.name'))</title>
    <meta name="description" content="@yield('meta_description', 'Boutique en ligne nasande.cg — cosmétique, parapharmacie et soin au Congo-Brazzaville. Livraison à Brazzaville.')">
    <meta name="robots" content="@yield('robots', 'index, follow, max-image-preview:large')">

    <link rel="canonical" href="@yield('canonical', url()->current())">

    {{-- OpenGraph --}}
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:title" content="@yield('og_title', config('app.name'))">
    <meta property="og:description" content="@yield('og_description', 'Boutique nasande.cg')">
    <meta property="og:url" content="{{ url()->current() }}">
    @hasSection('og_image')
        <meta property="og:image" content="@yield('og_image')">
    @endif
    <meta property="og:locale" content="fr_CG">

    {{-- Twitter --}}
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="@yield('og_title', config('app.name'))">
    <meta name="twitter:description" content="@yield('og_description', 'Boutique nasande.cg')">
    @hasSection('og_image')
        <meta name="twitter:image" content="@yield('og_image')">
    @endif

    <link rel="icon" type="image/svg+xml" href="/favicon.svg">

    {{-- Titres : Bodoni Moda (licence OFL, public/fonts), hébergée ici : pas d'appel à Google Fonts (CSP font-src 'self'). --}}
    <link rel="preload" href="/fonts/bodoni-moda-latin-500-normal.woff2" as="font" type="font/woff2" crossorigin>

    <style>
        @font-face { font-family: "Bodoni Moda"; src: url("/fonts/bodoni-moda-latin-500-normal.woff2") format("woff2"); font-weight: 500; font-style: normal; font-display: swap; }
        @font-face { font-family: "Bodoni Moda"; src: url("/fonts/bodoni-moda-latin-500-italic.woff2") format("woff2"); font-weight: 500; font-style: italic; font-display: swap; }

        /*
         * Palette : PANTONE 14-4812 Aqua Splash (#85CED1) et 14-4807 Surf Spray (#B4C8C2).
         * Trop claires pour du texte (contraste < 2:1 sur blanc) : elles servent de fonds et d'accents ;
         * le texte et les boutons utilisent des teintes profondes de la même famille (contraste ≥ 5,8:1).
         */
        :root {
            --aqua: #85CED1;          /* Aqua Splash */
            --surf: #B4C8C2;          /* Surf Spray */
            --mist: #E0F3F3;          /* Aqua Splash à 25 % */
            --foam: #ECF1F0;          /* Surf Spray à 25 % */
            --ink: #0E3B3D;           /* titres, pied de page (12,6:1 sur blanc) */
            --deep: #1F6F72;          /* liens, focus (5,9:1) */
            --wa: #0A6F64;            /* bouton WhatsApp (6,0:1 avec le blanc) */
            --wa-hover: #085A51;
            --text: #1C2B2C;
            --muted: #5A6B6B;         /* 5,6:1 sur blanc */
            --line: #D5E1DE;
            --danger: #A63A2B;
            --danger-bg: #FBECE8;
            --c-bg: #ffffff; --c-text: var(--text); --c-muted: var(--muted); --c-primary: var(--deep);
            --c-accent: var(--aqua); --c-border: var(--line); --c-success: var(--wa); --c-danger: var(--danger);
            --r-sm: 6px; --r-md: 12px; --r-lg: 20px;
            --shadow-md: 0 10px 30px -12px rgba(14, 59, 61, .25);
            --container: 1240px;
            --serif: "Bodoni Moda", "Bodoni 72", Didot, "Didot LT STD", Georgia, serif;
            --sans: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        }
        * { box-sizing: border-box; }
        html { font-size: 16px; -webkit-text-size-adjust: 100%; }
        body { margin: 0; font-family: var(--sans); color: var(--text); background: #fff; line-height: 1.55; }
        a { color: var(--deep); text-decoration: none; }
        a:hover { text-decoration: underline; text-underline-offset: 3px; }
        :focus-visible { outline: 3px solid var(--deep); outline-offset: 2px; border-radius: var(--r-sm); }
        img { max-width: 100%; height: auto; display: block; }
        picture { display: contents; }
        h1, h2, h3, h4 { margin: 0 0 .5em; line-height: 1.15; color: var(--ink); }
        h1, h2 { font-family: var(--serif); font-weight: 500; letter-spacing: -.01em; }
        h1 { font-size: clamp(1.9rem, 1.2rem + 2.4vw, 2.75rem); }
        h2 { font-size: clamp(1.5rem, 1.15rem + 1.2vw, 2.1rem); }
        h3 { font-size: 1.1rem; }
        .muted { color: var(--muted); }
        .eyebrow { font-size: .74rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--deep); margin: 0 0 .75rem; }
        .container { max-width: var(--container); margin: 0 auto; padding-inline: 1.25rem; }
        .page { padding-block: 2rem 3rem; }
        .skip-link { position: absolute; left: -10000px; top: auto; }
        .skip-link:focus { left: 1rem; top: 1rem; background: #fff; padding: .5rem 1rem; z-index: 100; box-shadow: var(--shadow-md); }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); border: 0; }

        /* Formulaires */
        input[type="search"], input[type="number"], input[type="text"], input[type="tel"], input[type="email"], textarea, select {
            font: inherit; color: var(--text); background: #fff; border: 1px solid var(--surf); border-radius: var(--r-sm); padding: .6rem .75rem;
        }
        input:focus-visible, textarea:focus-visible, select:focus-visible { outline: 2px solid var(--deep); outline-offset: 0; border-color: var(--deep); }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; padding: .55rem 1rem; border: 1.5px solid var(--ink); border-radius: 999px; background: #fff; color: var(--ink); font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn:hover { background: var(--foam); text-decoration: none; }
        .btn-lg { padding: .85rem 1.4rem; }

        /* Bandeau et en-tête */
        .topbar { background: var(--aqua); color: var(--ink); font-size: .85rem; }
        .topbar .container { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding-block: .45rem; }
        .topbar p { margin: 0; }
        .topbar a { color: var(--ink); font-weight: 600; }
        .site-header { background: #fff; position: sticky; top: 0; z-index: 50; border-bottom: 1px solid var(--line); }
        .site-header .bar { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 1.5rem; padding-block: .85rem; }
        .brand { font-family: var(--serif); font-weight: 500; font-size: 1.85rem; line-height: 1; color: var(--ink); letter-spacing: -.02em; }
        .brand span { color: var(--deep); font-style: italic; font-size: .7em; }
        .brand:hover { text-decoration: none; }
        .search-wrap { position: relative; max-width: 560px; width: 100%; justify-self: center; }
        .search-wrap input { width: 100%; padding: .7rem 1rem .7rem 2.6rem; border-radius: 999px; background: var(--foam) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='18' height='18' fill='none' stroke='%231F6F72' stroke-width='2' stroke-linecap='round' viewBox='0 0 24 24'%3E%3Ccircle cx='11' cy='11' r='7'/%3E%3Cpath d='m20 20-3.5-3.5'/%3E%3C/svg%3E") no-repeat 1rem 50%; border-color: transparent; }
        .search-wrap input:focus-visible { background-color: #fff; }
        #search-suggest { position: absolute; top: calc(100% + .35rem); left: 0; right: 0; background: #fff; border: 1px solid var(--line); border-radius: var(--r-md); box-shadow: var(--shadow-md); z-index: 60; padding: .5rem .9rem; }
        #search-suggest:empty { display: none; }
        .cart-link { display: inline-flex; align-items: center; gap: .45rem; color: var(--ink); font-weight: 600; }
        .cart-link svg { width: 22px; height: 22px; }
        .cart-count { min-width: 1.4rem; height: 1.4rem; padding: 0 .35rem; border-radius: 999px; background: var(--aqua); color: var(--ink); font-size: .78rem; display: inline-grid; place-items: center; }
        @media (max-width: 720px) {
            .topbar .container { justify-content: center; text-align: center; }
            .topbar .topbar-note { display: none; }
            .site-header .bar { grid-template-columns: 1fr auto; gap: .75rem 1rem; padding-block: .7rem; }
            .search-wrap { grid-column: 1 / -1; grid-row: 2; max-width: none; }
            .brand { font-size: 1.6rem; }
        }

        /* Accueil */
        .hero { background: var(--foam); overflow: hidden; }
        .hero .container { position: relative; z-index: 0; display: grid; grid-template-columns: minmax(0, 1.15fr) minmax(0, .85fr); gap: 3rem; align-items: center; padding-block: 3.5rem 4rem; }
        .hero h1 { font-size: clamp(2.2rem, 1.3rem + 3vw, 3.6rem); line-height: 1.04; margin-bottom: 1.1rem; }
        .hero h1 em { font-style: italic; color: var(--deep); }
        .hero-lead { font-size: 1.1rem; max-width: 34rem; margin: 0 0 1.75rem; }
        .chips { display: flex; flex-wrap: wrap; gap: .5rem; list-style: none; padding: 0; margin: 0; }
        .chips a { display: inline-block; padding: .45rem .95rem; border-radius: 999px; background: #fff; border: 1px solid var(--surf); color: var(--ink); font-size: .92rem; }
        .chips a:hover { border-color: var(--deep); text-decoration: none; }
        .chat { position: relative; margin: 0; padding: 1.25rem; border-radius: 28px; background: #fff; box-shadow: var(--shadow-md); max-width: 420px; justify-self: end; width: 100%; }
        .chat::before { content: ""; position: absolute; z-index: -1; inset: -18% -30% -22% -12%; border-radius: 50%; background: var(--aqua); opacity: .55; }
        .chat-head { display: flex; align-items: center; gap: .75rem; padding-bottom: .9rem; margin-bottom: 1rem; border-bottom: 1px solid var(--line); }
        .chat-avatar { width: 2.6rem; height: 2.6rem; border-radius: 50%; background: var(--ink); color: var(--aqua); display: grid; place-items: center; font-family: var(--serif); font-size: 1.35rem; font-style: italic; }
        .chat-head strong { display: block; color: var(--ink); }
        .chat-head small { color: var(--muted); }
        .bubble { position: relative; max-width: 88%; padding: .7rem .9rem; border-radius: 16px; font-size: .93rem; line-height: 1.45; margin-bottom: .6rem; }
        .bubble.out { margin-left: auto; background: var(--mist); border: 1px solid var(--aqua); border-bottom-right-radius: 4px; color: var(--ink); }
        .bubble.in { background: var(--foam); border: 1px solid var(--surf); border-bottom-left-radius: 4px; }
        .bubble .field { color: var(--muted); }
        .chat-line { display: block; }
        .chat-ticks { display: block; width: 18px; height: 10px; margin: .3rem 0 0 auto; color: var(--deep); }
        .chat-reply { position: relative; }
        .chat-typing { position: absolute; left: 0; top: 0; display: flex; gap: .3rem; padding: .85rem 1rem; border-radius: 16px; border-bottom-left-radius: 4px; background: var(--foam); border: 1px solid var(--surf); opacity: 0; }
        .chat-typing i { width: .45rem; height: .45rem; border-radius: 50%; background: var(--deep); }
        /* Conversation animée : opacité et déplacement seulement, la place est réservée (aucun saut de page). */
        .chat.is-waiting :is(.bubble, .chat-line, .chat-ticks) { opacity: 0; }
        .chat.is-playing :is(.bubble, .chat-line, .chat-ticks) { animation: chat-in .45s cubic-bezier(.2, .8, .3, 1) var(--at, 0s) backwards; }
        .chat.is-playing .chat-line:nth-child(1) { --at: .35s; }
        .chat.is-playing .chat-line:nth-child(2) { --at: 1.05s; }
        .chat.is-playing .chat-line:nth-child(3) { --at: 1.75s; }
        .chat.is-playing .chat-line:nth-child(4) { --at: 2.2s; }
        .chat.is-playing .chat-ticks { --at: 2.8s; }
        .chat.is-playing .bubble.in { --at: 4.7s; }
        .chat.is-playing .chat-typing { animation: chat-typing 1.5s linear 3.2s; }
        .chat.is-playing .chat-typing i { animation: chat-dot .75s ease-in-out 3.2s 2; }
        .chat.is-playing .chat-typing i:nth-child(2) { animation-delay: 3.32s; }
        .chat.is-playing .chat-typing i:nth-child(3) { animation-delay: 3.44s; }
        @keyframes chat-in { from { opacity: 0; transform: translateY(10px); } }
        @keyframes chat-typing { 0%, 100% { opacity: 0; } 12%, 90% { opacity: 1; } }
        @keyframes chat-dot { 50% { transform: translateY(-4px); opacity: .5; } }
        .chat figcaption { margin-top: .9rem; font-size: .85rem; color: var(--muted); }
        @media (max-width: 900px) {
            .hero .container { grid-template-columns: minmax(0, 1fr); gap: 2.25rem; padding-block: 2.25rem 2.75rem; }
            .chat { justify-self: stretch; max-width: none; }
            /* Rayons phares : une ligne qui défile au doigt plutôt que quatre lignes de pastilles. */
            .chips { flex-wrap: nowrap; overflow-x: auto; margin-inline: -1.25rem; padding: 0 1.25rem .25rem; scrollbar-width: none; }
            .chips::-webkit-scrollbar { display: none; }
            .chips a { white-space: nowrap; }
            .chat::before { inset: 30% -40% -30% 20%; }
        }
        .section { padding-block: 3rem 1rem; }
        .section-head { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
        .section-head h2 { margin: 0; }
        .section-head p { margin: 0; color: var(--muted); }

        /* Index des rayons, groupés par lettre */
        .aisles { display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: 2rem 2.5rem; }
        .aisle-group h3 { margin: 0; font-size: 1.35rem; }
        .aisle-group h3 a { display: flex; justify-content: space-between; gap: .5rem; padding-bottom: .5rem; border-bottom: 1px solid var(--line); color: var(--ink); }
        .aisle-group h3 a::after { content: "→"; color: var(--deep); transition: transform .15s; }
        .aisle-group h3 a:hover { text-decoration: none; color: var(--deep); }
        .aisle-group h3 a:hover::after { transform: translateX(3px); }
        .aisle-group ul { list-style: none; margin: .35rem 0 0; padding: 0; display: flex; flex-wrap: wrap; column-gap: 1.1rem; }
        .aisle-group ul a { display: inline-block; padding: .4rem 0; color: var(--text); font-size: .95rem; }
        .listing-head .chips { margin-top: 1rem; }

        /* Marques */
        .brand-list { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; align-items: baseline; gap: .35rem 0; font-family: var(--serif); font-size: clamp(1.2rem, 1rem + .6vw, 1.55rem); }
        .brand-list li:not(:last-child)::after { content: "·"; color: var(--aqua); margin: 0 .7rem; }
        .brand-list a { color: var(--ink); }

        /* Cartes produits */
        .product-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 2rem 1.5rem; }
        .product-card { display: flex; flex-direction: column; background: transparent; }
        .product-card .thumb { position: relative; aspect-ratio: 1 / 1; border-radius: var(--r-md); background: var(--foam); display: flex; align-items: center; justify-content: center; overflow: hidden; }
        .product-card .thumb img { width: 100%; height: 100%; object-fit: contain; padding: 12%; mix-blend-mode: multiply; transition: transform .25s ease; }
        .product-card:hover .thumb img { transform: scale(1.04); }
        .product-card .no-image { font-family: var(--serif); font-style: italic; color: var(--deep); font-size: 1.1rem; }
        .product-card .tag-out { position: absolute; left: .6rem; top: .6rem; padding: .15rem .55rem; border-radius: 999px; background: #fff; color: var(--danger); font-size: .75rem; font-weight: 600; }
        .product-card .body { padding: .8rem .15rem 0; display: flex; flex-direction: column; gap: .2rem; flex: 1; }
        .product-card .brand-name { font-size: .72rem; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; color: var(--deep); }
        .product-card .title { font-size: .98rem; font-weight: 500; line-height: 1.35; margin: 0; }
        .product-card .title a { color: var(--text); }
        .product-card .price { margin: auto 0 0; padding-top: .35rem; font-weight: 700; color: var(--ink); }
        @media (max-width: 560px) {
            .product-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.5rem .9rem; }
            .product-card .title { font-size: .92rem; }
        }

        /* Fiche produit */
        .breadcrumb { font-size: .85rem; color: var(--muted); padding-top: 1.25rem; }
        .breadcrumb ol { list-style: none; padding: 0; margin: 0; display: flex; flex-wrap: wrap; gap: .25rem; }
        .breadcrumb li:not(:last-child)::after { content: "/"; color: var(--surf); margin-left: .4rem; }
        .product-detail { display: grid; grid-template-columns: 1fr; gap: 2.5rem; padding-block: 1.75rem 2.5rem; }
        @media (min-width: 820px) { .product-detail { grid-template-columns: minmax(0, 1.05fr) minmax(0, .95fr); gap: 3.5rem; } }
        /* Fond Surf Spray sur le cadre, photo en « multiply » : le blanc des packshots se fond dans le cadre. */
        .gallery-main { border-radius: var(--r-lg); background: var(--foam); }
        .gallery-main img { width: 100%; aspect-ratio: 1 / 1; object-fit: contain; padding: 8%; mix-blend-mode: multiply; }
        .product-gallery .thumbs { display: grid; grid-template-columns: repeat(4, 1fr); gap: .6rem; margin-top: .6rem; }
        .product-gallery .thumb-frame { display: block; border-radius: var(--r-sm); background: var(--foam); }
        .product-gallery .thumb-frame img { aspect-ratio: 1; object-fit: contain; padding: .4rem; mix-blend-mode: multiply; }
        @media (min-width: 820px) { .product-gallery { position: sticky; top: 6.5rem; align-self: start; } }
        .product-meta .sku { font-size: .88rem; margin: 0 0 1rem; }
        .product-description { margin-top: 2.25rem; }
        .product-cats { margin-top: 1.75rem; font-size: .9rem; }
        .product-meta .brand-name { font-size: .78rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--deep); margin: 0 0 .6rem; }
        .product-meta h1 { margin-bottom: .6rem; }
        .product-meta .short-description { color: var(--text); }
        .product-meta .price-block { display: flex; align-items: center; flex-wrap: wrap; gap: .75rem; font-size: 1.9rem; color: var(--ink); font-weight: 700; margin: 1.25rem 0; }
        .badge { display: inline-block; padding: .2rem .7rem; border-radius: 999px; font-size: .8rem; font-weight: 600; background: var(--mist); color: var(--wa); }
        .badge.out { background: var(--danger-bg); color: var(--danger); }
        .badge.on-order { background: var(--foam); color: var(--ink); box-shadow: inset 0 0 0 1px var(--surf); }
        .lead-time { display: flex; gap: .5rem; align-items: flex-start; margin: 0 0 1rem; padding: .75rem .9rem; border-radius: 12px; background: var(--mist); color: var(--ink); font-size: .95rem; }
        .lead-time svg { flex: none; margin-top: .15rem; color: var(--deep); }
        .lead-time strong { font-weight: 700; white-space: nowrap; }
        .buy-form { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-top: 1.25rem; padding-top: 1.25rem; border-top: 1px solid var(--line); }
        .buy-form .qty { display: flex; align-items: center; gap: .6rem; flex-basis: 100%; }
        .buy-form .qty input { width: 4.5rem; text-align: center; }
        .buy-bar-price { display: none; }
        .buy-note { display: flex; gap: .5rem; align-items: flex-start; margin-top: 1rem; font-size: .9rem; color: var(--muted); }
        .buy-note svg { flex: none; margin-top: .15rem; color: var(--deep); }
        /* Commande par WhatsApp : bleu-vert profond, contraste 6,0:1 avec le blanc. */
        .btn-whatsapp { display: inline-flex; align-items: center; justify-content: center; gap: .55rem; padding: .7rem 1.35rem; background: var(--wa); color: #fff; border: 0; border-radius: 999px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn-whatsapp:hover { background: var(--wa-hover); color: #fff; text-decoration: none; }
        .btn-whatsapp svg { width: 20px; height: 20px; flex: none; }
        .btn-whatsapp-lg { padding: .95rem 1.6rem; font-size: 1.05rem; }
        .stock-alert { margin-top: 1.25rem; padding: 1.25rem; border-radius: var(--r-md); border: 1.5px solid var(--surf); background: #fff; }
        .stock-alert-title { display: flex; align-items: center; gap: .5rem; margin: 0 0 .75rem; color: var(--ink); }
        .stock-alert-row { display: flex; flex-wrap: wrap; gap: .5rem; }
        .stock-alert-row input[type="tel"] { flex: 1 1 14rem; min-width: 0; }
        .stock-alert-trap { position: absolute; left: -9999px; width: 1px; height: 1px; opacity: 0; }
        .stock-alert-note { margin: .6rem 0 0; font-size: .85rem; }
        .stock-alert-error { margin: .5rem 0 0; color: var(--danger); font-size: .9rem; }
        .stock-alert-done { margin: 0; padding: .75rem 1rem; border-radius: var(--r-sm); background: var(--foam); color: var(--ink); }
        .whatsapp-request { margin-top: 1.25rem; padding: 1.25rem; border-radius: var(--r-md); background: var(--foam); }
        .whatsapp-request p { margin: 0 0 .85rem; }
        .product-meta section h2, .product-features h2 { font-size: 1.45rem; margin-bottom: .6rem; }
        .product-features { margin-top: 2rem; }
        .product-features ul { list-style: none; margin: .5rem 0 0; padding: 0; }
        .product-features li { position: relative; padding: .45rem 0 .45rem 2rem; border-bottom: 1px solid var(--line); }
        .product-features li::before { content: ""; position: absolute; left: 0; top: .62rem; width: 1.2rem; height: 1.2rem; border-radius: 50%; background: var(--mist) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' fill='none' stroke='%231F6F72' stroke-width='3' stroke-linecap='round' stroke-linejoin='round' viewBox='0 0 24 24'%3E%3Cpath d='m5 12 5 5 9-10'/%3E%3C/svg%3E") no-repeat center; }
        .product-faq { padding-bottom: 3rem; }
        .product-faq h2 { margin: 0 0 1rem; }
        .product-faq details { border-radius: var(--r-md); background: var(--foam); margin-bottom: .6rem; }
        .product-faq summary { cursor: pointer; font-weight: 600; color: var(--ink); padding: 1rem 3rem 1rem 1.15rem; list-style: none; position: relative; }
        .product-faq summary::-webkit-details-marker { display: none; }
        .product-faq summary::after { content: "+"; position: absolute; right: 1.15rem; top: 50%; transform: translateY(-50%); font-family: var(--serif); font-size: 1.5rem; color: var(--deep); transition: transform .2s; }
        .product-faq details[open] summary::after { transform: translateY(-50%) rotate(45deg); }
        .product-faq details p { margin: 0; padding: 0 1.15rem 1.1rem; }

        /* Panier */
        .cart-table { width: 100%; border-collapse: collapse; margin: 1.5rem 0; }
        .cart-table th { text-align: left; font-size: .75rem; letter-spacing: .12em; text-transform: uppercase; color: var(--muted); font-weight: 600; padding: .5rem .5rem .75rem; border-bottom: 1px solid var(--line); }
        .cart-table td { padding: .9rem .5rem; border-bottom: 1px solid var(--line); vertical-align: middle; }
        .cart-table .line-note { display: block; margin-top: .2rem; font-size: .82rem; font-weight: 400; color: var(--muted); }
        .cart-table input[type="number"] { width: 4.5rem; }
        .cart-summary { max-width: 400px; margin-left: auto; padding: 1.5rem; border-radius: var(--r-lg); background: var(--foam); }
        .cart-summary p { margin: 0 0 .5rem; }
        .link-danger { color: var(--danger); background: none; border: 0; cursor: pointer; font: inherit; padding: 0; }
        .qty-form { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
        .qty-form .btn { padding: .4rem .8rem; font-size: .85rem; }
        .cart-total { font-size: 1.3rem; color: var(--ink); }
        .cart-summary .btn-whatsapp { width: 100%; margin-top: .75rem; }
        .cart-note { margin-top: .75rem; font-size: .9rem; }
        /* Jauge vers la livraison offerte (commerce::cart.free-shipping) */
        .ship-progress { margin: 1.25rem 0 1.5rem; padding: 1rem 1.1rem .8rem; border-radius: var(--r-md); background: var(--foam); }
        .drawer-body > .ship-progress { margin: 1rem 1.4rem .25rem; }
        .ship-progress-text { margin: 0 0 .85rem; font-size: .92rem; line-height: 1.4; color: var(--ink); }
        .ship-check { display: inline-block; vertical-align: -4px; margin-right: .3rem; width: 18px; height: 18px; padding: 2px; border-radius: 50%; background: var(--ink); color: #fff; }
        .ship-track { position: relative; height: 8px; margin: 0 14px 0 0; border-radius: 999px; background: #fff; box-shadow: inset 0 0 0 1px var(--line); }
        .ship-fill { position: relative; height: 100%; width: var(--p); min-width: 8px; border-radius: inherit; background: linear-gradient(90deg, var(--aqua), var(--deep)); animation: ship-grow 1.1s cubic-bezier(.22, 1, .36, 1) both; }
        @keyframes ship-grow { from { width: var(--from, 0%); } }
        .ship-truck { position: absolute; right: -16px; top: 50%; width: 30px; height: 24px; margin-top: -19px; color: var(--ink); animation: ship-bob .5s ease-in-out 3 alternate; }
        .ship-truck svg { width: 100%; height: 100%; display: block; }
        @keyframes ship-bob { to { transform: translateY(-2px) rotate(-2deg); } }
        .ship-scale { display: flex; justify-content: space-between; margin-top: .45rem; font-size: .72rem; letter-spacing: .04em; color: var(--muted); }
        .ship-progress.is-free { background: linear-gradient(135deg, var(--foam), #d9f0ef); }
        .ship-progress.is-free .ship-fill { background: linear-gradient(90deg, var(--aqua), var(--wa)); }
        .ship-progress.is-free .ship-truck { color: var(--wa); animation: ship-arrive .6s cubic-bezier(.3, 1.6, .5, 1) 1s both; }
        @keyframes ship-arrive { 0% { transform: translateX(0); } 50% { transform: translateX(3px) scale(1.18); } 100% { transform: none; } }
        @media (prefers-reduced-motion: reduce) { .ship-fill, .ship-truck, .ship-progress.is-free .ship-truck { animation: none; } }
        .notice { padding: .75rem 1rem; border-radius: var(--r-sm); background: var(--mist); color: var(--ink); }
        .notice-error { background: var(--danger-bg); color: var(--danger); }
        .empty-state { padding: 2.5rem; border-radius: var(--r-lg); background: var(--foam); text-align: center; }
        .empty-state p { font-family: var(--serif); font-size: 1.5rem; color: var(--ink); margin: 0 0 1rem; }

        /* Listes : rayon, marque, recherche */
        .listing-head { margin-bottom: 2rem; padding-bottom: 1.25rem; border-bottom: 1px solid var(--line); }
        .listing-head h1 { margin-bottom: .35rem; }
        .listing-desc { max-width: 65ch; }
        .listing-count { margin: .5rem 0 0; font-size: .74rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--deep); }
        @media (max-width: 640px) {
            .cart-table thead { display: none; }
            .cart-table tr { display: grid; grid-template-columns: 1fr auto; gap: .35rem 1rem; padding: .9rem 0; border-bottom: 1px solid var(--line); }
            .cart-table td { border: 0; padding: 0; }
            .cart-table td:first-child { grid-column: 1 / -1; font-weight: 600; }
        }

        /* Panneau latéral du panier (nasande-cart-drawer.js) */
        .cart-drawer { position: fixed; inset: 0; z-index: 900; }
        .cart-drawer[hidden] { display: none; }
        .drawer-overlay { position: absolute; inset: 0; background: rgba(14, 59, 61, .38); backdrop-filter: blur(3px); opacity: 0; transition: opacity .35s ease; }
        .drawer-panel { position: absolute; top: 0; right: 0; bottom: 0; width: min(420px, 92vw); display: flex; flex-direction: column; background: #fff; box-shadow: -24px 0 60px -20px rgba(14, 59, 61, .35); border-radius: var(--r-lg) 0 0 var(--r-lg); transform: translateX(105%); transition: transform .45s cubic-bezier(.22, 1, .36, 1); }
        .cart-drawer.is-open .drawer-overlay { opacity: 1; }
        .cart-drawer.is-open .drawer-panel { transform: translateX(0); }
        .drawer-head { display: flex; align-items: center; justify-content: space-between; padding: 1.25rem 1.4rem; border-bottom: 1px solid var(--line); }
        .drawer-head h2 { margin: 0; font-size: 1.5rem; color: var(--ink); }
        .drawer-close { width: 2.4rem; height: 2.4rem; display: grid; place-items: center; border: 0; border-radius: 50%; background: var(--foam); color: var(--ink); cursor: pointer; transition: transform .25s ease, background .2s ease; }
        .drawer-close:hover { background: var(--aqua); transform: rotate(90deg); }
        .drawer-close svg { width: 18px; height: 18px; }
        .drawer-content { flex: 1; overflow-y: auto; overscroll-behavior: contain; }
        .drawer-body { display: flex; flex-direction: column; min-height: 100%; }
        .drawer-loading { display: grid; place-items: center; padding: 4rem 1rem; }
        .drawer-loading span { width: 2rem; height: 2rem; border-radius: 50%; border: 3px solid var(--foam); border-top-color: var(--deep); animation: drawer-spin .8s linear infinite; }
        @keyframes drawer-spin { to { transform: rotate(360deg); } }
        .drawer-lines { list-style: none; margin: 0; padding: .5rem 1.4rem; }
        .drawer-line { display: grid; grid-template-columns: 64px 1fr auto; gap: .9rem; align-items: start; padding: 1rem 0; border-bottom: 1px solid var(--line); }
        .cart-drawer.is-open .drawer-line { animation: drawer-line-in .45s cubic-bezier(.22, 1, .36, 1) both; animation-delay: calc(.12s + var(--i, 0) * .06s); }
        @keyframes drawer-line-in { from { opacity: 0; transform: translateX(24px); } }
        .drawer-content.is-refresh .drawer-line { animation: none; }
        .drawer-thumb { width: 64px; height: 64px; border-radius: var(--r-md); background: var(--foam); overflow: hidden; display: block; }
        .drawer-thumb img { width: 100%; height: 100%; object-fit: contain; }
        .drawer-title { display: block; font-weight: 600; color: var(--ink); line-height: 1.3; }
        .drawer-qty { display: inline-flex; align-items: center; gap: .15rem; margin-top: .5rem; border: 1px solid var(--line); border-radius: 999px; padding: .1rem; }
        .drawer-qty form { margin: 0; }
        .drawer-qty button { width: 1.9rem; height: 1.9rem; border: 0; border-radius: 50%; background: transparent; color: var(--ink); font: inherit; font-size: 1.1rem; cursor: pointer; }
        .drawer-qty button:hover { background: var(--foam); }
        .drawer-qty span { min-width: 1.6rem; text-align: center; font-weight: 600; }
        .drawer-side { display: flex; flex-direction: column; align-items: flex-end; gap: .4rem; white-space: nowrap; }
        .drawer-side form { margin: 0; }
        .drawer-side .link-danger { font-size: .85rem; }
        .drawer-body.is-busy .drawer-lines, .drawer-body.is-busy .drawer-summary { opacity: .55; pointer-events: none; transition: opacity .2s; }
        .drawer-error { margin: .75rem 1.4rem 0; }
        .drawer-summary { margin-top: auto; padding: 1.25rem 1.4rem 1.5rem; background: var(--foam); }
        .drawer-summary p { display: flex; justify-content: space-between; margin: 0 0 .4rem; }
        .drawer-summary .cart-total { margin: .6rem 0 1rem; }
        .drawer-summary .btn-whatsapp, .drawer-cta { width: 100%; }
        .drawer-link { display: block; margin-top: .85rem; text-align: center; font-weight: 600; }
        .drawer-empty { margin: auto; padding: 3rem 1.5rem; text-align: center; color: var(--muted); }
        .drawer-empty svg { width: 56px; height: 56px; color: var(--aqua); }
        .buy-form .btn.is-added { background: var(--ink); border-color: var(--ink); color: #fff; }
        .cart-toast { position: fixed; left: 50%; bottom: 1.5rem; z-index: 950; max-width: 90vw; padding: .75rem 1.2rem; border-radius: 999px; background: var(--ink); color: #fff; font-weight: 600; box-shadow: var(--shadow-md); transform: translate(-50%, 1rem); opacity: 0; transition: opacity .25s ease, transform .25s ease; pointer-events: none; }
        .cart-toast.is-visible { opacity: 1; transform: translate(-50%, 0); }
        .cart-toast.is-error { background: var(--danger); }
        /* Fiche produit sur mobile : le bouton d'achat reste visible en bas de l'écran pendant le défilement. */
        @media (max-width: 819.98px) {
            .buy-bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 40; display: flex; align-items: center; gap: .75rem; padding: .7rem 1rem calc(.7rem + env(safe-area-inset-bottom, 0px)); background: #fff; border-top: 1px solid var(--line); box-shadow: 0 -10px 30px -16px rgba(14, 59, 61, .35); }
            .buy-bar-price { display: block; flex: none; font-size: 1.15rem; font-weight: 700; color: var(--ink); white-space: nowrap; }
            .buy-bar .btn { flex: 1; min-width: 0; padding-inline: .5rem; white-space: nowrap; background: var(--ink); color: #fff; }
            /* La barre ne masque ni la fin de la page ni les messages du panier. */
            .has-buy-bar { padding-bottom: calc(4.75rem + env(safe-area-inset-bottom, 0px)); }
            .has-buy-bar .cart-toast { bottom: calc(5.75rem + env(safe-area-inset-bottom, 0px)); }
        }
        @media (prefers-reduced-motion: reduce) { .drawer-panel, .drawer-overlay { transition: none; } .cart-drawer.is-open .drawer-line { animation: none; } }

        /* Pied de page */
        .site-footer { margin-top: 4rem; background: var(--ink); color: #D3E2DE; font-size: .93rem; }
        .site-footer .container { display: grid; grid-template-columns: 1.3fr 1fr 1fr; gap: 2.5rem; padding-block: 3rem 2rem; }
        .site-footer .brand { color: #fff; font-size: 2rem; }
        .site-footer .brand span { color: var(--aqua); }
        .site-footer h2 { font-family: var(--sans); font-size: .74rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--aqua); margin: 0 0 .9rem; }
        .site-footer p { margin: 0 0 .5rem; }
        .site-footer a { color: #fff; }
        .site-footer ol { margin: 0; padding-left: 1.1rem; }
        .site-footer li { margin-bottom: .35rem; }
        .site-footer .legal { grid-column: 1 / -1; padding-top: 1.5rem; border-top: 1px solid rgba(180, 200, 194, .25); color: var(--surf); font-size: .85rem; }
        @media (max-width: 760px) { .site-footer .container { grid-template-columns: 1fr; gap: 1.75rem; } }

        /* Pagination */
        .pagination { display: flex; gap: .35rem; justify-content: center; padding: 2.5rem 0 1rem; flex-wrap: wrap; list-style: none; }
        .pagination .page-item a, .pagination .page-item span { display: inline-grid; place-items: center; min-width: 2.4rem; height: 2.4rem; padding: 0 .7rem; border: 1px solid var(--line); border-radius: 999px; color: var(--ink); }
        .pagination .page-item a:hover { background: var(--foam); text-decoration: none; }
        .pagination .page-item.active span { background: var(--ink); color: #fff; border-color: var(--ink); }
        .pagination .page-item.disabled span { opacity: .45; }

        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { transition: none !important; } }
    </style>

    <script src="https://unpkg.com/htmx.org@2.0.4" defer></script>
    @stack('head')

    {{-- ORD-02 : pas de Google Analytics sur le tunnel de commande (l'URL /commande/{uuid} donne accès aux données du client). --}}
    @if (($ga4Id = config('services.analytics.ga4_id')) && ! request()->routeIs('checkout.*', 'order.show'))
        <!-- Google Analytics 4 -->
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga4Id }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag() { dataLayer.push(arguments); }
            gtag('js', new Date());
            gtag('config', '{{ $ga4Id }}');

            // Clics WhatsApp : tout élément porteur de data-ga-event (lien, ou bouton d'envoi d'un formulaire).
            // Événements « whatsapp_commande » (fiche produit, panier), « whatsapp_rupture » et « alerte_stock » (produit indisponible).
            document.addEventListener('click', function (e) {
                var el = e.target.closest ? e.target.closest('[data-ga-event]') : null;
                if (!el) return;
                // Formulaire invalide (ex. quantité vide) : il ne part pas, le clic ne compte pas.
                if (el.form && !el.form.checkValidity()) return;
                var params = {};
                try { params = JSON.parse(el.getAttribute('data-ga-params') || '{}'); } catch (err) {}
                var unit = Number(el.getAttribute('data-ga-unit-value'));
                if (unit > 0 && el.form && el.form.elements.quantity) {
                    params.quantity = parseInt(el.form.elements.quantity.value, 10) || 1;
                    params.value = unit * params.quantity;
                }
                gtag('event', el.getAttribute('data-ga-event'), params);
                // Événement ecommerce recommandé GA4 (ex. add_to_cart) : items au format GA4.
                var ecom = el.getAttribute('data-ga-ecommerce');
                if (ecom) {
                    var items = [];
                    try { items = JSON.parse(el.getAttribute('data-ga-items') || '[]'); } catch (err) {}
                    var qtyInput = el.form && el.form.elements.quantity ? parseInt(el.form.elements.quantity.value, 10) || 1 : null;
                    if (qtyInput && items.length === 1) { items[0].quantity = qtyInput; }
                    var value = 0;
                    items.forEach(function (it) { value += (Number(it.price) || 0) * (Number(it.quantity) || 0); });
                    gtag('event', ecom, {
                        currency: el.getAttribute('data-ga-currency') || 'XAF',
                        value: value,
                        items: items
                    });
                }
            });
        </script>
    @endif
</head>
<body class="@yield('body_class')">
    <a class="skip-link" href="#content">Aller au contenu</a>

    @include('catalog::partials.header')

    <main id="content" role="main">
        @yield('breadcrumb')
        @yield('content')
    </main>

    @include('catalog::partials.footer')

    {{-- Panneau latéral du panier : ouvert par le bouton « Panier » de l'en-tête (sauf sur la page panier et la commande). --}}
    @unless (request()->routeIs('cart.show', 'checkout.*', 'order.*'))
        <div class="cart-drawer" id="cart-drawer" data-src="{{ route('cart.drawer') }}" hidden>
            <div class="drawer-overlay" data-drawer-close></div>
            <aside class="drawer-panel" role="dialog" aria-modal="true" aria-labelledby="cart-drawer-title">
                <div class="drawer-head">
                    <h2 id="cart-drawer-title">Votre panier</h2>
                    <button type="button" class="drawer-close" data-drawer-close aria-label="Fermer le panier">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
                    </button>
                </div>
                <div class="drawer-content" aria-live="polite"></div>
            </aside>
        </div>
        <script src="/js/nasande-cart-drawer.js?v={{ filemtime(public_path('js/nasande-cart-drawer.js')) }}" defer></script>
    @endunless

    @stack('jsonld')
    <script src="/js/nasande-track.js" defer></script>
    @stack('scripts')
</body>
</html>
