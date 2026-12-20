<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain\Models;

use App\Modules\Catalog\Domain\Models\Variant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Alerte « retour en stock » par WhatsApp (voir StockAlertService).
 *
 * @property int $id
 * @property int $variant_id
 * @property string $phone
 * @property string $status
 * @property Carbon|null $ready_at
 * @property Carbon|null $notified_at
 * @property string|null $notified_via
 * @property int $attempts
 * @property string|null $last_error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Variant|null $variant
 */
class StockAlert extends Model
{
    /** En attente du retour du produit. */
    public const PENDING = 'pending';

    /** Produit revenu : message à envoyer (automatiquement ou depuis l'admin). */
    public const READY = 'ready';

    /** Client prévenu. */
    public const NOTIFIED = 'notified';

    public const VIA_API = 'whatsapp_api';

    public const VIA_MANUAL = 'manual';

    protected $fillable = ['variant_id', 'phone', 'status', 'ready_at', 'notified_at', 'notified_via', 'attempts', 'last_error'];

    protected function casts(): array
    {
        return [
            'ready_at' => 'datetime',
            'notified_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /** @return BelongsTo<Variant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class)->withTrashed();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PENDING => 'En attente du retour',
            self::READY => 'À prévenir',
            self::NOTIFIED => 'Prévenu',
            default => $this->status,
        };
    }

    /** Numéro lisible : « 242069937491 » → « +242 06 993 74 91 », sinon « +chiffres ». */
    public function displayPhone(): string
    {
        return preg_match('/^(242)(\d{2})(\d{3})(\d{2})(\d{2})$/', $this->phone, $m) === 1
            ? sprintf('+%s %s %s %s %s', $m[1], $m[2], $m[3], $m[4], $m[5])
            : '+'.$this->phone;
    }

    /** Numéro masqué pour les rôles sans accès aux données clients (ex. « +242 06 *** ** 91 »). */
    public function maskedPhone(): string
    {
        return '+'.substr($this->phone, 0, 5).str_repeat('*', max(0, strlen($this->phone) - 7)).substr($this->phone, -2);
    }
}
