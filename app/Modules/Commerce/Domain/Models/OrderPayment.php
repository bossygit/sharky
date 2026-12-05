<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property string $provider
 * @property string|null $provider_reference
 * @property string|null $provider_transaction_id
 * @property int $amount_minor
 * @property int|null $amount_received_minor
 * @property string|null $currency_code
 * @property string $status
 * @property string $idempotency_key
 * @property array<string, mixed>|null $payload
 * @property Carbon|null $webhook_received_at
 * @property int|null $confirmed_by_user_id
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Order $order
 * @property-read User|null $confirmedBy
 */
class OrderPayment extends Model
{
    protected $fillable = [
        'order_id',
        'provider',
        'provider_reference',
        'provider_transaction_id',
        'amount_minor',
        'amount_received_minor',
        'currency_code',
        'status',
        'idempotency_key',
        'payload',
        'webhook_received_at',
        'confirmed_by_user_id',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'amount_received_minor' => 'integer',
            'payload' => 'array',
            'webhook_received_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }
}
