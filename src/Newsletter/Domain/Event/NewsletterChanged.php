<?php

declare(strict_types=1);

namespace OrillaCart\Newsletter\Domain\Event;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * Someone is on the newsletter from now on, or left it. Announced as the action orillacart_newsletter_changed with the
 * sign-up's id, never the email, and whether they are subscribed.
 */
final readonly class NewsletterChanged implements PublicEvent
{
    public function __construct(public int $subscriberId, public bool $subscribed) {}

    public function hookName(): string
    {
        return 'newsletter_changed';
    }

    public function hookArguments(): array
    {
        return [$this->subscriberId, $this->subscribed];
    }
}
