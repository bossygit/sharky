<?php

declare(strict_types=1);

namespace App\Modules\Admin\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AdminPasswordResetMail extends Mailable
{
    public function __construct(public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Réinitialisation de votre mot de passe — nasande.cg');
    }

    public function content(): Content
    {
        return new Content(text: 'admin::mail.password-reset-text');
    }
}
