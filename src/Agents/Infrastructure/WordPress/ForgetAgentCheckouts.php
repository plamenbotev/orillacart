<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\AgentCheckouts;
use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Shared\WordPress\ScheduledTask;

/** Daily: forgets shoppers' agents' checkout sessions a day past their end, with the buyer's details they kept. */
final readonly class ForgetAgentCheckouts implements ScheduledTask
{
    public function __construct(private AgentCheckouts $checkouts, private AgentLinks $links) {}

    public static function hook(): string
    {
        return 'orillacart_forget_agent_checkouts';
    }

    public static function recurrence(): string
    {
        return 'daily';
    }

    public function run(): void
    {
        $this->checkouts->forgetOld();
        // And the account links nothing can use any more (design 76).
        $this->links->forgetOld();
    }
}
