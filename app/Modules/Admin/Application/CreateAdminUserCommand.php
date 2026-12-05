<?php

declare(strict_types=1);

namespace App\Modules\Admin\Application;

use App\Models\User;
use App\Modules\Admin\Domain\Authorization\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdminUserCommand extends Command
{
    protected $signature = 'admin:create-user
        {--email= : Email admin (obligatoire)}
        {--name=Administrateur : Nom}
        {--password= : Mot de passe (obligatoire)}
        {--role=admin : Rôle back-office (admin, catalog-editor, order-manager, sales-manager, analyst)}';

    protected $description = 'Crée ou met à jour un compte du back-office';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->option('email')));
        $name = (string) $this->option('name');
        $password = (string) $this->option('password');
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Option --email obligatoire et valide (aucune adresse par défaut).');

            return self::FAILURE;
        }
        if ($password === '') {
            $this->error('Option --password obligatoire (pas de mot de passe par défaut).');

            return self::FAILURE;
        }

        $role = Role::tryFrom((string) $this->option('role'));
        if (! $role || ! $role->isBackOffice()) {
            $this->error('Rôle invalide. Valeurs possibles : '.implode(', ', Role::backOfficeValues()).'.');

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $name,
            'password' => Hash::make($password),
            'role' => $role->value,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        $this->info("Compte prêt : {$user->email} (rôle : {$role->label()})");

        return self::SUCCESS;
    }
}
