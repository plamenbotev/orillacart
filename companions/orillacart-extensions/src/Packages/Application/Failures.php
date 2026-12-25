<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Domain\FailedFunction;

/**
 * Which functions of the extensions failed lately, for the owner to hear of: nothing in the shop is decided by it. Of
 * a failure it keeps the function's name and when, never the message: that may hold what a customer sent, and is in the
 * run log (RunLog) for who may change extensions.
 */
interface Failures
{
    /** How long a function that failed is listed after it last did, unless its extension is enabled again before. */
    public const int KEPT_DAYS = 7;

    /** Whether the function is known to have failed since then: a failure that visitors repeat is written once a minute. */
    public function knownSince(string $extension, string $what, \DateTimeImmutable $since): bool;

    public function record(string $extension, string $what, \DateTimeImmutable $at): void;

    /**
     * The functions that failed since then.
     *
     * @return list<FailedFunction> the latest first
     */
    public function since(\DateTimeImmutable $since): array;

    /**
     * Takes what the owner is to be told of an extension now: what failed since the owner was last told of it, and
     * nothing where that was after $quiet. Whoever takes it tells the owner; nobody else is given it again.
     *
     * @return list<FailedFunction> the latest first
     */
    public function takeUntold(string $extension, \DateTimeImmutable $quiet, \DateTimeImmutable $now): array;

    public function forgetBefore(\DateTimeImmutable $before): void;

    public function forgetExtension(string $extension): void;
}
