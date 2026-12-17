<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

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

    public function find(string $slug): ?array
    {
        return $this->roles[$slug] ?? null;
    }

    public function all(): array
    {
        return array_values($this->roles);
    }
}
