<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Domain\Models\StockAlert;
use App\Modules\Commerce\Infrastructure\WhatsAppCloudClient;

/**
 * Alertes « retour en stock » par WhatsApp.
 *
 *  1. Sur la fiche d'un produit indisponible, le visiteur laisse son numéro WhatsApp (subscribe).
 *  2. Quand le produit redevient commandable (stock remis, passage « sur commande », variante
 *     réactivée, produit publié), ses alertes passent « à prévenir » (release).
 *  3. Envoi : automatique si l'API WhatsApp Cloud est configurée (SendStockAlertJob), sinon depuis
 *     l'admin en un clic (lien wa.me avec le message pré-rempli, envoyé depuis le WhatsApp de la
 *     boutique). Un échec de l'envoi automatique laisse l'alerte « à prévenir » dans l'admin.
 *
 * Chaque visiteur n'est prévenu qu'une fois par produit.
 */
class StockAlertService
{
    /** Alertes envoyées conservées ce nombre de jours, puis supprimées (stock-alerts:sweep). */
    public const RETENTION_DAYS = 90;

    public function __construct(private readonly WhatsAppCloudClient $whatsApp) {}

    /** Inscrit un numéro (idempotent : une seule alerte en cours par produit et par numéro). */
    public function subscribe(Variant $variant, string $phone): StockAlert
    {
        return StockAlert::query()->firstOrCreate(
            [
                'variant_id' => $variant->id,
                'phone' => $phone,
                'status' => StockAlert::PENDING,
            ],
        );
    }

    public function isAvailable(Variant $variant): bool
    {
        $variant->loadMissing('product');

        return $variant->isOrderable()
            && $variant->product !== null
            && $variant->product->status === 'published';
    }

    /**
     * Le produit est-il revenu ? Si oui, ses alertes en attente passent « à prévenir » et partent
     * automatiquement quand l'API est configurée.
     *
     * @return int nombre d'alertes libérées
     */
    public function release(Variant $variant): int
    {
        if (! StockAlert::query()->where('variant_id', $variant->id)->where('status', StockAlert::PENDING)->exists()) {
            return 0;
        }
        if (! $this->isAvailable($variant)) {
            return 0;
        }

        $ids = StockAlert::query()
            ->where('variant_id', $variant->id)
            ->where('status', StockAlert::PENDING)
            ->pluck('id');

        StockAlert::query()->whereKey($ids)->update(['status' => StockAlert::READY, 'ready_at' => now()]);

        if ($this->whatsApp->isConfigured()) {
            foreach ($ids as $id) {
                SendStockAlertJob::dispatch((int) $id)->afterCommit();
            }
        }

        return $ids->count();
    }

    public function releaseProduct(Product $product): int
    {
        return (int) $product->variants()->get()->sum(fn (Variant $variant) => $this->release($variant));
    }

    /**
     * Rattrapage : libère les alertes de tous les produits revenus, quel que soit le chemin du
     * changement (import, requête directe…). Lancé par stock-alerts:sweep.
     */
    public function releaseAll(): int
    {
        $variantIds = StockAlert::query()->where('status', StockAlert::PENDING)->distinct()->pluck('variant_id');

        return (int) Variant::query()->whereKey($variantIds)->with('product')->get()
            ->sum(fn (Variant $variant) => $this->release($variant));
    }

    /** Envoie une alerte « à prévenir » par l'API WhatsApp Cloud et la marque envoyée. */
    public function sendAutomatically(StockAlert $alert): void
    {
        $variant = $alert->variant;
        $product = $variant?->product;
        if ($alert->status !== StockAlert::READY || $product === null) {
            return;
        }

        $alert->increment('attempts');
        try {
            $this->whatsApp->sendTemplate(
                $alert->phone,
                (string) config('services.whatsapp_cloud.stock_alert_template'),
                (string) config('services.whatsapp_cloud.language', 'fr'),
                [$this->productName($variant), url($product->canonical_path)],
            );
        } catch (\Throwable $e) {
            $alert->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);
            throw $e;
        }

        $this->markNotified($alert, StockAlert::VIA_API);
    }

    public function markNotified(StockAlert $alert, string $via): void
    {
        $alert->update([
            'status' => StockAlert::NOTIFIED,
            'notified_at' => now(),
            'notified_via' => $via,
            'last_error' => null,
        ]);
    }

    /** Message envoyé au client (même texte que le modèle WhatsApp de l'envoi automatique). */
    public function messageText(StockAlert $alert): string
    {
        $variant = $alert->variant;
        $product = $variant?->product;

        return implode("\n", [
            sprintf('Bonjour, bonne nouvelle : « %s » est de nouveau disponible sur nasande.cg.', $variant ? $this->productName($variant) : 'le produit'),
            'Commandez-le ici : '.($product ? url($product->canonical_path) : url('/')),
            '',
            'Vous recevez ce message car vous avez demandé à être prévenu(e) de son retour.',
        ]);
    }

    /** Lien wa.me vers le client, message pré-rempli : envoi à la main depuis l'admin. */
    public function manualUrl(StockAlert $alert): string
    {
        return 'https://wa.me/'.$alert->phone.'?text='.rawurlencode($this->messageText($alert));
    }

    /** Supprime les alertes envoyées depuis plus de RETENTION_DAYS jours (numéros de téléphone). */
    public function purgeOld(): int
    {
        return StockAlert::query()
            ->where('status', StockAlert::NOTIFIED)
            ->where('notified_at', '<', now()->subDays(self::RETENTION_DAYS))
            ->delete();
    }

    /**
     * Alertes en attente par variante (admin : quels produits faire revenir en priorité).
     *
     * @return array<int, int> variant_id => nombre d'alertes
     */
    public function pendingCountsByVariant(): array
    {
        return StockAlert::query()
            ->selectRaw('variant_id, count(*) as total')
            ->where('status', StockAlert::PENDING)
            ->groupBy('variant_id')
            ->orderByDesc('total')
            ->pluck('total', 'variant_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    private function productName(Variant $variant): string
    {
        $title = (string) $variant->product?->title;
        if ($variant->title !== null && $variant->title !== '' && $variant->title !== $title) {
            $title .= ' ('.$variant->title.')';
        }

        return $title;
    }
}
