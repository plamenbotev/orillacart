<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Application\UsedSignatures;
use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use Psr\Clock\ClockInterface;

/**
 * The signatures taken, as the database keeps them: by the digest of their bytes, until they expire. Given the shop's
 * transactions, a claim inside one is refused, as the site's claims are (KeptClaims): its rollback would give it back.
 */
final class InMemoryUsedSignatures implements UsedSignatures
{
    /** @var array<string, int> until when each digest is kept */
    public array $kept = [];

    public ?ImmediateTransactions $transactions = null;

    public function __construct(private readonly ClockInterface $clock) {}

    public function claim(string $signature, \DateTimeImmutable $until): bool
    {
        Contract::holds($this->transactions?->isOpen() !== true, 'A claim is kept whatever becomes of the work it guards: take it before that work\'s transaction, not inside one, whose rollback would give it back.');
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
