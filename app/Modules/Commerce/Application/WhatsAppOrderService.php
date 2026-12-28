<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Domain\Models\CommerceSetting;
use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Commerce\Domain\Models\OrderItem;
use App\Modules\Commerce\Domain\OrderStatus;
use App\Modules\Commerce\Domain\PaymentStatus;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Commande par WhatsApp : le site enregistre les articles et le total (prix et disponibilité
 * revérifiés en base), puis le client envoie la commande sur WhatsApp. La boutique la confirme
 * dans l'admin ; le stock est décompté à ce moment-là (Order::reserveStockOnConfirmation).
 */
final class WhatsAppOrderService
{
    public const MAX_QUANTITY = 99;

    public function __construct(private NewOrderNotifier $notifier) {}

    /**
     * @param  array<int, int>  $quantities  identifiant de variante => quantité
     * @param  array<int, string>  $titles  titres connus du panier, pour nommer un article disparu
     *
     * @throws InvalidArgumentException si un article n'est plus disponible ou en stock insuffisant
     */
    public function place(array $quantities, array $titles = []): Order
    {
        $quantities = array_filter($quantities, fn (int $quantity) => $quantity > 0);
        if ($quantities === []) {
            throw new InvalidArgumentException('Aucun article à commander.');
        }

        $order = DB::transaction(function () use ($quantities, $titles): Order {
            $variants = Variant::query()
                ->with('product')
                ->whereIn('id', array_keys($quantities))
                ->get()
                ->keyBy('id');

            $lines = [];
            $problems = [];
            foreach ($quantities as $variantId => $quantity) {
                $variant = $variants->get($variantId);
                $product = $variant?->product;
                $title = $product !== null ? (string) $product->title : ($titles[$variantId] ?? 'Un article');

                if ($variant === null || $variant->status !== 'active' || $product === null || $product->status !== 'published') {
                    $problems[] = sprintf('« %s » n\'est plus disponible.', $title);

                    continue;
                }
                if ($quantity > self::MAX_QUANTITY) {
                    $problems[] = sprintf('Quantité trop élevée pour « %s » (%d maximum).', $title, self::MAX_QUANTITY);

                    continue;
                }
                if (! $variant->hasStockFor($quantity)) {
                    $problems[] = sprintf('Stock insuffisant pour « %s » (%d disponible(s)).', $title, max(0, (int) $variant->stock));

                    continue;
                }

                $lines[] = [
                    'product_id' => (int) $variant->product_id,
                    'variant_id' => (int) $variant->id,
                    'sku' => (string) $variant->sku,
                    'title' => $title,
                    'quantity' => $quantity,
                    'unit_price_minor' => (int) $variant->price_minor,
                    'line_total_minor' => (int) $variant->price_minor * $quantity,
                ];
            }

            if ($problems !== []) {
                throw new InvalidArgumentException(implode(' ', $problems));
            }

            $subtotal = array_sum(array_column($lines, 'line_total_minor'));
            $shipping = CommerceSetting::shippingFeeForSubtotal($subtotal);

            $order = Order::create([
                'channel' => Order::CHANNEL_WHATSAPP,
                'status' => OrderStatus::Pending->value,
                'payment_method' => Order::PAYMENT_METHOD_WHATSAPP,
                'payment_status' => PaymentStatus::Pending->value,
                'delivery_city' => config('commerce.delivery.city', 'Brazzaville'),
                'subtotal_minor' => $subtotal,
                'shipping_minor' => $shipping,
                'total_minor' => $subtotal + $shipping,
                'currency_code' => config('commerce.currency', 'XAF'),
                'placed_at' => now(),
            ]);

            foreach ($lines as $line) {
                OrderItem::create(['order_id' => $order->id] + $line);
            }

            $order->statusHistory()->create([
                'from_status' => null,
                'to_status' => $order->status,
                'from_payment_status' => null,
                'to_payment_status' => $order->payment_status,
                'source' => 'whatsapp',
                'note' => 'Commande préparée sur le site, à envoyer par le client sur WhatsApp.',
            ]);

            return $order;
        });

        $this->notifier->notify($order);

        return $order;
    }
}
