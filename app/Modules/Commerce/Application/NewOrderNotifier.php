<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Models\User;
use App\Modules\Admin\Domain\Authorization\Role;
use App\Modules\Commerce\Domain\Models\CommerceSetting;
use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Commerce\Mail\NewOrderMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

use function Illuminate\Support\defer;

/** Prévient la boutique par e-mail à chaque commande enregistrée (site ou WhatsApp). */
final class NewOrderNotifier
{
    public const SETTING_KEY = 'order_notification_emails';

    /** À appeler après la validation de la transaction qui enregistre la commande. */
    public function notify(Order $order): void
    {
        $orderId = $order->id;

        // Envoi après la réponse : un serveur SMTP lent ou en panne ne gêne pas le client.
        defer(function () use ($orderId): void {
            try {
                $order = Order::query()->with('items')->findOrFail($orderId);
                $recipients = $this->recipients();
            } catch (\Throwable $e) {
                $this->logFailure($orderId, $e->getMessage());

                return;
            }

            if ($recipients === []) {
                $this->logFailure($orderId, 'Aucun destinataire.');
            }

            // Un envoi par adresse : une adresse refusée ne prive pas les autres du message.
            foreach ($recipients as $email) {
                try {
                    Mail::to($email)->send(new NewOrderMail($order));
                } catch (\Throwable $e) {
                    $this->logFailure($orderId, $e->getMessage());
                }
            }
        });
    }

    /**
     * Adresses choisies dans l'admin, sinon celles des comptes administrateurs.
     *
     * @return list<string>
     */
    public function recipients(): array
    {
        $configured = $this->configuredRecipients();

        return $configured !== []
            ? $configured
            : array_values(User::query()->where('role', Role::Admin->value)->orderBy('id')->pluck('email')->all());
    }

    /** @return list<string> */
    public function configuredRecipients(): array
    {
        $stored = CommerceSetting::getValue(self::SETTING_KEY);

        return is_array($stored) ? array_values(array_filter($stored, 'is_string')) : [];
    }

    private function logFailure(int $orderId, string $error): void
    {
        Log::warning('Commande enregistrée mais e-mail à la boutique non envoyé.', [
            'order_id' => $orderId,
            'error' => $error,
        ]);
    }
}
