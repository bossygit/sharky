<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\CartService;
use App\Modules\Commerce\Application\CheckoutService;
use App\Modules\Commerce\Domain\Models\CommerceSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CartController extends Controller
{
    public function __construct(
        private CartService $cart,
        private CheckoutService $checkout,
    ) {}

    public function show(): View
    {
        return view('commerce::cart.show', $this->cartData());
    }

    /**
     * Contenu du panneau latéral du panier (fragment HTML chargé par nasande-cart-drawer.js).
     */
    public function drawer(): View
    {
        return view('commerce::cart.drawer', $this->cartData());
    }

    /**
     * Fiche produit et panneau latéral envoient en JavaScript (Accept: application/json) :
     * réponse JSON, le visiteur reste sur sa page. Sans JavaScript : redirection comme avant.
     */
    public function add(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:variants,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:99'],
        ]);

        try {
            $this->cart->add((int) $data['variant_id'], (int) ($data['quantity'] ?? 1));
        } catch (\InvalidArgumentException $e) {
            return $this->failed($request, $e->getMessage());
        }

        return $this->done($request, 'Produit ajouté au panier.', redirect()->route('cart.show'));
    }

    public function update(Request $request, int $variantId): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:99']]);

        try {
            $this->cart->update($variantId, (int) $data['quantity']);
        } catch (\InvalidArgumentException $e) {
            return $this->failed($request, $e->getMessage());
        }

        return $this->done($request, 'Panier mis à jour.', back());
    }

    public function remove(Request $request, int $variantId): RedirectResponse|JsonResponse
    {
        $this->cart->remove($variantId);

        return $this->done($request, 'Article retiré.', back());
    }

    private function done(Request $request, string $message, RedirectResponse $redirect): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'count' => $this->cart->count()]);
        }

        return $redirect->with('success', $message);
    }

    private function failed(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'count' => $this->cart->count()], 422);
        }

        return back()->with('error', $message);
    }

    /** @return array<string, mixed> */
    private function cartData(): array
    {
        $lines = [];
        if (! $this->cart->isEmpty()) {
            $variants = Variant::with(['product.images', 'product.variants.images'])->whereIn('id', array_keys($this->cart->items()))->get()->keyBy('id');
            foreach ($this->cart->items() as $vid => $item) {
                $lines[] = ['item' => $item, 'variant' => $variants->get($vid)];
            }
        }

        return [
            'lines' => $lines,
            'subtotal' => $this->cart->subtotalMinor(),
            'shipping' => $this->checkout->shippingFeeMinor(),
            'missingForFreeShipping' => $this->checkout->missingForFreeShippingMinor(),
            'freeShippingThreshold' => CommerceSetting::freeShippingThresholdMinor(),
            'total' => $this->checkout->totalMinor(),
            'count' => $this->cart->count(),
        ];
    }
}
