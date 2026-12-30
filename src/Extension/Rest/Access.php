<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Rest;

/**
 * Who may call an add-on's route (Route): anyone, a customer logged in, or staff whose role holds one of the shop's
 * rights. An admin screen (Admin\AdminScreen) is staff's only. Changing includes looking, and a full manager may call
 * and open every one. Since version 41.
 */
enum Access: string
{
    /** Visitors too. */
    case Anyone = 'anyone';
    /**
     * Another machine, such as a service that tells the shop what happened. It has no page of the site, so no nonce is
     * asked, and it acts for nobody: no user and no shopper's cart. The route checks itself who sent the call, by a
     * signature or a key in it. Since version 72.
     */
    case Server = 'server';
    /** Whoever is logged in; the route sees to it that they reach only what is theirs (Request::$userId). */
    case Customer = 'customer';
    /** Only who may do everything in the shop. */
    case FullManager = 'full_manager';

    case Orders = 'orders';
    case ViewOrders = 'view_orders';
    case Refunds = 'refunds';
    case Customers = 'customers';
    case ViewCustomers = 'view_customers';
    case Catalog = 'catalog';
    case ViewCatalog = 'view_catalog';
    case Marketing = 'marketing';
    case ViewMarketing = 'view_marketing';
    case ViewReports = 'view_reports';
    case Settings = 'settings';
    case ViewSettings = 'view_settings';
    case Extensions = 'extensions';
    case ViewExtensions = 'view_extensions';

    /**
     * WordPress's name of the right, for current_user_can(), where the add-on asks for itself; null for Anyone and
     * Server, who need none. Since version 42.
     */
    public function capability(): ?string
    {
        return match ($this) {
            self::Anyone, self::Server => null,
            self::Customer => 'read',
            self::FullManager => 'manage_orillacart',
            default => 'orillacart_' . $this->value,
        };
    }
}
