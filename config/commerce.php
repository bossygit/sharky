<?php

declare(strict_types=1);

return [
    'currency' => 'XAF',

    'delivery' => [
        'city' => env('COMMERCE_DELIVERY_CITY', 'Brazzaville'),
        'fee_minor' => (int) env('COMMERCE_SHIPPING_FEE', 1000),
        // Livraison offerte quand le montant des produits atteint ce seuil (0 : jamais offerte).
        // Modifiable dans l'admin (Paramètres commerce).
        'free_threshold_minor' => (int) env('COMMERCE_FREE_SHIPPING_THRESHOLD', 20000),
    ],

    // Produits « sur commande » : délai par défaut, modifiable dans l'admin (Paramètres commerce).
    'on_order' => [
        'delay' => env('COMMERCE_ON_ORDER_DELAY', '2 à 5 jours'),
    ],

    // Commandes par WhatsApp, sans paiement sur le site. Activé : boutons « Commander sur
    // WhatsApp » (fiche produit et panier), et formulaire de commande du site désactivé.
    // Numéro au format international, chiffres seuls (wa.me).
    'whatsapp' => [
        'enabled' => (bool) env('COMMERCE_WHATSAPP_ORDERS', true),
        'number' => env('COMMERCE_WHATSAPP_NUMBER', '242069937491'),
    ],

    'otp' => [
        'ttl_minutes' => 10,
        'length' => 6,
    ],

    'payments' => [
        // Mode de paiement des commandes WhatsApp : convenu dans la conversation (espèces ou
        // Mobile Money), confirmé à la main dans l'admin. Pas de fournisseur de paiement associé.
        'whatsapp' => [
            'label' => 'À convenir sur WhatsApp',
        ],
        'cash_on_delivery' => [
            'enabled' => true,
            'label' => 'Paiement à la livraison',
        ],
        'airtel_money' => [
            'enabled' => env('AIRTEL_MONEY_ENABLED', true),
            'label' => 'Airtel Money',
            'merchant_code' => env('AIRTEL_MONEY_MERCHANT_CODE'),
            'webhook_secret' => env('AIRTEL_MONEY_WEBHOOK_SECRET'),
        ],
        'mtn_momo' => [
            'enabled' => env('MTN_MOMO_ENABLED', true),
            'label' => 'MTN Mobile Money',
            'subscription_key' => env('MTN_MOMO_SUBSCRIPTION_KEY'),
            'webhook_secret' => env('MTN_MOMO_WEBHOOK_SECRET'),
        ],
    ],
];
