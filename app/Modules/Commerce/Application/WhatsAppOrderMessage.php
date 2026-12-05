<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Modules\Commerce\Domain\Models\Order;
use RuntimeException;

/** Messages pré-remplis et liens wa.me : commande WhatsApp, demande d'un produit indisponible. */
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
        return $this->link($this->text($order));
    }

    /** Produit en rupture : le client demande s'il peut le commander quand même, ou quand il revient. */
    public function productRequestText(string $title, string $productUrl): string
    {
        return implode("\n", [
            sprintf('Bonjour nasande.cg, je suis intéressé(e) par « %s », indiqué indisponible sur le site.', $title),
            'Est-il possible de le commander, ou de me prévenir quand il revient ?',
            '',
            $productUrl,
        ]);
    }

    public function productRequestUrl(string $title, string $productUrl): string
    {
        return $this->link($this->productRequestText($title, $productUrl));
    }

    private function link(string $text): string
    {
        return 'https://wa.me/'.$this->number().'?text='.rawurlencode($text);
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
