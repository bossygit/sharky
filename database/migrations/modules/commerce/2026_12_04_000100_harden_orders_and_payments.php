<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 2 — fiabilité des commandes et paiements (PAY-01/02/03, ORD-01, DATA-03).
 *
 * Migration uniquement additive (tables, colonnes nullables, index) : aucune donnée
 * existante n'est modifiée ni supprimée. Réversible via down().
 *
 * Contrainte d'unicité ajoutée : (provider, provider_transaction_id) — colonne NOUVELLE,
 * donc vide pour les paiements existants : aucun doublon préexistant possible.
 */
return new class extends Migration
{
    /** Index ajoutés seulement s'ils n'existent pas déjà (MySQL indexe les clés étrangères, PostgreSQL non). */
    private const OPTIONAL_INDEXES = [
        ['orders', ['user_id'], 'orders_user_id_index'],
        ['orders', ['customer_email'], 'orders_customer_email_index'],
        ['order_items', ['order_id'], 'order_items_order_id_index'],
        ['order_items', ['variant_id'], 'order_items_variant_id_index'],
        ['order_payments', ['order_id'], 'order_payments_order_id_index'],
    ];

    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Stock réservé à la commande (décision métier : décompte à la commande) et
            // restitué une seule fois à l'annulation. NULL pour les commandes antérieures,
            // qui n'avaient rien réservé : elles ne seront donc jamais « restockées ».
            $table->timestamp('stock_reserved_at')->nullable()->after('paid_at');
            $table->timestamp('stock_released_at')->nullable()->after('stock_reserved_at');
        });

        Schema::table('order_payments', function (Blueprint $table) {
            $table->string('provider_transaction_id', 128)->nullable()->after('provider_reference');
            $table->bigInteger('amount_received_minor')->nullable()->after('amount_minor');
            $table->char('currency_code', 3)->nullable()->after('amount_received_minor');
            $table->foreignId('confirmed_by_user_id')->nullable()->after('webhook_received_at')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable()->after('confirmed_by_user_id');

            // Une transaction opérateur ne peut payer qu'une seule fois (plusieurs NULL autorisés).
            $table->unique(['provider', 'provider_transaction_id'], 'order_payments_provider_txn_unique');
            // Chemin de recherche des webhooks.
            $table->index(['provider', 'provider_reference'], 'order_payments_provider_reference_index');
        });

        Schema::create('order_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->string('from_payment_status', 32)->nullable();
            $table->string('to_payment_status', 32)->nullable();
            $table->string('source', 32); // checkout | admin | webhook | system
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['order_id', 'id']);
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50);
            // Clé d'idempotence de la notification (en-tête opérateur ou empreinte du contenu).
            $table->string('event_key', 191);
            $table->foreignId('order_payment_id')->nullable()->constrained('order_payments')->nullOnDelete();
            $table->string('normalized_status', 32)->nullable();
            $table->string('outcome', 48)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();
            $table->unique(['provider', 'event_key'], 'payment_webhook_events_provider_event_unique');
        });

        foreach (self::OPTIONAL_INDEXES as [$tableName, $columns, $name]) {
            if (! Schema::hasIndex($tableName, $columns)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (self::OPTIONAL_INDEXES as [$tableName, , $name]) {
            if (Schema::hasIndex($tableName, $name)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropIndex($name));
            }
        }

        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('order_status_history');

        Schema::table('order_payments', function (Blueprint $table) {
            $table->dropIndex('order_payments_provider_reference_index');
            $table->dropUnique('order_payments_provider_txn_unique');
            $table->dropConstrainedForeignId('confirmed_by_user_id');
            $table->dropColumn(['provider_transaction_id', 'amount_received_minor', 'currency_code', 'confirmed_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['stock_reserved_at', 'stock_released_at']);
        });
    }
};
