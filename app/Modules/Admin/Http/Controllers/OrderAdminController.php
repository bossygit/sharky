<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Commerce\Application\ManualPaymentConfirmation;
use App\Modules\Commerce\Domain\Exceptions\InvalidOrderTransition;
use App\Modules\Commerce\Domain\Exceptions\PaymentConfirmationRejected;
use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Commerce\Domain\Models\PaymentWebhookEvent;
use App\Modules\Commerce\Domain\OrderStatus;
use App\Modules\Commerce\Domain\PaymentStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrderAdminController extends Controller
{
    public function index(Request $request): View
    {
        $query = Order::query()->with('items')->latest('placed_at');

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $orders = $query->paginate(25)->withQueryString();

        return view('admin::orders.index', compact('orders'));
    }

    public function show(Order $order): View
    {
        $order->load(['items.variant', 'payments.confirmedBy', 'user', 'statusHistory.actor']);

        $webhookEvents = PaymentWebhookEvent::query()
            ->whereIn('order_payment_id', $order->payments->pluck('id'))
            ->latest('id')
            ->limit(50)
            ->get();

        return view('admin::orders.show', compact('order', 'webhookEvents'));
    }

    /** Changement de statut contrôlé (PAY-03) : seules les transitions autorisées sont acceptées. */
    public function updateStatus(Request $request, Order $order, ManualPaymentConfirmation $confirmation): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)],
            'payment_status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'transaction_id' => ['nullable', 'string', 'max:128'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            DB::transaction(function () use ($order, $data, $request, $confirmation) {
                $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $actor = $request->user()?->id;

                $order->transitionTo(OrderStatus::from($data['status']), 'admin', $actor, $data['note'] ?? null);
                if (($data['payment_status'] ?? null) === PaymentStatus::Paid->value) {
                    // « payé » vaut encaissement du total : même confirmation tracée que le formulaire dédié.
                    $confirmation->confirm($order, $request->user(), $data['transaction_id'] ?? null, (int) $order->total_minor, $data['note'] ?? null);
                } elseif (! empty($data['payment_status'])) {
                    $order->changePaymentStatus(PaymentStatus::from($data['payment_status']), 'admin', $actor, $data['note'] ?? null);
                }
            });
        } catch (PaymentConfirmationRejected|InvalidOrderTransition $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Statut commande mis à jour.');
    }

    /** Coordonnées d'une commande WhatsApp, reprises de la conversation par la boutique. */
    public function updateCustomer(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->isWhatsApp(), 404);

        $data = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:32'],
            'delivery_address_text' => ['nullable', 'string', 'max:2000'],
            'customer_email' => ['nullable', 'email', 'max:255'],
        ]);
        $data = array_map(fn (?string $value) => $value !== null && trim($value) !== '' ? trim($value) : null, $data);

        DB::transaction(function () use ($order, $data, $request) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $order->fill($data);
            if (! $order->isDirty()) {
                return;
            }
            $changed = array_keys($order->getDirty());
            $order->save();
            $order->recordHistory('admin', $request->user()?->id, 'Coordonnées client mises à jour ('.implode(', ', $changed).').');
        });

        return back()->with('success', 'Coordonnées du client enregistrées.');
    }

    /** Confirmation manuelle d'un paiement, avec preuve (PAY-04, décision métier : ID transaction obligatoire). */
    public function confirmPayment(Request $request, Order $order, ManualPaymentConfirmation $confirmation): RedirectResponse
    {
        $data = $request->validate([
            'transaction_id' => ['nullable', 'string', 'max:128'],
            'amount_received_minor' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $confirmation->confirm(
                $order,
                $request->user(),
                $data['transaction_id'] ?? null,
                (int) $data['amount_received_minor'],
                $data['note'] ?? null,
            );
        } catch (PaymentConfirmationRejected|InvalidOrderTransition $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Paiement confirmé.');
    }
}
