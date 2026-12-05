<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Modules\Commerce\Domain\Models\Order;
use RuntimeException;

/** Message pré-rempli et lien wa.me d'une commande WhatsApp. */
final class WhatsAppOrderMessage
{
    public function text(Order $order): string
    {
        $lines = [
            'Bonjour nasande.cg, je souhaite passer cette commande :',
            '',
            'Commande '.$order->order_number,
        ];
        foreach ($order->items as $item) {
            $lines[] = sprintf('- %s × %d : %s', $item->title, $item->quantity, $this->money($item->line_total_minor));
        }
        $lines[] = 'Sous-total : '.$this->money($order->subtotal_minor);
        $lines[] = sprintf('Livraison (%s) : %s', $order->delivery_city, $this->money($order->shipping_minor));
        $lines[] = 'Total : '.$this->money($order->total_minor);
        $lines[] = '';
        // Invite le client à donner d'emblée ce qu'il faut pour livrer.
        $lines[] = 'Mon nom : ';
        $lines[] = 'Quartier et adresse de livraison : ';
        $lines[] = '';
        $lines[] = 'Récapitulatif : '.route('order.show', $order->uuid);

        return implode("\n", $lines);
    }

    public function url(Order $order): string
    {
        return 'https://wa.me/'.$this->number().'?text='.rawurlencode($this->text($order));
    }

    /** Numéro international, chiffres seuls (« +242 06 478 14 14 » → « 242064781414 »). */
    public function number(): string
    {
        $number = preg_replace('/\D+/', '', (string) config('commerce.whatsapp.number')) ?? '';
        if ($number === '') {
            throw new RuntimeException('Numéro WhatsApp des commandes non configuré (COMMERCE_WHATSAPP_NUMBER).');
        }

        return $number;
    }

    private function money(int $minor): string
    {
        // Espaces normales : WhatsApp affiche mal certaines espaces insécables.
        return number_format($minor, 0, ',', ' ').' FCFA';
    }
}
