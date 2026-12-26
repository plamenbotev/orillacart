<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/** A function of an extension that failed: which, and in how many minutes since it first did. */
final readonly class FailedFunction
{
    /** What of an extension failed when it could not start at all, so no function of it ran. */
    public const string START = 'start';

    /** @param string $what in the script's words: "on order_paid", "cart_rule age: check" */
    public function __construct(
        public string $extension,
        public string $what,
        public int $times,
        public \DateTimeImmutable $firstAt,
        public \DateTimeImmutable $lastAt,
    ) {}
}
