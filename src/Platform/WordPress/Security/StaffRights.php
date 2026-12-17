<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Security;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * What a user's capabilities give of the shop's rights (design 78), wherever WordPress asks: a full manager holds
 * every right, changing includes looking, and whoever holds a right works in the shop. Roles keep only what they
 * hold outright, so a right added later is a full manager's at once.
 */
#[AsHook('user_has_cap', method: 'held', filter: true, priority: 5)]
final readonly class StaffRights
{
    public function held(mixed $capabilities): mixed
    {
        if (!\is_array($capabilities)) {
            return $capabilities;
        }
        $held = [];
        foreach ($capabilities as $capability => $granted) {
            if ($granted === true && \is_string($capability)) {
                $held[] = $capability;
            }
        }
        foreach (Capability::held($held) as $right) {
            $capabilities[$right] = true;
        }

        return $capabilities;
    }
}
