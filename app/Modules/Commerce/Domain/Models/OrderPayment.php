<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }
}
