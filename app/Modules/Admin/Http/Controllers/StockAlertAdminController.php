<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\StockAlertService;
use App\Modules\Commerce\Domain\Models\StockAlert;
use App\Modules\Commerce\Infrastructure\WhatsAppCloudClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Ventes → Alertes stock : visiteurs à prévenir du retour d'un produit, sur WhatsApp. */
class StockAlertAdminController extends Controller
{
    private const STATUSES = [StockAlert::READY, StockAlert::PENDING, StockAlert::NOTIFIED];

    public function __construct(private StockAlertService $alerts) {}

    public function index(Request $request, WhatsAppCloudClient $whatsApp): View
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? (string) $request->query('status') : StockAlert::READY;

        $alerts = StockAlert::query()
            ->with('variant.product')
            ->where('status', $status)
            ->orderByDesc($status === StockAlert::NOTIFIED ? 'notified_at' : ($status === StockAlert::READY ? 'ready_at' : 'created_at'))
            ->paginate(50)
            ->withQueryString();

        $counts = StockAlert::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();

        // Produits les plus attendus : ceux à faire revenir en priorité.
        $waited = $this->alerts->pendingCountsByVariant();
        $waitedVariants = Variant::withTrashed()->with('product')->whereKey(array_slice(array_keys($waited), 0, 10))->get()->keyBy('id');

        return view('admin::stock-alerts.index', [
            'alerts' => $alerts,
            'status' => $status,
            'counts' => $counts,
            'waited' => array_slice($waited, 0, 10, true),
            'waitedVariants' => $waitedVariants,
            'automatic' => $whatsApp->isConfigured(),
            'service' => $this->alerts,
        ]);
    }

    /** Ouvre WhatsApp vers le client, message pré-rempli, et marque l'alerte comme envoyée. */
    public function send(StockAlert $alert): RedirectResponse
    {
        abort_if($alert->status === StockAlert::PENDING, 404);

        $url = $this->alerts->manualUrl($alert);
        if ($alert->status === StockAlert::READY) {
            $this->alerts->markNotified($alert, StockAlert::VIA_MANUAL);
        }

        return redirect()->away($url);
    }

    /** Supprime une alerte (ex. le client ne souhaite plus être prévenu). */
    public function destroy(StockAlert $alert): RedirectResponse
    {
        $alert->delete();

        return back()->with('success', 'Alerte supprimée.');
    }
}
