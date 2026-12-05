<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Notification opérateur reçue (une ligne par événement unique : anti-rejeu).
 *
 * @property int $id
 * @property string $provider
 * @property string $event_key
 * @property int|null $order_payment_id
 * @property string|null $normalized_status
 * @property string|null $outcome
 * @property array<string, mixed>|null $payload
 * @property Carbon|null $received_at
 * @property Carbon|null $processed_at
 */
class PaymentWebhookEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'provider',
        'event_key',
        'order_payment_id',
        'normalized_status',
        'outcome',
        'payload',
        'received_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<OrderPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class, 'order_payment_id');
    }
}
