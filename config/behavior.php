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
    | Paramètres d'URL conservés dans le tracking ; tous les autres sont retirés
    | (données personnelles, jetons, identifiants…).
    */
    'url_query_whitelist' => [
        'q', 'categorie', 'tri', 'page',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
    ],
];
