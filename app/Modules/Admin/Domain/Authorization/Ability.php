<?php

declare(strict_types=1);

namespace App\Modules\Admin\Domain\Authorization;

/**
 * Capacités du back-office. Chaque valeur est enregistrée comme Gate Laravel
 * (voir AppServiceProvider) et utilisable via `can:<valeur>` dans les routes.
 */
enum Ability: string
{
    case ViewDashboard = 'view-dashboard';
    case ManageCatalog = 'manage-catalog';
    case ReviewEnrichment = 'review-enrichment';
    case ViewOrders = 'view-orders';
    case ViewCustomerData = 'view-customer-data';
    case ManageOrders = 'manage-orders';
    case ManageCommerceSettings = 'manage-commerce-settings';
    case ManageSearch = 'manage-search';
    case ViewDemand = 'view-demand';
    case ManageDemand = 'manage-demand';
}
