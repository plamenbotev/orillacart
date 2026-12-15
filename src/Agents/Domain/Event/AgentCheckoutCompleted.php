<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Domain\Event;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * A buyer placed the order an agent's checkout session prepared. Announced as the action
 * orillacart_agent_checkout_completed with the order number and the platform (the host of the agent's profile).
 */
final readonly class AgentCheckoutCompleted implements PublicEvent
{
    public function __construct(public int $orderId, public string $platform) {}

    public function hookName(): string
    {
        return 'agent_checkout_completed';
    }

    public function hookArguments(): array
    {
        return [$this->orderId, $this->platform];
    }
}
