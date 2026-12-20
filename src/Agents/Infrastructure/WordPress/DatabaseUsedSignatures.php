<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\UsedSignatures;
use OrillaCart\Shared\Persistence\ClaimPrefix;
use OrillaCart\Shared\Persistence\KeptClaims;
use Psr\Clock\ClockInterface;

/**
 * Taken signatures in rows of the site's options (KeptClaims), each named for the digest of the signature's bytes
 * and holding until when it would expire. A claim is an insert the database refuses when the row is there, so of
 * two requests that carry the same signature at once only one is taken; what ran out is deleted first. Taken as the
 * request is checked, before its work, and kept whatever becomes of that: a copy of the request is never the agent's.
 */
final readonly class DatabaseUsedSignatures implements UsedSignatures
{
    public function __construct(private ClockInterface $clock, private KeptClaims $claims) {}

    public function claim(string $signature, \DateTimeImmutable $until): bool
    {
        return $this->claims->claim(ClaimPrefix::AgentSignature, $signature, $until->getTimestamp(), $this->clock->now()->getTimestamp());
    }
}
