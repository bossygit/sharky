<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\StockAlertPhone;
use App\Modules\Commerce\Application\StockAlertService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** « Prévenez-moi sur WhatsApp » : inscription à l'alerte de retour en stock d'un produit. */
class StockAlertController extends Controller
{
    public function __construct(private StockAlertService $alerts) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('stockAlert', [
            'variant_id' => ['required', 'integer'],
            'phone' => ['required', 'string', 'max:32'],
            // Champ invisible : rempli seulement par les robots.
            'website' => ['nullable', 'string', 'max:0'],
        ], [
            'phone.required' => 'Indiquez votre numéro WhatsApp.',
            'website.max' => 'Envoi refusé.',
        ]);

        $variant = Variant::query()->with('product')->whereKey((int) $data['variant_id'])->first();
        $product = $variant?->product;
        if ($variant === null || $product === null || $product->status !== 'published') {
            abort(404);
        }

        $back = redirect()->to(url($product->canonical_path).'#alerte-stock');

        $phone = StockAlertPhone::normalize((string) $data['phone']);
        if ($phone === null) {
            return $back->withInput()->withErrors(
                ['phone' => 'Numéro non reconnu. Exemple : 06 993 74 91, ou avec l\'indicatif du pays : +243 81 234 5678.'],
                'stockAlert',
            );
        }

        if ($this->alerts->isAvailable($variant)) {
            return $back->with('stock_alert', 'Bonne nouvelle : ce produit est déjà disponible, vous pouvez le commander dès maintenant.');
        }

        $this->alerts->subscribe($variant, $phone);

        return $back->with('stock_alert', 'C\'est noté ! Nous vous enverrons un message WhatsApp dès que ce produit sera de nouveau disponible.');
    }
}
