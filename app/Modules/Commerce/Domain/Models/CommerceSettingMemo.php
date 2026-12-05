<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain\Models;

/** Cache mémoire des paramètres commerce, limité à la requête courante (liaison « scoped »). */
final class CommerceSettingMemo
{
    /** @var array<string, mixed> */
    public array $values = [];
}
