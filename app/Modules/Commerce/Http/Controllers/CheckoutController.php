<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Modules\Commerce\Application\CartService;
use App\Modules\Commerce\Application\CheckoutService;
use App\Modules\Commerce\Application\CustomerOtpService;
use App\Modules\Commerce\Infrastructure\Payments\PaymentManager;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CheckoutController extends Controller
{
    public function __construct(
        private CartService $cart,
        private CheckoutService $checkout,
        private CustomerOtpService $otp,
        private PaymentManager $payments,
    ) {}

    /** Commandes par WhatsApp activées : le formulaire de commande du site n'est pas proposé. */
    private function whatsAppOnly(): ?RedirectResponse
    {
        if (! config('commerce.whatsapp.enabled')) {
            return null;
        }

        return redirect()->route('cart.show')
            ->with('error', 'Les commandes se passent sur WhatsApp : utilisez le bouton « Commander sur WhatsApp ».');
    }

    public function show(): View|RedirectResponse
    {
        if ($redirect = $this->whatsAppOnly()) {
            return $redirect;
        }

        if ($this->cart->isEmpty()) {
            return redirect()->route('cart.show')->with('error', 'Votre panier est vide.');
        }

        return view('commerce::checkout.show', [
            'subtotal' => $this->cart->subtotalMinor(),
            'shipping' => $this->checkout->shippingFeeMinor(),
            'total' => $this->checkout->totalMinor(),
            'paymentMethods' => $this->payments->enabled(),
            'deliveryCity' => config('commerce.delivery.city', 'Brazzaville'),
        ]);
    }

    public function sendOtp(Request $request): RedirectResponse
    {
        if ($redirect = $this->whatsAppOnly()) {
            return $redirect;
        }

        $data = $request->validate(['email' => ['required', 'email']]);
        $this->otp->send($data['email']);

        return back()->with('success', 'Code envoyé à '.$data['email'].'.');
    }

    public function store(Request $request): RedirectResponse
    {
        if ($redirect = $this->whatsAppOnly()) {
            return $redirect;
        }

        if ($this->cart->isEmpty()) {
            return redirect()->route('cart.show')->with('error', 'Panier vide.');
        }

        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email'],
            'otp_code' => ['required', 'string', 'size:'.config('commerce.otp.length', 6)],
            'customer_phone' => ['required', 'string', 'max:32'],
            'delivery_address_text' => ['required', 'string', 'max:2000'],
            'payment_method' => ['required', 'in:cash_on_delivery,airtel_money,mtn_momo'],
            'customer_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            // ORD-01 : panier revérifié AVANT de consommer le code (prix changé, rupture…).
            $this->checkout->preflight();

            // SEC-05 : l'OTP rattache la commande à un compte client, sans ouvrir de session.
            $customer = $this->otp->verify($data['customer_email'], $data['otp_code']);

            $order = $this->checkout->placeOrder($customer, $data);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('order.show', $order->uuid)
            ->with('success', 'Commande enregistrée.');
    }
}
