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
     * Runs the work once, never again (PLAN 1227): when the database gives up the outermost transaction because
     * other work holds the same rows (a deadlock, a lock wait that timed out), nothing is saved and the caller is
     * answered Contention, to ask again. Once the work is kept, its answer stands: work that waited for the
     * commit and failed is logged, not thrown.
     *
     * @template T
     *
     * @param \Closure(): T $work
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    public function run(\Closure $work): mixed;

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
     * @param-immediately-invoked-callable $work
     */
    public function afterwards(\Closure $work): void;
}
