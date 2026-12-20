<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'analytics' => [
        // Google Analytics 4 measurement ID, ex: G-XXXXXXXXXX
        'ga4_id' => env('ANALYTICS_GA4_ID'),
    ],

    // API WhatsApp Business de Meta (Cloud API) : envoi automatique des alertes « retour en stock ».
    // Vide : les alertes s'envoient à la main depuis l'admin (Ventes → Alertes stock).
    // Le modèle (template) doit être approuvé par Meta, catégorie « Utilitaire », avec deux variables :
    // {{1}} = produit, {{2}} = lien. Voir deploy/README.md.
    'whatsapp_cloud' => [
        'token' => env('WHATSAPP_CLOUD_TOKEN'),
        'phone_number_id' => env('WHATSAPP_CLOUD_PHONE_NUMBER_ID'),
        'stock_alert_template' => env('WHATSAPP_CLOUD_STOCK_ALERT_TEMPLATE', 'retour_en_stock'),
        'language' => env('WHATSAPP_CLOUD_LANGUAGE', 'fr'),
        'api_version' => env('WHATSAPP_CLOUD_API_VERSION', 'v23.0'),
    ],

    // Export Drupal utilisé par `migrate:from-drupal` (dossier relatif à la racine).
    'drupal' => [
        'export_dir' => env('DRUPAL_EXPORT_DIR', './out'),
    ],

];
