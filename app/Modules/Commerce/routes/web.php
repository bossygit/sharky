<?php

declare(strict_types=1);

use App\Modules\Commerce\Http\Controllers\CartController;
use App\Modules\Commerce\Http\Controllers\CheckoutController;
use App\Modules\Commerce\Http\Controllers\OrderController;
use App\Modules\Commerce\Http\Controllers\PaymentWebhookController;
use App\Modules\Commerce\Http\Controllers\StockAlertController;
use App\Modules\Commerce\Http\Controllers\WhatsAppOrderController;
use Illuminate\Support\Facades\Route;

Route::get('/panier', [CartController::class, 'show'])->name('cart.show');
Route::get('/panier/panneau', [CartController::class, 'drawer'])->name('cart.drawer');
Route::post('/panier/ajouter', [CartController::class, 'add'])->name('cart.add');
Route::patch('/panier/{variantId}', [CartController::class, 'update'])->name('cart.update');
Route::delete('/panier/{variantId}', [CartController::class, 'remove'])->name('cart.remove');

Route::get('/checkout', [CheckoutController::class, 'show'])->name('checkout.show');
Route::post('/checkout/otp', [CheckoutController::class, 'sendOtp'])->middleware('throttle:5,1')->name('checkout.otp');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('checkout.store');

Route::get('/commande/{uuid}', [OrderController::class, 'show'])->name('order.show');

// Commandes par WhatsApp (config commerce.whatsapp) : débit borné, chaque envoi crée une commande.
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/commande/whatsapp', [WhatsAppOrderController::class, 'fromProduct'])->name('whatsapp.order.product');
    Route::post('/panier/whatsapp', [WhatsAppOrderController::class, 'fromCart'])->name('whatsapp.order.cart');
});
// Alerte « retour en stock » par WhatsApp (fiche d'un produit indisponible).
Route::post('/alerte-stock', [StockAlertController::class, 'store'])->middleware('throttle:5,1')->name('stock-alert.store');

Route::get('/commande/{uuid}/whatsapp', [WhatsAppOrderController::class, 'open'])->name('order.whatsapp');

// SEC-09 : débit borné sur les webhooks (URLs inchangées).
Route::middleware('throttle:120,1')->group(function () {
    Route::post('/webhooks/payments/airtel', [PaymentWebhookController::class, 'airtel'])->name('webhooks.payments.airtel');
    Route::post('/webhooks/payments/mtn', [PaymentWebhookController::class, 'mtn'])->name('webhooks.payments.mtn');
});
