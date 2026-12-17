<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Admin;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\HealthCheck;
use OrillaCart\Shared\WordPress\HealthStatus;

/**
 * How many people can install code in the shop (design 78): full managers, and whoever holds the right to change
 * extensions. Code that runs in the shop can do anything in it, so the number is worth knowing; it is said, not
 * judged: how many a shop needs is the owner's to say.
 */
final readonly class StaffHealth implements HealthCheck
{
    public static function id(): string
    {
        return 'staff';
    }

    public static function label(): string
    {
        return __('Who can install code in the shop', 'orillacart');
    }

    public function check(): HealthStatus
    {
        $count = $this->count();

        return HealthStatus::good(
            \sprintf(
                /* translators: %d: how many people */
                _n('%d person can install code in this shop', '%d people can install code in this shop', $count, 'orillacart'),
                $count,
            ),
            __('Full shop managers, administrators, and anyone whose role may change extensions. Whoever installs code can do everything in the shop, so give other staff a narrower role, under Users.', 'orillacart'),
        );
    }

    public function info(): array
    {
        return ['staff_code' => ['label' => __('People who can install code in the shop', 'orillacart'), 'value' => (string) $this->count()]];
    }

    private function count(): int
    {
        return \count(get_users(['capability__in' => [Capability::MANAGE_SHOP, Capability::EXTENSIONS], 'fields' => 'ID']));
    }
}
