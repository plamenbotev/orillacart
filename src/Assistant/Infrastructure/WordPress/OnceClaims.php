<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\WordPress;

use OrillaCart\Shared\Persistence\ClaimPrefix;
use OrillaCart\Shared\Persistence\KeptClaims;
use Psr\Clock\ClockInterface;

/**
 * What may happen once (a yes spent, a question's state redeemed), claimed in one statement the database decides
 * (KeptClaims): of two retries sent at once, only one claims it. The claim is taken before the tool runs and kept
 * whatever becomes of the run: a yes spent is spent. A claim is kept until $until, then cleared: both moments are
 * the shop's clock's, as $until is (PLAN 1192).
 */
final readonly class OnceClaims
{
    public function __construct(private KeptClaims $claims, private ClockInterface $clock) {}

    /** Whether this call is the one that claimed it; false when it was claimed before. */
    public function claim(string $what, int $until): bool
    {
        return $this->claims->claim(ClaimPrefix::Once, $what, $until, $this->clock->now()->getTimestamp());
    }
}
