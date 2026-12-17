<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Users;

/**
 * The shop's staff roles (design 78): Shop manager and the narrower ones, each made of the shop's rights. Only
 * these: a role of the site that happens to hold a right (an administrator's) is not one, so nothing here hands
 * out what the shop did not define.
 */
interface StaffRoles
{
    /**
     * The role's name and the capabilities it holds, the shop's rights in effect among them; null for a role that
     * is not one of the shop's, or no longer exists.
     *
     * @return array{slug: string, name: string, capabilities: list<string>}|null
     */
    public function find(string $slug): ?array;

    /** @return list<array{slug: string, name: string, capabilities: list<string>}> the widest first */
    public function all(): array;
}
