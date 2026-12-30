<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCart\Extension\Rest\Access;

/**
 * The rights of the shop's staff a script may name (`right: view_orders`, design 78), by their words: neither everything
 * (a full manager's), nor being a customer or a visitor, so no word a script writes opens a thing to more than staff.
 */
final class ShopRights
{
    private const array NOT_NAMED = [Access::Anyone, Access::Server, Access::Customer, Access::FullManager];

    /** @return list<Access> */
    private static function all(): array
    {
        return array_values(array_filter(Access::cases(), static fn(Access $access): bool => !\in_array($access, self::NOT_NAMED, true)));
    }

    /** @return list<string> */
    public static function words(): array
    {
        return array_map(static fn(Access $access): string => $access->value, self::all());
    }

    /**
     * The words of the rights someone holds.
     *
     * @param \Closure(string): bool $holds whether they hold a capability
     *
     * @return list<string>
     */
    public static function heldBy(\Closure $holds): array
    {
        return array_values(array_map(static fn(Access $access): string => $access->value, array_filter(self::all(), static fn(Access $access): bool => $holds((string) $access->capability()))));
    }

    public static function named(string $word): ?Access
    {
        return array_find(self::all(), static fn(Access $access): bool => $access->value === $word);
    }
}
