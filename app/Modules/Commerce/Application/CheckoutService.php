<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Domain\Models\CommerceSetting;
use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Commerce\Domain\Models\OrderItem;
use App\Modules\Commerce\Domain\Models\OrderPayment;
use App\Modules\Commerce\Infrastructure\Payments\PaymentManager;
use App\Modules\Commerce\Mail\OrderConfirmationMail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CheckoutService
{
    public function __construct(
        private CartService $cart,
        private PaymentManager $payments,
        private NewOrderNotifier $notifier,
    ) {}

    /** Frais de livraison du panier actuel (offerts au-delà du seuil). */
    public function shippingFeeMinor(): int
    {
        return CommerceSetting::shippingFeeForSubtotal($this->cart->subtotalMinor());
    }

    /** Ce qu'il manque au panier pour la livraison offerte (0 : déjà offerte ou pas de seuil). */
    public function missingForFreeShippingMinor(): int
    {
        $threshold = CommerceSetting::freeShippingThresholdMinor();

        return $threshold > 0 ? max(0, $threshold - $this->cart->subtotalMinor()) : 0;
    }

    public function totalMinor(): int
    {
        return $this->cart->subtotalMinor() + $this->shippingFeeMinor();
    }

    /**
     * @param  array{customer_name:string,customer_email:string,customer_phone:string,delivery_address_text:string,payment_method:string,customer_notes?:?string}  $data
     */
    public function placeOrder(?User $customer, array $data): Order
    {
        if ($this->cart->isEmpty()) {
            throw new InvalidArgumentException('Panier vide.');
        }

        $city = config('commerce.delivery.city', 'Brazzaville');
        $provider = $this->payments->get($data['payment_method']);

        if (! $provider->isEnabled()) {
            throw new InvalidArgumentException('Mode de paiement indisponible.');
        }

        $order = DB::transaction(function () use ($customer, $data, $city, $provider) {
            // ORD-01 : le panier en session n'est qu'une intention. Prix, disponibilité et stock
            // sont revérifiés ici, sous verrou, puis le stock est réservé (décompté) à la commande.
            $lines = $this->lockAndValidateCart();

            $subtotal = array_sum(array_map(fn (array $l) => $l['unit_price_minor'] * $l['quantity'], $lines));
            $shipping = CommerceSetting::shippingFeeForSubtotal($subtotal);
            $total = $subtotal + $shipping;

            $order = $this->createOrderWithUniqueNumber([
                'user_id' => $customer?->id,
                'customer_email' => $data['customer_email'],
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'delivery_address_text' => $data['delivery_address_text'],
                'delivery_city' => $city,
                'payment_method' => $provider->code(),
                'subtotal_minor' => $subtotal,
                'shipping_minor' => $shipping,
                'total_minor' => $total,
                'currency_code' => config('commerce.currency', 'XAF'),
                'customer_notes' => $data['customer_notes'] ?? null,
                'placed_at' => now(),
            ]);

            foreach ($lines as $line) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['product_id'],
                    'variant_id' => $line['variant_id'],
                    'sku' => $line['sku'],
                    'title' => $line['title'],
                    'quantity' => $line['quantity'],
                    'unit_price_minor' => $line['unit_price_minor'],
                    'line_total_minor' => $line['unit_price_minor'] * $line['quantity'],
                ]);

                if ($line['tracks_stock']) {
                    $reserved = Variant::query()
                        ->whereKey($line['variant_id'])
                        ->where('stock', '>=', $line['quantity'])
                        ->decrement('stock', $line['quantity']);
                    if ($reserved === 0) {
                        throw new InvalidArgumentException(sprintf('Stock insuffisant pour « %s ».', $line['title']));
                    }
                }
            }
            $order->forceFill(['stock_reserved_at' => now()])->save();

            $init = $provider->initiate($order);

            OrderPayment::create([
                'order_id' => $order->id,
                'provider' => $provider->code(),
                'provider_reference' => $init['provider_reference'],
                'amount_minor' => $total,
                'currency_code' => $order->currency_code,
                'status' => $init['status'],
                'idempotency_key' => (string) Str::uuid(),
                'payload' => array_merge($init['payload'], [
                    'instructions' => $init['instructions'] ?? null,
                    'manual_confirmation' => $provider->requiresManualConfirmation(),
                ]),
            ]);

            $order->statusHistory()->create([
                'from_status' => null,
                'to_status' => $order->status,
                'from_payment_status' => null,
                'to_payment_status' => $order->payment_status,
                'source' => 'checkout',
                'note' => 'Commande passée ('.$provider->label().').',
            ]);

            $this->cart->clear();

            return $order;
        });

        // L'email part APRÈS la validation de la commande : une panne SMTP ne doit ni annuler
        // la commande (elle était envoyée dans la transaction), ni confirmer une commande annulée.
        try {
            Mail::to($order->customer_email)->send(new OrderConfirmationMail($order->fresh(['items'])));
        } catch (\Throwable $e) {
            Log::warning('Commande enregistrée mais email de confirmation non envoyé.', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }

        $this->notifier->notify($order);

        return $order->fresh(['items', 'payments']);
    }

    /**
     * Vérification préalable du panier (prix, stock, disponibilité), à faire AVANT de consommer
     * le code OTP : un client dont le prix a changé ne doit pas perdre son code.
     * placeOrder() refait la vérification sous verrou au moment d'enregistrer la commande.
     *
     * @throws InvalidArgumentException
     */
    public function preflight(): void
    {
        if ($this->cart->isEmpty()) {
            throw new InvalidArgumentException('Panier vide.');
        }

        DB::transaction(fn () => $this->lockAndValidateCart());
    }

    /**
     * Verrouille les variantes du panier et vérifie disponibilité, stock et prix courants.
     *
     * @return list<array{variant_id:int,product_id:int,sku:string,title:string,quantity:int,unit_price_minor:int,tracks_stock:bool}>
     *
     * @throws InvalidArgumentException si un article n'est plus disponible ou si un prix a changé
     */
    private function lockAndValidateCart(): array
    {
        $items = $this->cart->items();
        $variants = Variant::query()
            ->with('product')
            ->whereIn('id', array_keys($items))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $problems = [];
        $priceChanged = false;
        $lines = [];

        foreach ($items as $variantId => $item) {
            $variant = $variants->get($variantId);
            $product = $variant?->product;

            if (! $variant || $variant->status !== 'active' || ! $product || $product->status !== 'published') {
                $problems[] = sprintf('« %s » n\'est plus disponible.', $item['title']);

                continue;
            }
            if (! $variant->hasStockFor((int) $item['quantity'])) {
                $problems[] = sprintf('Stock insuffisant pour « %s » (%d disponible(s)).', $item['title'], max(0, (int) $variant->stock));

                continue;
            }
            if ((int) $variant->price_minor !== (int) $item['price_minor']) {
                $priceChanged = true;
            }

            $lines[] = [
                'variant_id' => (int) $variant->id,
                'product_id' => (int) $variant->product_id,
                'sku' => (string) $variant->sku,
                'title' => (string) $product->title,
                'quantity' => (int) $item['quantity'],
                'unit_price_minor' => (int) $variant->price_minor,
                'tracks_stock' => $variant->tracksStock(),
            ];
        }

        if ($problems !== []) {
            throw new InvalidArgumentException(implode(' ', $problems).' Merci de mettre à jour votre panier.');
        }
        if ($priceChanged) {
            $this->cart->refreshFromVariants($variants);

            throw new InvalidArgumentException('Le prix d\'un ou plusieurs articles a changé : votre panier a été mis à jour. Vérifiez le nouveau total avant de valider.');
        }

        return $lines;
    }

    /**
     * Le numéro de commande est aléatoire et unique en base : en cas de collision,
     * on réessaie dans un point de sauvegarde (compatible PostgreSQL).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createOrderWithUniqueNumber(array $attributes): Order
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => Order::create($attributes));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }
}
