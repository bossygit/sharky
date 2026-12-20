<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

/**
 * Numéro WhatsApp saisi par un visiteur → format international, chiffres seuls (wa.me, Cloud API).
 *
 *  - « 06 993 74 91 » (numéro congolais local, 9 chiffres commençant par 0) → 242069937491
 *  - « +242 06 993 74 91 », « 00242069937491 », « 242069937491 » → 242069937491
 *  - autre pays : obligatoirement avec l'indicatif (« +243 81 234 5678 ») → 243812345678
 */
final class StockAlertPhone
{
    public static function normalize(string $input): ?string
    {
        $raw = trim($input);
        $international = str_starts_with($raw, '+') || str_starts_with($raw, '00');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (str_starts_with($raw, '00')) {
            $digits = substr($digits, 2);
        }

        if (! $international) {
            if (strlen($digits) === 9 && $digits[0] === '0') {
                $digits = '242'.$digits; // Congo-Brazzaville : le 0 est conservé après l'indicatif
            } elseif (! (strlen($digits) === 12 && str_starts_with($digits, '242'))) {
                return null;
            }
        }

        return preg_match('/^[1-9]\d{7,14}$/', $digits) === 1 ? $digits : null;
    }
}
