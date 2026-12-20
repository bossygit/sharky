<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain\Models;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\StockAlertService;
use App\Modules\Commerce\Domain\Exceptions\InvalidOrderTransition;
use App\Modules\Commerce\Domain\OrderStatus;
use App\Modules\Commerce\Domain\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $order_number
 * @property int|null $user_id
 * @property string|null $customer_email
 * @property string|null $customer_name
 * @property string|null $customer_phone
 * @property string|null $delivery_address_text
 * @property string $channel
 * @property Carbon|null $whatsapp_opened_at
 * @property string $delivery_city
 * @property string $status
 * @property string $payment_method
 * @property string $payment_status
 * @property int $subtotal_minor
 * @property int $shipping_minor
 * @property int $total_minor
 * @property string $currency_code
 * @property string|null $customer_notes
 * @property Carbon|null $placed_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $stock_reserved_at
 * @property Carbon|null $stock_released_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Order extends Model
{
    public const CHANNEL_SITE = 'site';

    /** Commande enregistrée sur le site puis envoyée par le client sur WhatsApp. */
    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const PAYMENT_METHOD_WHATSAPP = 'whatsapp';

    protected $fillable = [
        'uuid',
        'order_number',
        'user_id',
        'customer_email',
        'customer_name',
        'customer_phone',
        'delivery_address_text',
        'delivery_city',
        'status',
        'payment_method',
        'payment_status',
        'channel',
        'subtotal_minor',
        'shipping_minor',
        'total_minor',
        'currency_code',
        'customer_notes',
        'placed_at',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal_minor' => 'integer',
            'shipping_minor' => 'integer',
            'total_minor' => 'integer',
            'placed_at' => 'datetime',
            'paid_at' => 'datetime',
            'stock_reserved_at' => 'datetime',
            'stock_released_at' => 'datetime',
            'whatsapp_opened_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            if (empty($order->uuid)) {
                $order->uuid = (string) Str::uuid();
            }
            if (empty($order->order_number)) {
                $order->order_number = self::generateOrderNumber();
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function formattedTotal(): string
    {
        return number_format($this->total_minor, 0, ',', ' ').' '.$this->currency_code;
    }

    /** Nom masqué pour les rôles sans accès aux données personnelles (ex. « J. T. »). */
    public function maskedCustomerName(): string
    {
        $parts = preg_split('/\s+/u', trim((string) $this->customer_name)) ?: [];
        $initials = array_map(fn (string $p) => mb_strtoupper(mb_substr($p, 0, 1)).'.', array_filter($parts));

        return $initials === [] ? '—' : implode(' ', $initials);
    }

    /** Email masqué (ex. « j***@test.cg »). */
    public function maskedCustomerEmail(): string
    {
        $email = (string) $this->customer_email;
        if (! str_contains($email, '@')) {
            return '—';
        }
        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).'***@'.$domain;
    }

    public function isWhatsApp(): bool
    {
        return $this->channel === self::CHANNEL_WHATSAPP;
    }

    /** Libellé du mode de paiement pour le client et l'admin (le code brut sinon). */
    public function paymentMethodLabel(): string
    {
        $label = config('commerce.payments.'.$this->payment_method.'.label');

        return is_string($label) && $label !== '' ? $label : (string) $this->payment_method;
    }

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    public function statusEnum(): ?OrderStatus
    {
        return OrderStatus::tryFrom((string) $this->status);
    }

    public function paymentStatusEnum(): ?PaymentStatus
    {
        return PaymentStatus::tryFrom((string) $this->payment_status);
    }

    /**
     * Change le statut logistique en respectant OrderStatus::allowedTransitions() (PAY-03).
     *
     * @throws InvalidOrderTransition
     */
    public function transitionTo(OrderStatus $target, string $source, ?int $actorId = null, ?string $note = null): void
    {
        $current = $this->statusEnum();
        if ($current === $target) {
            return;
        }
        if ($current === null || ! $current->canTransitionTo($target)) {
            throw new InvalidOrderTransition(sprintf(
                'Transition refusée : « %s » → « %s ».',
                $current?->label() ?? (string) $this->status,
                $target->label(),
            ));
        }
        if ($target === OrderStatus::Paid && $this->payment_status !== PaymentStatus::Paid->value) {
            throw new InvalidOrderTransition('Une commande ne passe « Payée » qu\'après confirmation du paiement.');
        }

        if ($target !== OrderStatus::Cancelled) {
            $this->reserveStockOnConfirmation();
        }

        $fromStatus = (string) $this->status;
        $this->status = $target->value;
        $this->save();

        if ($target === OrderStatus::Cancelled) {
            $this->releaseStock();
        }

        $this->recordHistory($source, $actorId, $note, fromStatus: $fromStatus);
    }

    /**
     * Enregistre le paiement. Idempotent : retourne false si la commande était déjà payée.
     * Ne doit être appelé qu'avec une preuve (webhook vérifié ou confirmation manuelle tracée).
     *
     * @throws InvalidOrderTransition si le paiement a été remboursé
     */
    public function markPaid(string $source, ?int $actorId = null, ?string $note = null): bool
    {
        if ($this->payment_status === PaymentStatus::Paid->value) {
            return false;
        }
        if ($this->payment_status === PaymentStatus::Refunded->value) {
            throw new InvalidOrderTransition('Paiement déjà remboursé : il ne peut pas être de nouveau marqué payé.');
        }

        if ($this->status !== OrderStatus::Cancelled->value) {
            $this->reserveStockOnConfirmation();
        }

        $fromStatus = (string) $this->status;
        $fromPaymentStatus = (string) $this->payment_status;

        $this->payment_status = PaymentStatus::Paid->value;
        $this->paid_at ??= now();
        if (in_array($this->status, [OrderStatus::Pending->value, OrderStatus::AwaitingPayment->value], true)) {
            $this->status = OrderStatus::Paid->value;
        }
        if ($this->status === OrderStatus::Cancelled->value) {
            // La commande reste annulée : l'argent reçu doit être remboursé, pas la commande rouverte.
            $note = trim(($note ?? '').' Paiement reçu sur une commande annulée : remboursement à traiter.');
        }
        $this->save();

        $this->recordHistory($source, $actorId, $note, $fromStatus, $fromPaymentStatus);

        return true;
    }

    /** Échec signalé par l'opérateur : seulement depuis « en attente » ou « en cours ». */
    public function markPaymentFailed(string $source, ?string $note = null): bool
    {
        if (! in_array($this->payment_status, [PaymentStatus::Pending->value, PaymentStatus::Processing->value], true)) {
            return false;
        }

        $from = (string) $this->payment_status;
        $this->payment_status = PaymentStatus::Failed->value;
        $this->save();
        $this->recordHistory($source, null, $note, fromPaymentStatus: $from);

        return true;
    }

    /**
     * Changement manuel du statut de paiement (hors « payé », réservé à markPaid()).
     *
     * @throws InvalidOrderTransition
     */
    public function changePaymentStatus(PaymentStatus $target, string $source, ?int $actorId = null, ?string $note = null): void
    {
        $current = $this->paymentStatusEnum();
        if ($current === $target) {
            return;
        }
        if ($target === PaymentStatus::Paid) {
            throw new InvalidOrderTransition('Utilisez « Confirmer le paiement » avec l\'identifiant de transaction.');
        }
        if ($current === null || ! in_array($target, $current->manualTransitions(), true)) {
            throw new InvalidOrderTransition(sprintf(
                'Transition de paiement refusée : « %s » → « %s ».',
                $current?->label() ?? (string) $this->payment_status,
                $target->label(),
            ));
        }

        $from = (string) $this->payment_status;
        $this->payment_status = $target->value;
        $this->save();
        $this->recordHistory($source, $actorId, $note, fromPaymentStatus: $from);
    }

    /**
     * Commande WhatsApp : le stock n'est pas décompté quand le client prépare sa commande (il peut
     * ne jamais l'envoyer), mais quand la boutique la confirme (premier statut au-delà de « en
     * attente », ou paiement confirmé). Sans effet pour les commandes du site, déjà réservées à la
     * commande, et une seule fois. À appeler dans la transaction qui verrouille la commande.
     *
     * @throws InvalidOrderTransition si le stock ne suffit plus
     */
    private function reserveStockOnConfirmation(): void
    {
        if (! $this->isWhatsApp() || $this->stock_reserved_at !== null) {
            return;
        }

        foreach ($this->items()->whereNotNull('variant_id')->get() as $item) {
            $variant = Variant::query()->whereKey($item->variant_id)->lockForUpdate()->first();
            if ($variant === null || ! $variant->tracksStock()) {
                continue; // stock non suivi, ou produit sur commande : rien à décompter
            }
            $reserved = Variant::query()
                ->whereKey($variant->id)
                ->where('stock', '>=', (int) $item->quantity)
                ->decrement('stock', (int) $item->quantity);
            if ($reserved === 0) {
                throw new InvalidOrderTransition(sprintf(
                    'Stock insuffisant pour « %s » : %d disponible(s), %d commandé(s). Ajustez le stock ou annulez la commande.',
                    $item->title,
                    max(0, (int) $variant->stock),
                    (int) $item->quantity,
                ));
            }
        }

        $this->stock_reserved_at = now();
    }

    /**
     * Restitue une seule fois le stock réservé à la commande (annulation). Les produits sur commande
     * sont ignorés : rien n'avait été décompté pour eux (sauf s'ils sont passés sur commande entre la
     * confirmation et l'annulation, cas où leur stock n'est de toute façon plus affiché).
     */
    public function releaseStock(): void
    {
        if ($this->stock_reserved_at === null || $this->stock_released_at !== null) {
            return;
        }

        foreach ($this->items()->whereNotNull('variant_id')->get() as $item) {
            Variant::withTrashed()
                ->whereKey($item->variant_id)
                ->whereNotNull('stock')
                ->where('on_order', false)
                ->increment('stock', (int) $item->quantity);
        }

        $this->stock_released_at = now();
        $this->save();

        // Stock remis en vente : prévient les visiteurs inscrits aux alertes « retour en stock ».
        $alerts = app(StockAlertService::class);
        foreach (Variant::query()->whereKey($this->items()->whereNotNull('variant_id')->pluck('variant_id'))->get() as $variant) {
            $alerts->release($variant);
        }
    }

    public function recordHistory(
        string $source,
        ?int $actorId = null,
        ?string $note = null,
        ?string $fromStatus = null,
        ?string $fromPaymentStatus = null,
    ): OrderStatusHistory {
        return $this->statusHistory()->create([
            'from_status' => $fromStatus ?? $this->status,
            'to_status' => $this->status,
            'from_payment_status' => $fromPaymentStatus ?? $this->payment_status,
            'to_payment_status' => $this->payment_status,
            'source' => $source,
            'actor_user_id' => $actorId,
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
        ]);
    }

    public static function generateOrderNumber(): string
    {
        do {
            $number = 'NAS-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (self::where('order_number', $number)->exists());

        return $number;
    }
}
