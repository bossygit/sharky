<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Infrastructure\Payments;

use App\Modules\Commerce\Contracts\InvalidWebhook;
use App\Modules\Commerce\Contracts\WebhookNotification;
use Illuminate\Http\Request;

/**
 * Vérification HMAC et normalisation des notifications Mobile Money (PAY-01/02).
 *
 * ⚠️ Les noms d'en-têtes et de champs sont ceux supposés par l'intégration actuelle :
 * ils ne proviennent d'aucun contrat opérateur présent dans le dépôt et doivent être
 * validés contre la documentation officielle MTN MoMo / Airtel Money avant activation.
 */
final class SignedWebhookParser
{
    private const SUCCEEDED = ['success', 'successful', 'succeeded', 'ts', 'paid', 'completed'];

    private const FAILED = ['failed', 'failure', 'tf', 'rejected', 'cancelled', 'canceled', 'expired', 'declined'];

    private const PENDING = ['pending', 'tip', 'in_progress', 'processing', 'initiated'];

    /**
     * @param  list<string>  $referenceFields  champs portant NOTRE référence (ex. MTN-NAS-…)
     * @param  list<string>  $transactionFields  champs portant l'identifiant de transaction opérateur
     */
    public function parse(
        Request $request,
        string $secret,
        string $signatureHeader,
        array $referenceFields,
        array $transactionFields,
    ): WebhookNotification {
        if ($secret === '') {
            throw new InvalidWebhook('Secret webhook non configuré.');
        }

        $signature = (string) $request->header($signatureHeader, '');
        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            throw new InvalidWebhook('Signature invalide.');
        }

        $reference = $this->firstString($request, $referenceFields);
        if ($reference === null) {
            throw new InvalidWebhook('Référence de paiement manquante.');
        }

        return new WebhookNotification(
            eventKey: $this->eventKey($request),
            providerReference: $reference,
            transactionId: $this->firstString($request, $transactionFields),
            status: $this->normalizeStatus((string) $request->input('status', '')),
            amountMinor: $this->amount($request->input('amount')),
            currency: $this->currency($request->input('currency')),
        );
    }

    /** Clé d'idempotence : en-tête opérateur s'il existe, sinon empreinte du contenu signé. */
    private function eventKey(Request $request): string
    {
        $header = trim((string) $request->header('X-Idempotency-Key', ''));

        return $header !== '' ? mb_substr($header, 0, 191) : 'sha256:'.hash('sha256', $request->getContent());
    }

    private function normalizeStatus(string $raw): string
    {
        $status = strtolower(trim($raw));

        return match (true) {
            in_array($status, self::SUCCEEDED, true) => WebhookNotification::SUCCEEDED,
            in_array($status, self::FAILED, true) => WebhookNotification::FAILED,
            in_array($status, self::PENDING, true) => WebhookNotification::PENDING,
            default => WebhookNotification::UNKNOWN,
        };
    }

    /** Montant en FCFA (XAF n'a pas de subdivision) ; null si absent ou non entier. */
    private function amount(mixed $raw): ?int
    {
        if (! is_numeric($raw)) {
            return null;
        }
        $value = (float) $raw;

        return floor($value) === $value && $value >= 0 ? (int) $value : null;
    }

    private function currency(mixed $raw): ?string
    {
        $currency = strtoupper(trim((string) $raw));

        return preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : null;
    }

    /** @param  list<string>  $fields */
    private function firstString(Request $request, array $fields): ?string
    {
        foreach ($fields as $field) {
            $value = $request->input($field);
            if (is_scalar($value) && trim((string) $value) !== '') {
                return mb_substr(trim((string) $value), 0, 128);
            }
        }

        return null;
    }
}
