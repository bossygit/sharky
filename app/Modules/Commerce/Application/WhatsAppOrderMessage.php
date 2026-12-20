<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Modules\Commerce\Domain\Models\CommerceSetting;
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
        $order->loadMissing('items.variant');
        $onOrder = false;
        foreach ($order->items as $item) {
            // État actuel du produit : le message est rédigé au moment où la commande est préparée.
            $itemOnOrder = $item->variant?->isOnOrder() ?? false;
            $onOrder = $onOrder || $itemOnOrder;
            $lines[] = sprintf('- %s × %d : %s%s', $item->title, $item->quantity, $this->money($item->line_total_minor), $itemOnOrder ? ' (sur commande)' : '');
        }
        $lines[] = 'Sous-total : '.$this->money($order->subtotal_minor);
        $lines[] = sprintf('Livraison (%s) : %s', $order->delivery_city, $order->shipping_minor > 0 ? $this->money($order->shipping_minor) : 'offerte');
        $lines[] = 'Total : '.$this->money($order->total_minor);
        if ($onOrder) {
            $lines[] = 'Produits sur commande : livraison sous '.CommerceSetting::onOrderDelay().'.';
        }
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

    /** Lien de contact général (bandeau du site), sans message pré-rempli. */
    public function contactUrl(): string
    {
        return 'https://wa.me/'.$this->number();
    }

    /** Numéro lisible : « 242069937491 » → « +242 06 993 74 91 » (format congolais), sinon « +chiffres ». */
    public function displayNumber(): string
    {
        $number = $this->number();

        return preg_match('/^(242)(\d{2})(\d{3})(\d{2})(\d{2})$/', $number, $m) === 1
            ? sprintf('+%s %s %s %s %s', $m[1], $m[2], $m[3], $m[4], $m[5])
            : '+'.$number;
    }

    private function link(string $text): string
    {
        return 'https://wa.me/'.$this->number().'?text='.rawurlencode($text);
    }

    /** Numéro international, chiffres seuls (« +242 06 993 74 91 » → « 242069937491 »). */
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
