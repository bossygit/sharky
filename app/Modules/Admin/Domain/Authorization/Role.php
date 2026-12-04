<?php

declare(strict_types=1);

namespace App\Modules\Admin\Domain\Authorization;

/**
 * Rôles applicatifs (colonne users.role). Matrice validée lors de l'audit
 * (AUDIT_TECHNIQUE.md §10.3) : chaque rôle n'a que les capacités nécessaires.
 */
enum Role: string
{
    case Admin = 'admin';
    case CatalogEditor = 'catalog-editor';
    case OrderManager = 'order-manager';
    case SalesManager = 'sales-manager';
    case Analyst = 'analyst';
    case Customer = 'customer';

    /** @return list<Ability> */
    public function abilities(): array
    {
        return match ($this) {
            self::Admin => Ability::cases(),
            self::CatalogEditor => [
                Ability::ViewDashboard,
                Ability::ManageCatalog,
                Ability::ReviewEnrichment,
            ],
            self::OrderManager => [
                Ability::ViewDashboard,
                Ability::ViewOrders,
                Ability::ViewCustomerData,
                Ability::ManageOrders,
            ],
            self::SalesManager => [
                Ability::ViewDashboard,
                Ability::ManageCommerceSettings,
                Ability::ManageSearch,
                Ability::ViewDemand,
                Ability::ManageDemand,
            ],
            // Lecture seule, sans données personnelles complètes des clients.
            self::Analyst => [
                Ability::ViewDashboard,
                Ability::ViewDemand,
                Ability::ViewOrders,
            ],
            self::Customer => [],
        };
    }

    public function grants(Ability $ability): bool
    {
        return in_array($ability, $this->abilities(), true);
    }

    public function isBackOffice(): bool
    {
        return $this !== self::Customer;
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::CatalogEditor => 'Éditeur catalogue',
            self::OrderManager => 'Gestionnaire des commandes',
            self::SalesManager => 'Gestionnaire commercial',
            self::Analyst => 'Analyste',
            self::Customer => 'Client',
        };
    }

    /** @return list<string> */
    public static function backOfficeValues(): array
    {
        return array_values(array_map(
            fn (self $role) => $role->value,
            array_filter(self::cases(), fn (self $role) => $role->isBackOffice()),
        ));
    }
}
