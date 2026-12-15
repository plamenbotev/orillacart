<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Domain\AgentActivityDay;

/** The counts of what agents did, by day and platform (AgentActivityDay). */
interface AgentActivityLog
{
    /**
     * One more on that day, counted by the database: two at once are two.
     *
     * @param AgentActivityDay::STARTED|AgentActivityDay::HANDED|AgentActivityDay::COMPLETED $what
     */
    public function count(string $platform, string $what, \DateTimeImmutable $day): void;

    /**
     * @return list<array{platform: string, started: int, handed: int, completed: int, last: string}> each platform's
     *                                                                                               sums from that day on and the last day it did any (Y-m-d), the busiest first
     */
    public function since(\DateTimeImmutable $day): array;

    public function forgetBefore(\DateTimeImmutable $day): void;
}
