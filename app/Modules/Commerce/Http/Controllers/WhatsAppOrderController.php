<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Modules\Commerce\Application\CartService;
use App\Modules\Commerce\Application\WhatsAppOrderMessage;
use App\Modules\Commerce\Application\WhatsAppOrderService;
use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use InvalidArgumentException;

class WhatsAppOrderController extends Controller
{
    public function __construct(
        private CartService $cart,
        private WhatsAppOrderService $orders,
        private WhatsAppOrderMessage $message,
    ) {}

    /** « Commander sur WhatsApp » depuis une fiche produit : ce produit seul, panier inchangé. */
    public function fromProduct(Request $request): RedirectResponse
    {
        abort_unless((bool) config('commerce.whatsapp.enabled'), 404);

        $data = $request->validate([
            'variant_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.WhatsAppOrderService::MAX_QUANTITY],
        ]);

        try {
            $order = $this->orders->place([(int) $data['variant_id'] => (int) ($data['quantity'] ?? 1)]);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('order.show', $order->uuid);
    }

    /** « Commander sur WhatsApp » depuis le panier : tous les articles, puis panier vidé. */
    public function fromCart(): RedirectResponse
    {
        abort_unless((bool) config('commerce.whatsapp.enabled'), 404);

        if ($this->cart->isEmpty()) {
            return redirect()->route('cart.show')->with('error', 'Votre panier est vide.');
        }

        $items = $this->cart->items();
        try {
            $order = $this->orders->place(
                array_map(fn (array $item) => (int) $item['quantity'], $items),
                array_map(fn (array $item) => (string) $item['title'], $items),
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->route('cart.show')->with('error', $e->getMessage().' Merci de mettre à jour votre panier.');
        }

        $this->cart->clear();

        return redirect()->route('order.show', $order->uuid);
    }

    /** Ouvre WhatsApp avec le message de la commande ; le premier clic est noté pour l'admin. */
    public function open(string $uuid): RedirectResponse
    {
        $order = Order::query()
            ->where('uuid', $uuid)
            ->where('channel', Order::CHANNEL_WHATSAPP)
            ->with('items')
            ->firstOrFail();

        if ($order->whatsapp_opened_at === null) {
            $order->forceFill(['whatsapp_opened_at' => now()])->save();
        }

        return redirect()->away($this->message->url($order));
    }
}
