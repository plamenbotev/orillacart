<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Application;

use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\StaffRoleStore;

/**
 * The owner's say over the staff roles (design 78): which rights each narrower role holds, and roles of their own.
 * A role is made of the shop's rights and nothing else: what a name here may hold is the list in Capability, so
 * no role made here reaches WordPress's plugins, users or settings.
 */
final readonly class StaffRoleEditor
{
    public const int MAX_NAME_LENGTH = 60;
    /** More roles than a shop has kinds of work is a mistake or a script. */
    public const int MOST = 50;

    public function __construct(private StaffRoleStore $roles) {}

    /**
     * @return array{roles: list<array{slug: string, name: string, rights: list<string>, shipped: bool, holders: int}>, rights: list<string>}
     */
    public function all(): array
    {
        return ['roles' => $this->roles->listed(), 'rights' => Capability::rights()];
    }

    /**
     * @param list<mixed> $rights
     *
     * @return string the new role's slug
     *
     * @throws RuleViolation
     */
    public function add(string $name, array $rights): string
    {
        if (\count($this->roles->listed()) >= self::MOST) {
            throw new RuleViolation('The shop has %d staff roles, the most it keeps. Remove one first.', 'orillacart_too_many_roles', values: [self::MOST]);
        }

        return $this->roles->add($this->named($name), self::checked($rights));
    }

    /**
     * @param list<mixed> $rights
     *
     * @throws RuleViolation
     */
    public function change(string $slug, string $name, array $rights): void
    {
        if (!$this->roles->change($slug, $this->named($name, $slug), self::checked($rights))) {
            throw new RuleViolation('There is no such staff role to change.', 'orillacart_unknown_role');
        }
    }

    /**
     * @throws RuleViolation for a role someone still has, a shipped one, or none
     */
    public function remove(string $slug): void
    {
        $role = array_find($this->roles->listed(), static fn(array $role): bool => $role['slug'] === $slug);
        if ($role === null || $role['shipped']) {
            throw new RuleViolation('Only a role you made can be removed.', 'orillacart_unknown_role');
        }
        if ($role['holders'] > 0) {
            // Removed under them, they would be left with no role at all, and nobody told.
            throw new RuleViolation('%d people still have this role. Give them another under Users first.', 'orillacart_role_in_use', values: [$role['holders']]);
        }
        $this->roles->remove($slug);
    }

    /**
     * @throws RuleViolation
     */
    public function restore(string $slug): void
    {
        if (!$this->roles->restore($slug)) {
            throw new RuleViolation('Only a role the shop ships can be put back as shipped.', 'orillacart_unknown_role');
        }
    }

    private function named(string $name, ?string $except = null): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new RuleViolation('Name the role in 1 to %d characters.', 'orillacart_invalid_role_name', values: [self::MAX_NAME_LENGTH]);
        }
        foreach ($this->roles->listed() as $role) {
            if ($role['slug'] !== $except && mb_strtolower($role['name']) === mb_strtolower($name)) {
                throw new RuleViolation('There is already a role named "%s".', 'orillacart_role_name_taken', values: [$role['name']]);
            }
        }

        return $name;
    }

    /**
     * An allow-list: only the shop's rights, each by its own name.
     *
     * @param list<mixed> $rights
     *
     * @return list<string>
     */
    private static function checked(array $rights): array
    {
        $checked = [];
        foreach ($rights as $right) {
            if (!\is_string($right) || !\in_array($right, Capability::rights(), true)) {
                throw new RuleViolation('A staff role is made of the shop\'s rights only.', 'orillacart_unknown_right');
            }
            $checked[] = $right;
        }
        if ($checked === []) {
            throw new RuleViolation('Tick at least one thing the role may do.', 'orillacart_empty_role');
        }

        return array_values(array_unique($checked));
    }
}
