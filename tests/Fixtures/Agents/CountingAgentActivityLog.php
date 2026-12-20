<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Application\AgentActivityLog;

/** The agents' activity log that only lists what it was told: "platform what", in order. */
final class CountingAgentActivityLog implements AgentActivityLog
{
    /** @var list<string> */
    public array $counted = [];

    public function count(string $platform, string $what, \DateTimeImmutable $day): void
    {
        $this->counted[] = $platform . ' ' . $what;
    }

    public function since(\DateTimeImmutable $day): array
    {
        return [];
    }

    public function forgetBefore(\DateTimeImmutable $day): void {}
}
