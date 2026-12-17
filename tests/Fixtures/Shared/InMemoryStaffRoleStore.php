<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\StaffRoleStore;

/** The order desk as shipped, and whatever a test adds. */
final class InMemoryStaffRoleStore implements StaffRoleStore
{
    private const array DESK = [Capability::ORDERS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG];

    /** @var array<string, array{slug: string, name: string, rights: list<string>, shipped: bool, holders: int}> */
    public array $roles;

    public function __construct()
    {
        $this->roles = ['orillacart_order_desk' => ['slug' => 'orillacart_order_desk', 'name' => 'Order desk', 'rights' => self::DESK, 'shipped' => true, 'holders' => 0]];
    }

    public function listed(): array
    {
        return array_values($this->roles);
    }

    public function add(string $name, array $rights): string
    {
        $slug = 'orillacart_role_' . \count($this->roles);
        $this->roles[$slug] = ['slug' => $slug, 'name' => $name, 'rights' => array_values($rights), 'shipped' => false, 'holders' => 0];

        return $slug;
    }

    public function change(string $slug, string $name, array $rights): bool
    {
        if (!isset($this->roles[$slug])) {
            return false;
        }
        $this->roles[$slug] = ['name' => $name, 'rights' => array_values($rights)] + $this->roles[$slug];

        return true;
    }

    public function remove(string $slug): bool
    {
        if (!isset($this->roles[$slug]) || $this->roles[$slug]['shipped']) {
            return false;
        }
        unset($this->roles[$slug]);

        return true;
    }

    public function heldBy(string $slug, int $holders): void
    {
        $this->roles[$slug] = ['holders' => $holders] + $this->roles[$slug];
    }

    public function restore(string $slug): bool
    {
        if (!($this->roles[$slug]['shipped'] ?? false)) {
            return false;
        }
        $this->roles[$slug]['rights'] = self::DESK;

        return true;
    }
}
