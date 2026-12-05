<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Journal des changements d'état d'une commande : qui, quand, d'où, pourquoi.
 *
 * @property int $id
 * @property int $order_id
 * @property string|null $from_status
 * @property string|null $to_status
 * @property string|null $from_payment_status
 * @property string|null $to_payment_status
 * @property string $source
 * @property int|null $actor_user_id
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property-read User|null $actor
 */
class OrderStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'order_status_history';

    protected $fillable = [
        'order_id',
        'from_status',
        'to_status',
        'from_payment_status',
        'to_payment_status',
        'source',
        'actor_user_id',
        'note',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
