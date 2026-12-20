<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Décision du 20/12/2026 : livraison à 1 000 XAF, offerte dès 20 000 XAF de produits.
 * Les deux valeurs restent modifiables ensuite dans l'admin (Paramètres commerce).
 */
return new class extends Migration
{
    private const VALUES = [
        'shipping_fee_minor' => 1000,
        'free_shipping_threshold_minor' => 20000,
    ];

    public function up(): void
    {
        foreach (self::VALUES as $key => $value) {
            DB::table('commerce_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => json_encode($value), 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    public function down(): void
    {
        // Retour aux valeurs par défaut de config/commerce.php.
        DB::table('commerce_settings')->whereIn('key', array_keys(self::VALUES))->delete();
    }
};
