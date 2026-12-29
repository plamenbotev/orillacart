<?php

declare(strict_types=1);

namespace OrillaCart\Audit\Application;

use OrillaCart\Shared\Security\SecretKeys;

/**
 * What the change log keeps of what was sent (PLAN 1437). The values are kept only for what is named here: how the
 * shop is set up and what it sells, which is about nobody. Of everything else, an order, a customer, a gift card, an
 * add-on's own route, or a route added tomorrow, it keeps which fields were sent and not their values, so there is
 * nothing of a person in the log to find and erase. The one exception is FACTS: how much, how many, which state.
 */
final class KeptValues
{
    public const string NOT_KEPT = '(not kept)';

    /** The areas (the first part of a route) whose changes are about the shop only. */
    private const array AREAS = [
        'agent-commerce', 'attribute-sets', 'carrier-order', 'carriers', 'currencies', 'customer-settings', 'download-delivery',
        'download-storage', 'email-look', 'email-settings', 'exports', 'forms', 'imports', 'invoice-settings', 'legal-settings',
        'newsletter-settings', 'payment-method-order', 'payment-methods', 'price-rules', 'products', 'review-settings',
        'search-engine', 'search-filters', 'settings', 'settings-archive', 'setup', 'shipping-classes', 'shop-pages', 'staff-roles',
        'stock', 'stock-levels', 'stockrooms', 'storefront-settings', 'tax', 'webhooks', 'words', 'wp',
    ];

    /** Single routes about the shop only, in areas that are about people too. */
    private const array ROUTES = [
        'POST /assistant/allowances',
        'PUT /addons/extensions/{id}/settings',
        'PUT /emails/{name}',
        'PUT /gift-cards/settings',
    ];

    /**
     * What staff decide in the shop's own areas about people that says nothing of a person, by the fields' names:
     * a discount made larger, a refund's amount. Kept only where the value is a number, a date or a code (FACT).
     */
    private const array FACTS = [
        'coupons' => ['active', 'amount', 'automatic', 'buy_quantity', 'cap', 'combines', 'ends_at', 'exclude_sale_items', 'first_order_only', 'get_quantity', 'kind', 'max_subtotal', 'min_quantity', 'min_subtotal', 'per_customer_limit', 'starts_at', 'usage_limit'],
        'customers' => ['amount'],
        'gift-cards' => ['active', 'amount', 'expires_at'],
        'orders' => ['amount', 'line', 'outside', 'quantity', 'restock', 'shipping', 'status', 'store_credit'],
        'returns' => ['amount', 'outside', 'quantity', 'restock', 'store_credit'],
    ];

    /** A number, a date or a code of the shop's such as "on_hold": never words. */
    private const string FACT = '/^(?:-?\d{1,11}(?:\.\d{1,4})?|\d{4}-\d{2}-\d{2}(?:T[0-9:.+Z-]{4,20})?|[a-z][a-z_]{0,30})\z/';

    /** A field's name as the shop and its add-ons write them; anything else could be a value used as a key. */
    private const string FIELD = '/^[a-z][a-z0-9_-]{0,63}$/iD';

    /**
     * @param array<array-key, mixed> $sent
     *
     * @return array<string, mixed>
     */
    public static function of(string $method, string $route, array $sent): array
    {
        return \in_array(self::area($route), self::AREAS, true) || \in_array("{$method} {$route}", self::ROUTES, true)
            ? SecretKeys::blanked($sent)
            : self::fields($sent, self::FACTS[self::area($route)] ?? []);
    }

    /** The route's first part: "orders" of "/orders/{id}/notes". */
    public static function area(string $route): string
    {
        return explode('/', trim($route, '/'))[0];
    }

    /**
     * @param array<array-key, mixed> $sent
     * @param list<string>            $facts the fields whose value is kept where it is a fact
     *
     * @return array<string, mixed>
     */
    private static function fields(array $sent, array $facts): array
    {
        $fields = [];
        foreach ($sent as $name => $value) {
            if (\is_string($name) && preg_match(self::FIELD, $name) === 1) {
                $below = \is_array($value) ? self::fields($value, $facts) : [];
                $fields[$name] = match (true) {
                    $below !== [] => $below,
                    \in_array($name, $facts, true) && self::isFact($value) => $value,
                    default => self::NOT_KEPT,
                };
            }
        }

        return $fields;
    }

    private static function isFact(mixed $value): bool
    {
        return $value === null || \is_bool($value) || \is_int($value) || \is_float($value) || (\is_string($value) && preg_match(self::FACT, $value) === 1);
    }
}
