<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * État « Sur commande » : le produit se commande sans limite de stock et la boutique le fait venir
 * après la commande du client (délai réglé dans l'admin, Paramètres commerce).
 *
 * Les stocks du catalogue sont ceux de l'ancienne parapharmacie partenaire (fin du partenariat,
 * décembre 2026) : tout produit affiché « En stock » (stock positif ou non suivi) passe « Sur
 * commande ». Les produits en rupture le restent. Les valeurs de stock ne sont pas modifiées :
 * annuler la migration rend exactement l'affichage précédent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('variants', function (Blueprint $table) {
            $table->boolean('on_order')->default(false)->after('stock');
        });

        $this->markInStockAsOnOrder();
    }

    /** Produits affichés « En stock » (actifs, stock positif ou non suivi) → « Sur commande ». */
    public function markInStockAsOnOrder(): int
    {
        return DB::table('variants')
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('stock')->orWhere('stock', '>', 0))
            ->update(['on_order' => true]);
    }

    public function down(): void
    {
        Schema::table('variants', function (Blueprint $table) {
            $table->dropColumn('on_order');
        });
    }
};
