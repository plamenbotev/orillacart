<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/**
 * When a key or a token was last used, as its record keeps it (PLAN 1206): to the nearest few seconds, not at every
 * request, which would write a row each time and make every request of a busy client wait on the same row.
 */
final class LastUse
{
    /** Whether a use at $now is worth writing: none was written, or the last was $seconds ago or more. */
    public static function worthWriting(?\DateTimeImmutable $last, \DateTimeImmutable $now, int $seconds): bool
    {
        return $last === null || $now->getTimestamp() - $last->getTimestamp() >= $seconds;
    }
}
