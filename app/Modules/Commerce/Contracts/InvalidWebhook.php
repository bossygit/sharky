<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Contracts;

use RuntimeException;

/** Notification rejetée : signature absente ou invalide, secret non configuré, contenu inexploitable. */
final class InvalidWebhook extends RuntimeException {}
