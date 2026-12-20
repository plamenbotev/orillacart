<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Checkout;

use OrillaCart\Checkout\Application\ConfirmedEmails;
use Psr\Clock\ClockInterface;

/** The confirmed emails in memory; as the site's, a key kept until a moment that has come is not kept. */
final class InMemoryConfirmedEmails implements ConfirmedEmails
{
    /** @var array<string, int> */
    public array $kept = [];

    public function __construct(private readonly ClockInterface $clock) {}

    public function keep(string $key, int $until): void
    {
        if ($until > $this->clock->now()->getTimestamp()) {
            $this->kept[$key] = $until;
        }
    }

    public function until(string $key): ?int
    {
        return $this->kept[$key] ?? null;
    }
}
