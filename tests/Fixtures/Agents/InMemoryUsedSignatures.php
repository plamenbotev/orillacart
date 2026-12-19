<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Application\UsedSignatures;
use Psr\Clock\ClockInterface;

/** The signatures taken, as the database keeps them: by the digest of their bytes, until they expire. */
final class InMemoryUsedSignatures implements UsedSignatures
{
    /** @var array<string, int> until when each digest is kept */
    public array $kept = [];

    public function __construct(private readonly ClockInterface $clock) {}

    public function claim(string $signature, \DateTimeImmutable $until): bool
    {
        $now = $this->clock->now()->getTimestamp();
        $this->kept = array_filter($this->kept, static fn(int $at): bool => $at >= $now);
        $digest = hash('sha256', $signature);
        if (isset($this->kept[$digest])) {
            return false;
        }
        $this->kept[$digest] = $until->getTimestamp();

        return true;
    }
}
