<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Commerce\Domain\Models\CommerceSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class CommerceSettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin::commerce.settings', [
            'shippingFee' => CommerceSetting::shippingFeeMinor(),
            'freeShippingThreshold' => CommerceSetting::freeShippingThresholdMinor(),
            'onOrderDelay' => CommerceSetting::onOrderDelay(),
            'deliveryCity' => config('commerce.delivery.city', 'Brazzaville'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'shipping_fee_minor' => ['required', 'integer', 'min:0'],
            'free_shipping_threshold_minor' => ['sometimes', 'required', 'integer', 'min:0'],
            'on_order_delay' => ['sometimes', 'required', 'string', 'max:40'],
        ]);

        CommerceSetting::setValue('shipping_fee_minor', (int) $data['shipping_fee_minor']);
        if (isset($data['free_shipping_threshold_minor'])) {
            CommerceSetting::setValue('free_shipping_threshold_minor', (int) $data['free_shipping_threshold_minor']);
        }
        if (isset($data['on_order_delay'])) {
            CommerceSetting::setValue('on_order_delay', trim($data['on_order_delay']));
        }

        return back()->with('success', 'Paramètres commerce mis à jour.');
    }
}
