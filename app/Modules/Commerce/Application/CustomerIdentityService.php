<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class CustomerIdentityService
{
    /**
     * Rattache une commande passée par un visiteur (non authentifié) à un compte client.
     *
     * Règles de sécurité (SEC-01) :
     *  - aucune session n'est ouverte : saisir un email ne prouve pas qu'on le possède ;
     *  - un compte existant n'est jamais modifié depuis le formulaire public ;
     *  - un compte non client (admin, éditeur…) n'est jamais rattaché : la commande reste
     *    identifiée par son seul `customer_email` (retour null).
     */
    public function resolveForGuestCheckout(string $email, string $name): ?User
    {
        $email = Str::lower(trim($email));
        $name = trim($name);

        $user = User::query()->createOrFirst(
            ['email' => $email],
            [
                'name' => $name !== '' ? $name : Str::before($email, '@'),
                // Mot de passe aléatoire jamais communiqué : le compte ne permet pas de se connecter.
                'password' => Hash::make(Str::random(40)),
            ],
        );

        // Un compte créé ici reçoit le rôle par défaut de la colonne (`customer`).
        $role = $user->role ?? $user->fresh()?->role;

        return $role === 'customer' ? $user : null;
    }
}
