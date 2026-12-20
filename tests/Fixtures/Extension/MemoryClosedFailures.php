<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Shared\Extension\ClosedFailures;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * The failures of add-ons the shop cannot do without, in memory, as the site's option keeps them (PLAN 1160): the
 * latest of each part on the shop's clock, to the second, the same failure again within a minute kept once, what
 * failed cut to 500 characters, those of the last day, at most 50.
 */
final class MemoryClosedFailures implements ClosedFailures
{
    /** @var array<string, array{what: string, at: \DateTimeImmutable}> the latest failure of each part, newest first */
    public array $failed = [];

    public function __construct(private readonly ClockInterface $clock = new MockClock()) {}

    public function failed(string $id, string $what): void
    {
        $now = new \DateTimeImmutable('@' . $this->clock->now()->getTimestamp());
        $what = mb_substr($what, 0, 500);
        $last = $this->failed[$id] ?? null;
        if ($last !== null && $last['what'] === $what && $now->getTimestamp() - $last['at']->getTimestamp() < 60) {
            return;
        }
        $this->failed[$id] = ['what' => $what, 'at' => $now];
        $this->failed = array_filter($this->failed, static fn(array $failure): bool => $now->getTimestamp() - $failure['at']->getTimestamp() < 86400);
        uasort($this->failed, static fn(array $a, array $b): int => $b['at'] <=> $a['at']);
        $this->failed = \array_slice($this->failed, 0, 50, true);
    }

    public function since(\DateTimeImmutable $since): array
    {
        $found = [];
        foreach ($this->failed as $id => $failure) {
            if ($failure['at'] >= $since) {
                $found[] = ['id' => (string) $id, 'what' => $failure['what'], 'at' => $failure['at']];
            }
        }

        return $found;
    }
}
