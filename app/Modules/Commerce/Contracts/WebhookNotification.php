<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Contracts;

/**
 * Notification opérateur vérifiée (signature OK) et normalisée.
 *
 * status : succeeded | failed | pending | unknown
 */
final class WebhookNotification
{
    public const SUCCEEDED = 'succeeded';

    public const FAILED = 'failed';

    public const PENDING = 'pending';

    public const UNKNOWN = 'unknown';

    public function __construct(
        public readonly string $eventKey,
        public readonly ?string $providerReference,
        public readonly ?string $transactionId,
        public readonly string $status,
        public readonly ?int $amountMinor,
        public readonly ?string $currency,
    ) {}
}
