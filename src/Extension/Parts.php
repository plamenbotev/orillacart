<?php

declare(strict_types=1);

namespace OrillaCart\Extension;

/**
 * The parts of the shop the registry hands out, by their types, for an add-on with a container of its own: they become
 * services of it, and its classes ask for them in their constructors. With Symfony's:
 *
 *     $services->register(Registry::class)->setSynthetic(true);
 *     foreach (Parts::all() as $type => $method) {
 *         $services->register($type, $type)->setFactory([new Reference(Registry::class), $method]);
 *     }
 *
 * and once it is built, in the orillacart_extensions callback: $container->set(Registry::class, $registry). A part is
 * then made when something first needs it. What an add-on declares to get, its Store and its Database, is not here: put
 * it in the container as the registry answers it. Since version 42.
 */
final class Parts
{
    /** @return array<class-string, string> the method of Registry that gives each */
    public static function all(): array
    {
        return [
            Order\Orders::class => 'orders',
            Catalog\Products::class => 'products',
            Customer\Customers::class => 'customers',
            Notifications\Emails::class => 'emails',
            Marketing\Newsletter::class => 'newsletter',
            Marketing\Coupons::class => 'coupons',
            Order\CreatesOrders::class => 'orderCreation',
            Catalog\WritesProducts::class => 'productWriting',
            Catalog\AttributeSets::class => 'attributeSets',
            Catalog\Brands::class => 'brands',
            Catalog\Makers::class => 'makers',
            Data\SharedFields::class => 'sharedFields',
            Catalog\Categories::class => 'categories',
            Catalog\Catalog::class => 'catalog',
            Cart\ShopperCart::class => 'shopperCart',
            Catalog\ProductLanguages::class => 'productLanguages',
            Order\OrderPrices::class => 'orderPrices',
            Storefront\Templates::class => 'templates',
            Event\Events::class => 'events',
            Background\Jobs::class => 'jobs',
            Data\Transactions::class => 'transactions',
            Shop::class => 'shop',
            Storefront\Page::class => 'page',
            Limit\Limits::class => 'limits',
            Web\Requests::class => 'web',
            Security\Secrets::class => 'secrets',
            SettingRules::class => 'settingRules',
            SavedSettings::class => 'savedSettings',
            Log::class => 'log',
        ];
    }
}
