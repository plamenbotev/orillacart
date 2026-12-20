<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Persistence;

/**
 * Runs work that changes several aggregates, possibly of several areas, as one database transaction:
 * all of it is saved, or none of it when the work throws.
 */
interface Transactions
{
    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    public function run(callable $work): mixed;

    /**
     * Like run(), and when the database gives up on the outermost transaction because other work holds the same
     * rows (a deadlock, a lock wait that timed out), runs the work once more. The work must build what it saves
     * anew each time, from ids and values, never from entities it was handed. A conflict in work that waited
     * for the commit leaves the saved answer standing: neither the shop nor the caller should try it again.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     *
     * @throws Contention when the second try fails the same way
     */
    public function runRetrying(callable $work): mixed;

    /**
     * Whether work runs in a transaction now: what is done now is kept or dropped with it, so nothing may leave
     * the shop (a mail is queued with it, an outbound request waits until after it, design 79).
     */
    public function isOpen(): bool;

    /**
     * Runs the work once the outermost transaction open now ends, committed or rolled back; at once when none is
     * open. For what must be kept whatever becomes of the work around it, such as an extension's failure counted
     * towards stopping it and its run's log line (PLAN 1144): written inside, a refusal after it rolled them back
     * with the rest. The work starts its own transaction if it writes.
     *
     * @param \Closure(): void $work
     */
    public function afterwards(\Closure $work): void;
}
