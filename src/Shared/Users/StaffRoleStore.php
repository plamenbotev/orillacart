<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Users;

/**
 * Where the shop's staff roles are kept and changed (design 78): the narrower ones it ships, which the owner may
 * change and put back, and those the owner made. Shop manager is not among them: it is everything, always.
 */
interface StaffRoleStore
{
    /**
     * @return list<array{slug: string, name: string, rights: list<string>, shipped: bool, holders: int}> each with
     *                                                                                                     the shop's rights it holds outright or in effect, and how many users have it
     */
    public function listed(): array;

    /**
     * A new role of the owner's; answers its slug.
     *
     * @param list<string> $rights
     */
    public function add(string $name, array $rights): string;

    /**
     * The role's name and the shop's rights it holds become these; what it holds of WordPress stays.
     *
     * @param list<string> $rights
     *
     * @return bool false for a role that is not one of these
     */
    public function change(string $slug, string $name, array $rights): bool;

    /** Removes a role the owner made; false for one the shop ships, or none. */
    public function remove(string $slug): bool;

    /** Puts a shipped role back as shipped; false for one the owner made, or none. */
    public function restore(string $slug): bool;
}
