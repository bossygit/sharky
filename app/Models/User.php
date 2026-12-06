<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Modules\Admin\Domain\Authorization\Ability;
use App\Modules\Admin\Domain\Authorization\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * `role` n'est volontairement PAS assignable en masse (SEC-09) : il ne se
     * modifie que par forceFill() dans les commandes d'administration.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function roleEnum(): ?Role
    {
        return Role::tryFrom((string) $this->role);
    }

    public function hasAbility(Ability $ability): bool
    {
        return $this->roleEnum()?->grants($ability) ?? false;
    }

    /** Accès au back-office (n'importe quel rôle autre que client). */
    public function hasBackOfficeAccess(): bool
    {
        return $this->roleEnum()?->isBackOffice() ?? false;
    }

    /** Administrateur général uniquement (SEC-02 : un éditeur n'est plus admin). */
    public function isAdmin(): bool
    {
        return $this->roleEnum() === Role::Admin;
    }

    public function isCatalogEditor(): bool
    {
        return $this->hasAbility(Ability::ManageCatalog);
    }
}
