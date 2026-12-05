<?php

declare(strict_types=1);

namespace App\Modules\Demand\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DemandCluster extends Model
{
    protected $fillable = [
        'label',
        'member_count',
        'ngram_signature',
    ];

    protected function casts(): array
    {
        return [
            'ngram_signature' => 'array',
        ];
    }

    /** @return HasMany<DemandSignal, $this> */
    public function signals(): HasMany
    {
        return $this->hasMany(DemandSignal::class, 'cluster_id');
    }

    /** Rang d'urgence : la comparaison de chaînes (max('urgency')) classait « high » sous « low ». */
    private const URGENCY_RANK = ['low' => 1, 'medium' => 2, 'high' => 3, 'viral' => 4];

    /**
     * Fréquence 7 jours des signaux. Utilise les signaux déjà chargés (eager loading) pour
     * éviter une requête par cluster (PERF-01), sinon interroge la base.
     */
    public function frequency7d(): int
    {
        $signals = $this->relationLoaded('signals') ? $this->signals : $this->signals()->get(['frequency_7d']);

        return (int) $signals->sum('frequency_7d');
    }

    public function urgencyScore(): int
    {
        $signals = $this->relationLoaded('signals') ? $this->signals : $this->signals()->get(['urgency']);

        return (int) ($signals->map(fn (DemandSignal $s) => self::URGENCY_RANK[$s->urgency] ?? 1)->max() ?? 1);
    }
}
