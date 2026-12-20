<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Security;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\StaffRoles;
use OrillaCart\Shared\Users\StaffRoleStore;

/**
 * The shop's staff roles as WordPress keeps them: read as they are now, so a role changed or removed is what the
 * next request sees. The shop's are those it ships and those the owner made here, which are known by their slug:
 * a role of the site that merely holds a right is not one.
 */
final readonly class WordPressStaffRoles implements StaffRoles, StaffRoleStore
{
    private const string PREFIX = 'orillacart_role_';

    public function find(string $slug): ?array
    {
        if (!\in_array($slug, $this->slugs(), true)) {
            return null;
        }
        $role = get_role($slug);
        if ($role === null) {
            return null;
        }
        $held = self::held($role);
        if ($slug !== ShopCapabilities::SHOP_MANAGER) {
            // A narrower role is made of the shop's rights. Whatever else it was given since, by a role editor or
            // by hand, a key held to it is given what is on this list: never the site's settings, never everything.
            $allowed = [...ShopCapabilities::beside($slug), ...Capability::rights(), Capability::STAFF];
            $held = array_values(array_intersect($held, $allowed));
        }

        return [
            'slug' => $slug,
            'name' => self::name($slug),
            'capabilities' => array_values(array_unique([...$held, ...Capability::held($held)])),
        ];
    }

    public function all(): array
    {
        return array_values(array_filter(array_map($this->find(...), $this->slugs()), static fn(?array $role): bool => $role !== null));
    }

    public function listed(): array
    {
        $counts = count_users()['avail_roles'];
        $listed = [];
        foreach ($this->slugs() as $slug) {
            $role = $slug === ShopCapabilities::SHOP_MANAGER ? null : get_role($slug);
            if ($role === null) {
                continue;
            }
            $listed[] = [
                'slug' => $slug,
                'name' => self::name($slug),
                'rights' => array_values(array_intersect(Capability::rights(), Capability::held(self::held($role)))),
                'shipped' => ShopCapabilities::asShipped($slug) !== null,
                'holders' => (int) ($counts[$slug] ?? 0),
            ];
        }

        return $listed;
    }

    public function add(string $name, array $rights): string
    {
        do {
            $slug = self::PREFIX . bin2hex(random_bytes(4));
        } while (get_role($slug) !== null);
        add_role($slug, $name, array_fill_keys(['read', ...Capability::held(self::rights($rights))], true));

        return $slug;
    }

    public function change(string $slug, string $name, array $rights): bool
    {
        $role = $slug === ShopCapabilities::SHOP_MANAGER || !\in_array($slug, $this->slugs(), true) ? null : get_role($slug);
        if ($role === null) {
            return false;
        }
        // The shop's rights become these; what the role holds of WordPress (reading, uploading pictures) stays.
        $kept = array_filter($role->capabilities, static fn(string|int $capability): bool => !Capability::isStaff((string) $capability), ARRAY_FILTER_USE_KEY);
        // WordPress has no way to rename a role or replace its capabilities but to make it again.
        remove_role($slug);
        add_role($slug, $name, $kept + array_fill_keys(Capability::held(self::rights($rights)), true));

        return true;
    }

    public function remove(string $slug): bool
    {
        if (!\in_array($slug, self::made(), true)) {
            return false;
        }
        remove_role($slug);

        return true;
    }

    public function restore(string $slug): bool
    {
        $shipped = ShopCapabilities::asShipped($slug);
        if ($shipped === null) {
            return false;
        }
        $names = [
            ShopCapabilities::ORDER_DESK_REFUNDS => 'Order desk with refunds',
            ShopCapabilities::ORDER_DESK => 'Order desk',
            ShopCapabilities::CATALOG_EDITOR => 'Catalog editor',
            ShopCapabilities::MARKETER => 'Marketer',
            ShopCapabilities::BOOKKEEPER => 'Bookkeeper',
        ];
        remove_role($slug);
        add_role($slug, $names[$slug] ?? $slug, $shipped);

        return true;
    }

    /** @return list<string> the shop's roles, the widest first, then the owner's */
    private function slugs(): array
    {
        return [...ShopCapabilities::shipped(), ...self::made()];
    }

    /** @return list<string> the roles the owner made here: an allow-list by shape, only slugs this class writes */
    public static function made(): array
    {
        return array_values(array_filter(array_map(strval(...), array_keys(wp_roles()->role_names)), self::isMade(...)));
    }

    /** Whether the slug is of the shape this class gives the roles the owner makes. */
    public static function isMade(string $slug): bool
    {
        return preg_match('/^' . self::PREFIX . '[a-f0-9]{8}$/', $slug) === 1;
    }

    /**
     * The rights a role is made of, of those given: an allow-list (PLAN 1160). A full manager's right among them
     * would make the role hold everything, and being staff or anything of WordPress is not a right to give here.
     *
     * @param list<string> $rights
     *
     * @return list<string>
     */
    private static function rights(array $rights): array
    {
        return array_values(array_intersect($rights, Capability::rights()));
    }

    /** @return list<string> */
    private static function held(\WP_Role $role): array
    {
        $held = [];
        foreach ($role->capabilities as $capability => $granted) {
            if ($granted === true) {
                $held[] = (string) $capability;
            }
        }

        return $held;
    }

    private static function name(string $slug): string
    {
        $kept = wp_roles()->role_names[$slug] ?? $slug;
        // A shipped role under its shipped name is said in the reader's language; one the owner renamed, as named.
        return match ([$slug, $kept]) {
            [ShopCapabilities::SHOP_MANAGER, 'Shop manager'] => _x('Shop manager', 'User role', 'orillacart'),
            [ShopCapabilities::ORDER_DESK_REFUNDS, 'Order desk with refunds'] => _x('Order desk with refunds', 'User role', 'orillacart'),
            [ShopCapabilities::ORDER_DESK, 'Order desk'] => _x('Order desk', 'User role', 'orillacart'),
            [ShopCapabilities::CATALOG_EDITOR, 'Catalog editor'] => _x('Catalog editor', 'User role', 'orillacart'),
            [ShopCapabilities::MARKETER, 'Marketer'] => _x('Marketer', 'User role', 'orillacart'),
            [ShopCapabilities::BOOKKEEPER, 'Bookkeeper'] => _x('Bookkeeper', 'User role', 'orillacart'),
            default => $kept,
        };
    }
}
