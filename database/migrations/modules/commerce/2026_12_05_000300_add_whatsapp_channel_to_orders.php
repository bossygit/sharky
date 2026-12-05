<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Commandes passées par WhatsApp : le site enregistre la commande (articles, total) avant que le
 * client ne l'envoie sur WhatsApp. Nom, téléphone et adresse ne sont connus qu'ensuite, dans la
 * conversation : ces colonnes deviennent facultatives, et l'admin les complète.
 */
return new class extends Migration
{
    private const CUSTOMER_COLUMNS = ['customer_email', 'customer_name', 'customer_phone', 'delivery_address_text'];

    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // « site » : formulaire de commande du site ; « whatsapp » : commande envoyée sur WhatsApp.
            $table->string('channel', 16)->default('site')->after('payment_status');
            // Premier clic du client sur « Envoyer sur WhatsApp » (commande abandonnée si vide).
            $table->timestamp('whatsapp_opened_at')->nullable()->after('placed_at');
            $table->index(['channel', 'status']);

            $table->string('customer_email')->nullable()->change();
            $table->string('customer_name')->nullable()->change();
            $table->string('customer_phone', 32)->nullable()->change();
            $table->text('delivery_address_text')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Les commandes WhatsApp sans coordonnées reçoivent une chaîne vide, pour pouvoir
        // rétablir NOT NULL sans perdre de commande.
        foreach (self::CUSTOMER_COLUMNS as $column) {
            DB::table('orders')->whereNull($column)->update([$column => '']);
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['channel', 'status']);
            $table->dropColumn(['channel', 'whatsapp_opened_at']);

            $table->string('customer_email')->nullable(false)->change();
            $table->string('customer_name')->nullable(false)->change();
            $table->string('customer_phone', 32)->nullable(false)->change();
            $table->text('delivery_address_text')->nullable(false)->change();
        });
    }
};
