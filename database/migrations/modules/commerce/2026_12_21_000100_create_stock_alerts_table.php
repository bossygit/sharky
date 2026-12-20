<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alertes « retour en stock » : un visiteur laisse son numéro WhatsApp sur la fiche d'un produit
 * indisponible, et il est prévenu une seule fois quand le produit redevient commandable.
 *
 * Statuts : pending (en attente du retour) → ready (revenu, message à envoyer) → notified (envoyé).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('variants')->cascadeOnDelete();
            // Numéro international, chiffres seuls (ex. 242069937491), comme les liens wa.me.
            $table->string('phone', 20);
            $table->string('status', 16)->default('pending');
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            // « whatsapp_api » : envoi automatique (WhatsApp Cloud API) ; « manual » : envoyé depuis l'admin.
            $table->string('notified_via', 16)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamps();

            $table->index(['variant_id', 'status']);
            $table->index(['status', 'ready_at']);
            $table->index(['phone', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_alerts');
    }
};
