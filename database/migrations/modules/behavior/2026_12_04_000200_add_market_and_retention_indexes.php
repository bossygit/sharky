<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 3 — TRK-02 / DATA-03.
 *
 * - visitor_sessions.market : marché cible configuré (ex. CG), distinct de `country`,
 *   qui ne contient désormais qu'un pays réellement détecté (sinon NULL = inconnu).
 *   Les lignes existantes ne sont PAS modifiées : leur `country` = 'CG' était une valeur
 *   codée en dur, à considérer comme non fiable dans les analyses.
 * - Index de date pour les purges et tableaux de bord (behavior_events, search_logs,
 *   visitor_sessions).
 *
 * Additive et réversible.
 */
return new class extends Migration
{
    private const INDEXES = [
        ['behavior_events', ['occurred_at'], 'behavior_events_occurred_at_index'],
        ['behavior_events', ['product_id'], 'behavior_events_product_id_index'],
        ['search_logs', ['occurred_at'], 'search_logs_occurred_at_index'],
        ['visitor_sessions', ['last_seen_at'], 'visitor_sessions_last_seen_at_index'],
        ['domain_events', ['occurred_at'], 'domain_events_occurred_at_index'],
    ];

    public function up(): void
    {
        Schema::table('visitor_sessions', function (Blueprint $table) {
            $table->string('market', 8)->nullable()->after('country');
        });

        foreach (self::INDEXES as [$tableName, $columns, $name]) {
            if (! Schema::hasIndex($tableName, $columns)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$tableName, , $name]) {
            if (Schema::hasIndex($tableName, $name)) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropIndex($name));
            }
        }

        Schema::table('visitor_sessions', function (Blueprint $table) {
            $table->dropColumn('market');
        });
    }
};
