<?php

declare(strict_types=1);

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Domain\Authorization\Ability;
use App\Modules\Commerce\Application\NewOrderNotifier;
use App\Modules\Commerce\Domain\Models\CommerceSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CommerceSettingsController extends Controller
{
    private const MAX_NOTIFICATION_EMAILS = 5;

    public function __construct(private NewOrderNotifier $notifier) {}

    public function edit(): View
    {
        // Ces e-mails contiennent les coordonnées des clients : seuls les rôles qui y ont
        // déjà accès voient et choisissent les destinataires.
        $canManageRecipients = Gate::allows(Ability::ViewCustomerData->value);

        return view('admin::commerce.settings', [
            'shippingFee' => CommerceSetting::shippingFeeMinor(),
            'freeShippingThreshold' => CommerceSetting::freeShippingThresholdMinor(),
            'onOrderDelay' => CommerceSetting::onOrderDelay(),
            'canManageRecipients' => $canManageRecipients,
            'notificationEmails' => $canManageRecipients ? implode(', ', $this->notifier->configuredRecipients()) : '',
            'currentRecipients' => $canManageRecipients ? $this->notifier->recipients() : [],
            'deliveryCity' => config('commerce.delivery.city', 'Brazzaville'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'shipping_fee_minor' => ['required', 'integer', 'min:0'],
            'free_shipping_threshold_minor' => ['sometimes', 'required', 'integer', 'min:0'],
            'on_order_delay' => ['sometimes', 'required', 'string', 'max:40'],
            'order_notification_emails' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        $emails = null;
        if (array_key_exists('order_notification_emails', $data)) {
            Gate::authorize(Ability::ViewCustomerData->value);
            $emails = $this->parseEmails((string) $data['order_notification_emails']);
        }

        CommerceSetting::setValue('shipping_fee_minor', (int) $data['shipping_fee_minor']);
        if (isset($data['free_shipping_threshold_minor'])) {
            CommerceSetting::setValue('free_shipping_threshold_minor', (int) $data['free_shipping_threshold_minor']);
        }
        if (isset($data['on_order_delay'])) {
            CommerceSetting::setValue('on_order_delay', trim($data['on_order_delay']));
        }

        if ($emails !== null) {
            CommerceSetting::setValue(NewOrderNotifier::SETTING_KEY, $emails);
        }

        return back()->with('success', 'Paramètres commerce mis à jour.');
    }

    /** Envoi immédiat, pour vérifier que les e-mails de commande arrivent bien. */
    public function sendTestEmail(): RedirectResponse
    {
        $recipients = $this->notifier->recipients();
        if ($recipients === []) {
            return back()->with('error', 'Aucune adresse à qui envoyer l\'e-mail de test.');
        }
        if (in_array(config('mail.default'), ['log', 'array'], true)) {
            return back()->with('error', 'L\'envoi d\'e-mails n\'est pas configuré sur le serveur (MAIL_MAILER dans le fichier .env).');
        }

        try {
            foreach ($recipients as $email) {
                Mail::raw(
                    'Ceci est un test : les e-mails de nouvelle commande de nasande.cg arriveront à cette adresse.',
                    fn ($message) => $message->to($email)->subject('Test des e-mails de commande nasande.cg'),
                );
            }
        } catch (\Throwable $e) {
            Log::warning('E-mail de test des commandes non envoyé.', ['error' => $e->getMessage()]);

            return back()->with('error', 'L\'e-mail de test n\'est pas parti. Vérifiez les réglages MAIL_* du serveur ; le détail est dans le journal du site.');
        }

        return back()->with('success', 'E-mail de test envoyé à '.implode(', ', $recipients).'. Regardez aussi dans les spams.');
    }

    /**
     * @return list<string>
     *
     * @throws ValidationException
     */
    private function parseEmails(string $input): array
    {
        $emails = array_values(array_unique(preg_split('/[\s,;]+/', strtolower($input), -1, PREG_SPLIT_NO_EMPTY) ?: []));

        $validator = Validator::make(['emails' => $emails], [
            'emails' => ['array', 'max:'.self::MAX_NOTIFICATION_EMAILS],
            'emails.*' => ['email'],
        ], [
            'emails.max' => 'Indiquez au plus :max adresses e-mail.',
            'emails.*.email' => 'L\'adresse « :input » n\'est pas valide.',
        ]);
        if ($validator->fails()) {
            throw ValidationException::withMessages(['order_notification_emails' => $validator->errors()->first()]);
        }

        return $emails;
    }
}
