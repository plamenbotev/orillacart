<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\Events;

use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Customers\Domain\Event\PersonErased;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** A person erased under a privacy request keeps no linked assistant (design 76). */
final readonly class EndLinksOfErased
{
    public function __construct(private AgentLinks $links) {}

    #[AsEventListener]
    public function __invoke(PersonErased $event): void
    {
        $user = get_user_by('email', $event->email);
        if ($user instanceof \WP_User) {
            $this->links->endOf($user->ID);
        }
    }
}
