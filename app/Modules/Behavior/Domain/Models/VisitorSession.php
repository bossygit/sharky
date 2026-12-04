<?php

declare(strict_types=1);

namespace App\Modules\Behavior\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int|null $user_id
 * @property string|null $ip_hash
 * @property string|null $user_agent_hash
 * @property string|null $locale
 * @property string|null $country
 * @property string|null $market
 * @property string|null $device
 * @property array<string, mixed>|null $flags
 * @property string|null $intent_score
 * @property Carbon|null $started_at
 * @property Carbon|null $last_seen_at
 */
class VisitorSession extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'visitor_sessions';

    protected $fillable = [
        'id',
        'user_id',
        'ip_hash',
        'user_agent_hash',
        'locale',
        'country',
        'market',
        'device',
        'flags',
        'intent_score',
        'started_at',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'flags' => 'array',
            'intent_score' => 'decimal:3',
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<BehaviorEvent, $this> */
    public function behaviorEvents(): HasMany
    {
        return $this->hasMany(BehaviorEvent::class, 'session_id');
    }
}
