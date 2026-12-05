<?php

declare(strict_types=1);

return [
    /*
    | Cookie visiteur anonyme (identifiant de session de navigation, UUID v4).
    */
    'visitor_cookie' => [
        'name' => 'nasande_sid',
        'lifetime_days' => (int) env('BEHAVIOR_VISITOR_COOKIE_DAYS', 30),
    ],

    /*
    | Beacon client (/api/behavior/beacon) : seuls ces types d'événements sont
    | acceptés, avec pour chacun les champs numériques autorisés et leurs bornes.
    */
    'beacon' => [
        'max_body_bytes' => 16_384,
        'per_minute' => 60,
        'events' => [
            'rage_click' => ['x' => [0, 20_000], 'y' => [0, 20_000]],
            'scroll_depth' => ['percent' => [0, 100]],
            'time_on_page' => ['ms' => [0, 86_400_000]],
        ],
    ],

    /*
    | Géographie (TRK-02) : le marché cible est une donnée de configuration ; le pays
    | n'est enregistré que s'il est réellement connu (en-tête pays d'un CDN de confiance,
    | ex. CF-IPCountry derrière Cloudflare). Sinon : NULL = inconnu.
    */
    'market' => env('BEHAVIOR_MARKET', 'CG'),
    'geo' => [
        'country_header' => env('BEHAVIOR_COUNTRY_HEADER'), // ex. "CF-IPCountry" ; vide = pas de détection
    ],

    /*
    | Conservation des données comportementales (en jours) — appliquée par
    | `php artisan behavior:prune --force`. DURÉES À VALIDER (métier + juridique) avant
    | de planifier la commande : elle n'est pas planifiée par défaut.
    */
    'retention_days' => [
        'behavior_events' => (int) env('BEHAVIOR_RETENTION_EVENTS_DAYS', 180),
        'search_logs' => (int) env('BEHAVIOR_RETENTION_SEARCH_DAYS', 365),
        'visitor_sessions' => (int) env('BEHAVIOR_RETENTION_SESSIONS_DAYS', 400),
        'domain_events' => (int) env('BEHAVIOR_RETENTION_DOMAIN_EVENTS_DAYS', 365),
    ],

    /*
    | Paramètres d'URL conservés dans le tracking ; tous les autres sont retirés
    | (données personnelles, jetons, identifiants…).
    */
    'url_query_whitelist' => [
        'q', 'categorie', 'tri', 'page',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
    ],
];
