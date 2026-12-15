<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Cli;

use OrillaCart\Shared\Security\Capability;

/**
 * A command that goes through the shop's API needs someone who manages the shop to act as: WP-CLI runs as nobody
 * unless told `--user`. The one named is kept; otherwise the first user who manages the shop is taken, or, on a
 * network, a super admin.
 */
final readonly class ShopManagerForCommand
{
    /** @return bool false when nobody who manages the shop could be found, or the one named does not */
    public function become(): bool
    {
        if (get_current_user_id() === 0) {
            $managers = get_users(['capability' => Capability::MANAGE_SHOP, 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID']);
            $manager = is_numeric($managers[0] ?? null) ? (int) $managers[0] : null;
            if ($manager === null && is_multisite()) {
                $super = get_user_by('login', get_super_admins()[0] ?? '');
                $manager = $super instanceof \WP_User ? $super->ID : null;
            }
            if ($manager !== null) {
                wp_set_current_user($manager);
            }
        }

        return current_user_can(Capability::MANAGE_SHOP);
    }
}
