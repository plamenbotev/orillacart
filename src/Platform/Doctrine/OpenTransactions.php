<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

/**
 * How deep the shop's transactions are on each connection or database handle (PLAN 1213): the one count the guards
 * against writes outside a transaction keep, FlushInTransaction per Doctrine connection and WritesInTransaction per
 * handle. DoctrineTransactions tells both when a transaction of the shop's begins and ends. Held weakly: a connection
 * that goes takes its count with it.
 */
final class OpenTransactions
{
    /** @var \WeakMap<object, int> */
    private \WeakMap $depth;

    public function __construct()
    {
        $this->depth = new \WeakMap();
    }

    /** A transaction of the shop's began on it. */
    public function begun(object $on): void
    {
        $this->depth[$on] = ($this->depth[$on] ?? 0) + 1;
    }

    /** A transaction of the shop's on it was committed or rolled back. */
    public function ended(object $on): void
    {
        $depth = ($this->depth[$on] ?? 0) - 1;
        if ($depth > 0) {
            $this->depth[$on] = $depth;
        } else {
            unset($this->depth[$on]);
        }
    }

    /** Whether a transaction of the shop's is open on it. */
    public function open(object $on): bool
    {
        return ($this->depth[$on] ?? 0) > 0;
    }
}
