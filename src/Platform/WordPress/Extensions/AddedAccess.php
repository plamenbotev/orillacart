<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Rest\Access;
use OrillaCart\Shared\Http\Routing\Route as ShopRoute;
use OrillaCart\Shared\Security\Capability;

/** The one answer to which capability an add-on's route or screen asks for, by who its author says may use it. */
final class AddedAccess
{
    /**
     * @param string $what the route or screen, for whoever reads the refusal
     *
     * @throws \LogicException for a right no add-on brought
     */
    public static function capability(Access|string $access, string $what, RegisteredParts $parts): string
    {
        if (\is_string($access)) {
            // Not a full manager's alone instead: the author would think staff may, and the owner could give no one the right.
            return isset($parts->staffRights[$access])
                ? Capability::added($access)
                : throw new \LogicException(\sprintf('%s names the staff right "%s", which no add-on brought: register it first, with Registry::staffRight().', $what, $access));
        }

        return match ($access) {
            Access::Anyone => ShopRoute::PUBLIC,
            Access::Customer => Capability::ACCOUNT,
            default => Capability::named($access->value) ?? Capability::MANAGE_SHOP,
        };
    }
}
