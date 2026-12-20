<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\StaffRoleStore;

/**
 * The order desk as shipped, and whatever a test adds, kept as WordPress's are (StaffRoleStoreContract): the shop's
 * rights a role holds outright, listed with those they give, slugs as the shop makes them.
 */
final class InMemoryStaffRoleStore implements StaffRoleStore
{
    private const string DESK = 'orillacart_order_desk';
    private const array DESK_RIGHTS = [Capability::ORDERS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG];

    /** @var array<string, array{slug: string, name: string, rights: list<string>, shipped: bool, holders: int}> the rights each holds outright */
    public array $roles;

    public function __construct()
    {
        $this->roles = [self::DESK => ['slug' => self::DESK, 'name' => 'Order desk', 'rights' => self::DESK_RIGHTS, 'shipped' => true, 'holders' => 0]];
    }

    public function listed(): array
    {
        return array_values(array_map(static fn(array $role): array => ['slug' => $role['slug'], 'name' => $role['name'], 'rights' => array_values(array_intersect(Capability::rights(), Capability::held($role['rights']))), 'shipped' => $role['shipped'], 'holders' => $role['holders']], $this->roles));
    }

    public function add(string $name, array $rights): string
    {
        do {
            $slug = 'orillacart_role_' . bin2hex(random_bytes(4));
        } while (isset($this->roles[$slug]));
        $this->roles[$slug] = ['slug' => $slug, 'name' => $name, 'rights' => self::rights($rights), 'shipped' => false, 'holders' => 0];

        return $slug;
    }

    public function change(string $slug, string $name, array $rights): bool
    {
        if (!isset($this->roles[$slug])) {
            return false;
        }
        $this->roles[$slug] = ['name' => $name, 'rights' => self::rights($rights)] + $this->roles[$slug];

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
        $this->roles[$slug] = ['name' => 'Order desk', 'rights' => self::DESK_RIGHTS] + $this->roles[$slug];

        return true;
    }

    /**
     * @param list<string> $rights
     *
     * @return list<string> only the shop's rights a role is made of: never a full manager's, nor the site's
     */
    private static function rights(array $rights): array
    {
        return array_values(array_unique(array_intersect($rights, Capability::rights())));
    }
}
