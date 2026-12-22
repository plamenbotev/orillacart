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
#[AsHook('user_has_cap', method: 'held', filter: true, priority: 5, arguments: 2)]
final readonly class StaffRights
{
    /** @param mixed $asked what WordPress is asked for: of the add-ons' rights a full manager is told only then */
    public function held(mixed $capabilities, mixed $asked = []): mixed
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
        foreach (\is_array($asked) ? $asked : [] as $right) {
            if (\is_string($right) && Capability::covers($held, $right)) {
                $capabilities[$right] = true;
            }
        }

        return $capabilities;
    }
}
