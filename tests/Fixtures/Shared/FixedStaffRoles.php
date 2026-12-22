<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Platform\WordPress\Security\ShopCapabilities;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\StaffRoles;

/** The shop manager and an order desk, as the shop ships them; a test may take one away. */
final class FixedStaffRoles implements StaffRoles
{
    public const string MANAGER = 'orillacart_shop_manager';
    public const string ORDER_DESK = 'orillacart_order_desk';

    /** @var array<string, array{slug: string, name: string, capabilities: list<string>}> */
    public array $roles;

    public function __construct()
    {
        $this->roles = [
            self::MANAGER => ['slug' => self::MANAGER, 'name' => 'Shop manager', 'capabilities' => ['read', 'edit_posts', ...Capability::all()]],
            self::ORDER_DESK => ['slug' => self::ORDER_DESK, 'name' => 'Order desk', 'capabilities' => ['read', ...Capability::held([Capability::ORDERS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG])]],
        ];
    }

    /**
     * As WordPress's: a narrower role is given on only the shop's rights it holds and what the shop ships it with of
     * WordPress, whatever a test added to it, with the rights those give (StaffRolesContract).
     */
    public function find(string $slug): ?array
    {
        $role = $this->roles[$slug] ?? null;
        if ($role === null || $slug === self::MANAGER) {
            return $role;
        }
        $held = array_values(array_intersect($role['capabilities'], [...ShopCapabilities::beside($slug), ...Capability::given($role['capabilities']), Capability::STAFF]));

        return ['capabilities' => array_values(array_unique([...$held, ...Capability::held($held)]))] + $role;
    }

    public function all(): array
    {
        return array_values(array_filter(array_map($this->find(...), array_keys($this->roles)), static fn(?array $role): bool => $role !== null));
    }
}
