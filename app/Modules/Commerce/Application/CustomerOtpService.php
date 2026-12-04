<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Models\User;
use App\Modules\Commerce\Domain\Models\CustomerOtp;
use App\Modules\Commerce\Mail\CustomerOtpMail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CustomerOtpService
{
    public function send(string $email): void
    {
        $email = strtolower(trim($email));
        $length = (int) config('commerce.otp.length', 6);
        $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

        CustomerOtp::query()
            ->where('email', $email)
            ->whereNull('consumed_at')
            ->delete();

        CustomerOtp::create([
            'email' => $email,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes((int) config('commerce.otp.ttl_minutes', 10)),
        ]);

        Mail::to($email)->send(new CustomerOtpMail($code));
    }

    /** Nombre maximal de codes erronés par email avant invalidation (SEC-05). */
    private const MAX_FAILED_ATTEMPTS = 5;

    /**
     * Vérifie le code et retourne le compte client à rattacher à la commande.
     *
     * - 5 échecs par email invalident les codes en cours ; le compteur n'est pas
     *   remis à zéro par l'envoi d'un nouveau code (il expire avec la durée de vie OTP).
     * - Retourne null si l'email appartient à un compte non client (admin, éditeur) :
     *   un OTP « client » ne doit jamais servir de porte d'entrée vers un compte privilégié.
     * - Aucun compte existant n'est modifié.
     */
    public function verify(string $email, string $code): ?User
    {
        $email = strtolower(trim($email));
        $limiterKey = 'otp-verify:'.sha1($email);

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_FAILED_ATTEMPTS)) {
            $this->invalidatePending($email);

            throw new InvalidArgumentException('Trop de tentatives. Demandez un nouveau code.');
        }

        $otp = CustomerOtp::query()
            ->where('email', $email)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if (! $otp || ! Hash::check($code, $otp->code_hash)) {
            RateLimiter::hit($limiterKey, (int) config('commerce.otp.ttl_minutes', 10) * 60);
            if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_FAILED_ATTEMPTS)) {
                $this->invalidatePending($email);
            }

            throw new InvalidArgumentException('Code OTP invalide ou expiré.');
        }

        RateLimiter::clear($limiterKey);
        $otp->consumed_at = now();
        $otp->save();

        $user = User::query()->createOrFirst(
            ['email' => $email],
            [
                'name' => Str::before($email, '@'),
                'password' => Hash::make(Str::random(40)),
            ],
        );

        // Un compte créé ici reçoit le rôle par défaut de la colonne (`customer`).
        $role = $user->role ?? $user->fresh()?->role;

        return $role === 'customer' ? $user : null;
    }

    private function invalidatePending(string $email): void
    {
        CustomerOtp::query()
            ->where('email', $email)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
    }
}
