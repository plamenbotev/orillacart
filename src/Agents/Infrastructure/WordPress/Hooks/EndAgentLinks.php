<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress\Hooks;

use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * An account whose password changed, or that is gone, keeps no linked assistant (design 76): whoever changed the
 * password may be taking the account back from someone, and the links were given under the old one.
 */
#[AsHook('after_password_reset', method: 'reset')]
#[AsHook('profile_update', method: 'updated', arguments: 2)]
#[AsHook('deleted_user', method: 'deleted')]
final readonly class EndAgentLinks
{
    public function __construct(private AgentLinks $links) {}

    public function reset(mixed $user): void
    {
        if ($user instanceof \WP_User) {
            $this->links->endOf($user->ID);
        }
    }

    public function updated(int $id, mixed $before): void
    {
        $now = get_userdata($id);
        if ($before instanceof \WP_User && $now instanceof \WP_User && $before->user_pass !== $now->user_pass) {
            $this->links->endOf($id);
        }
    }

    public function deleted(int $id): void
    {
        $this->links->endOf($id);
    }
}
