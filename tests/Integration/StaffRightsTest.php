<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Security\ShopCapabilities;
use OrillaCart\Shared\Security\Capability;

/**
 * The shop's staff roles in a real WordPress (design 78): each does its own work through the REST server and is
 * refused the rest, a full manager passes everything, and a customer nothing.
 */
final class StaffRightsTest extends RestTestCase
{
    /** One route of each right: looking and changing. An id that is nobody's, so a call let through finds nothing. */
    private const array ROUTES = [
        Capability::VIEW_ORDERS => ['GET', '/orders'],
        Capability::ORDERS => ['PUT', '/orders/999999/status'],
        Capability::REFUNDS => ['POST', '/orders/999999/refunds'],
        Capability::VIEW_CUSTOMERS => ['GET', '/customers'],
        Capability::CUSTOMERS => ['PUT', '/customers/999999/groups'],
        Capability::VIEW_CATALOG => ['GET', '/price-rules'],
        Capability::CATALOG => ['DELETE', '/price-rules/999999'],
        Capability::VIEW_MARKETING => ['GET', '/coupons'],
        Capability::MARKETING => ['DELETE', '/coupons/999999'],
        Capability::VIEW_REPORTS => ['GET', '/reports/sales'],
        Capability::VIEW_SETTINGS => ['GET', '/settings'],
        Capability::SETTINGS => ['DELETE', '/forms/999999'],
        Capability::VIEW_EXTENSIONS => ['GET', '/extensions'],
        Capability::EXTENSIONS => ['DELETE', '/extensions/no_such_extension'],
        Capability::MANAGE_SHOP => ['GET', '/change-log'],
    ];

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function roles(): iterable
    {
        yield 'a full manager' => [ShopCapabilities::SHOP_MANAGER, array_keys(self::ROUTES)];
        yield 'an administrator' => ['administrator', array_keys(self::ROUTES)];
        yield 'the order desk' => [ShopCapabilities::ORDER_DESK, [Capability::VIEW_ORDERS, Capability::ORDERS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG]];
        yield 'the order desk with refunds' => [ShopCapabilities::ORDER_DESK_REFUNDS, [Capability::VIEW_ORDERS, Capability::ORDERS, Capability::REFUNDS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG]];
        yield 'a catalog editor' => [ShopCapabilities::CATALOG_EDITOR, [Capability::VIEW_CATALOG, Capability::CATALOG]];
        yield 'a marketer' => [ShopCapabilities::MARKETER, [Capability::VIEW_MARKETING, Capability::MARKETING, Capability::VIEW_CATALOG, Capability::VIEW_REPORTS]];
        yield 'a bookkeeper' => [ShopCapabilities::BOOKKEEPER, [Capability::VIEW_REPORTS, Capability::VIEW_ORDERS]];
        yield 'a customer' => ['subscriber', []];
        yield 'an editor of the site' => ['editor', []];
    }

    /**
     * @param list<string> $may
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function testARoleDoesItsWorkAndIsRefusedTheRest(string $role, array $may): void
    {
        $this->actAs($role);

        foreach (self::ROUTES as $right => [$method, $route]) {
            $status = $this->request($method, $route, [], nonce: $method !== 'GET')->get_status();
            if (\in_array($right, $may, true)) {
                self::assertNotSame(403, $status, "{$method} {$route} is theirs ({$right})");
                self::assertNotSame(401, $status);
            } else {
                self::assertSame(403, $status, "{$method} {$route} needs {$right}");
            }
        }
        self::assertSame($may !== [], current_user_can(Capability::STAFF));
    }

    public function testLookingAtWhatARouteAlsoChangesAsksOnlyForLooking(): void
    {
        add_role('orillacart_test_onlooker', 'Onlooker', ['read' => true, Capability::VIEW_SETTINGS => true]);
        try {
            $this->actAs('orillacart_test_onlooker');

            self::assertSame(200, $this->request('GET', '/opening')->get_status());
            self::assertSame(403, $this->request('DELETE', '/opening', [], nonce: true)->get_status());
            self::assertSame(403, $this->request('PUT', '/opening', [], nonce: true)->get_status());
        } finally {
            $user = get_user_by('login', 'orillacart_orillacart_test_onlooker');
            if ($user instanceof \WP_User) {
                require_once ABSPATH . 'wp-admin/includes/user.php';
                wp_delete_user($user->ID);
            }
            remove_role('orillacart_test_onlooker');
        }
    }

    public function testAnExtensionsFieldsAreChangedByWhoeverMayChangeTheRecord(): void
    {
        $this->actAs(ShopCapabilities::ORDER_DESK);

        self::assertNotSame(403, $this->request('PUT', '/orders/999999/extensions/loyalty', ['fields' => []], nonce: true)->get_status());
        self::assertSame(403, $this->request('PUT', '/products/999999/extensions/loyalty', ['fields' => []], nonce: true)->get_status(), 'the catalog is not the order desk\'s to change');
        self::assertSame(403, $this->request('PUT', '/customers/999999/extensions/loyalty', ['fields' => []], nonce: true)->get_status(), 'the order desk looks at customers, no more');
    }

    public function testTheShopsRolesAreThereAndGoWithThePlugin(): void
    {
        foreach (ShopCapabilities::shipped() as $slug) {
            self::assertInstanceOf(\WP_Role::class, get_role($slug), $slug);
        }
        $desk = get_role(ShopCapabilities::ORDER_DESK);
        self::assertInstanceOf(\WP_Role::class, $desk);
        self::assertSame([], array_values(array_filter(array_keys(array_filter($desk->capabilities)), static fn(string $capability): bool => $capability !== 'read' && !Capability::isStaff($capability))), 'of WordPress, only reading');
    }
}
