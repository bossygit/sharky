<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | LLM default provider
    |--------------------------------------------------------------------------
    |
    | Values: deepseek, nvidia
    |
    */

    'llm' => [
        'provider' => env('LLM_PROVIDER', 'deepseek'),

        'deepseek' => [
            'api_key' => env('DEEPSEEK_API_KEY'),
            'base_url' => env('DEEPSEEK_BASE_URL', 'https://api.deepseek.com/v1'),
            'model' => env('DEEPSEEK_MODEL_CHAT', 'deepseek-chat'),
            'timeout' => (int) env('DEEPSEEK_TIMEOUT', 60),
            'max_retries' => (int) env('DEEPSEEK_MAX_RETRIES', 5),
        ],

        'nvidia' => [
            'api_key' => env('NVIDIA_API_KEY'),
            // « ?: » : une ligne vide dans le .env (« NVIDIA_BASE_URL= ») vaut chaîne vide, pas
            // null ; sans cela, elle remplaçait l'URL par défaut et cassait le client.
            'base_url' => env('NVIDIA_BASE_URL') ?: 'https://integrate.api.nvidia.com/v1',
            // Modèle du catalogue build.nvidia.com (l'ancien défaut, google/gemma-4-31b-it, n'y
            // figure plus).
            'model' => env('NVIDIA_MODEL_CHAT') ?: 'nvidia/nemotron-3.5-super-vl-120b-a12b',
            // Modèles à raisonnement (Nemotron…) : false = réponse directe, environ 5 fois plus
            // rapide sur une fiche (6,7 s contre 33 s mesurés en production). Non défini :
            // comportement par défaut du modèle, rien n'est envoyé.
            'enable_thinking' => env('NVIDIA_ENABLE_THINKING'),
            'timeout' => (int) env('NVIDIA_TIMEOUT', 60),
            'max_retries' => (int) env('NVIDIA_MAX_RETRIES', 5),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Web search
    |--------------------------------------------------------------------------
    */

    'websearch' => [
        'provider' => env('WEBSEARCH_PROVIDER', 'brave'),
        'brave' => [
            'api_key' => env('BRAVE_SEARCH_API_KEY'),
            'base_url' => env('BRAVE_SEARCH_BASE_URL', 'https://api.search.brave.com/res/v1/web/search'),
            'timeout' => (int) env('BRAVE_SEARCH_TIMEOUT', 20),
        ],
        'max_sources' => (int) env('ENRICHMENT_MAX_SOURCES', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Fields
    |--------------------------------------------------------------------------
    */

    'fields' => [
        'description_html',
        'features',
        'faqs',
        'meta_title',
        'meta_description',
    ],

];
