<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Mail;

use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Message à la boutique : une commande vient d'être passée. */
class NewOrderMail extends Mailable
{
    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Nouvelle commande '.$this->order->order_number.' : '.$this->order->formattedTotal(),
        );
    }

    public function content(): Content
    {
        return new Content(text: 'commerce::mail.new-order-text');
    }
}
