<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/**
 * Since when an account's links hold (PLAN 1331): once its links were ended, nothing given before that moment opens
 * it, a code not used yet included. An account is the same on every site of a network, and so is the moment.
 */
interface LinkedAccounts
{
    /** What was given for the account up to and including this second holds no more; nothing for an account that is gone. */
    public function endAt(int $customerId, \DateTimeImmutable $moment): void;

    /** Whether the account is there, and what was given for it then still holds. */
    public function holds(int $customerId, \DateTimeImmutable $givenAt): bool;
}
