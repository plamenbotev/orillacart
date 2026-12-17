<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Security;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\StaffRoles;

/**
 * The shop's staff roles as WordPress keeps them: read as they are now, so a role changed or removed is what the
 * next request sees.
 */
final readonly class WordPressStaffRoles implements StaffRoles
{
    public function find(string $slug): ?array
    {
        if (!\in_array($slug, ShopCapabilities::shipped(), true)) {
            return null;
        }
        $role = get_role($slug);
        if ($role === null) {
            return null;
        }
        $held = [];
        foreach ($role->capabilities as $capability => $granted) {
            if ($granted === true) {
                $held[] = (string) $capability;
            }
        }

        return [
            'slug' => $slug,
            'name' => self::name($slug),
            'capabilities' => array_values(array_unique([...$held, ...Capability::held($held)])),
        ];
    }

    private static function name(string $slug): string
    {
        return match ($slug) {
            ShopCapabilities::SHOP_MANAGER => _x('Shop manager', 'User role', 'orillacart'),
            ShopCapabilities::ORDER_DESK_REFUNDS => _x('Order desk with refunds', 'User role', 'orillacart'),
            ShopCapabilities::ORDER_DESK => _x('Order desk', 'User role', 'orillacart'),
            ShopCapabilities::CATALOG_EDITOR => _x('Catalog editor', 'User role', 'orillacart'),
            ShopCapabilities::MARKETER => _x('Marketer', 'User role', 'orillacart'),
            ShopCapabilities::BOOKKEEPER => _x('Bookkeeper', 'User role', 'orillacart'),
            default => wp_roles()->role_names[$slug] ?? $slug,
        };
    }

    public function all(): array
    {
        return array_values(array_filter(array_map($this->find(...), ShopCapabilities::shipped()), static fn(?array $role): bool => $role !== null));
    }
}
