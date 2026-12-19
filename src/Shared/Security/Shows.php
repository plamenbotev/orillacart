<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Security;

/**
 * The right a view needs, whichever route made it (design 79, decision 6). The REST answer is refused to a member of
 * staff without it, so a route under one right cannot hand out records of another: an order previewed under
 * Settings, a customer shown under Catalog.
 *
 * On a class, every view of the kind needs the right; ROUTES_RIGHT says the view shows nothing beyond what its route's
 * right covers (the shop's own setup, the catalog, a list of rates). On a property, the right is needed when the
 * property holds something: an email preview needs the orders' right only when it shows an order.
 *
 * A customer's own account and the public routes prove whose record it is themselves (the customer's own order, a
 * receipt's key), so the right applies to staff routes only.
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_PROPERTY)]
final readonly class Shows
{
    /** Nothing beyond what the route's own right covers. */
    public const string ROUTES_RIGHT = 'route';

    public function __construct(public string $right) {}

    /** The right this names, or null when the route's right covers it. */
    public function needs(): ?string
    {
        return $this->right === self::ROUTES_RIGHT ? null : $this->right;
    }
}
