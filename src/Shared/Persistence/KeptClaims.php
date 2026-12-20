<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Persistence;

/**
 * What may happen once, claimed in a row of the site's options in one statement the database decides: inserted
 * unless it is there, so of two requests sent at once only one claims it (reading then writing would let both
 * through). Not the object cache: one that evicts a claim, or is not shared by every server, would let it through
 * again. Each row is named for a prefix and the digest of what it claims, and holds until when it counts, then what
 * the claimer keeps with it; what ran out is cleared before each claim.
 *
 * The one owner of the plugin's own writes to the options table (PLAN 1172): on the shop's connection, so the
 * write check sees them (StrictMysqli\WritesInTransaction), each in a transaction of the shop's of its own. A claim
 * is kept whatever becomes of the work it guards: the work it is taken for (a tool run on a yes, an agent's
 * change, a signed request) runs after it in transactions of its own and may reach outside the shop, so a rollback
 * cannot undo what it guards and must not undo the claim either. It is taken outside any transaction, then: inside
 * one, its rollback would give the claim back while what it guarded may have happened, and a second request would
 * be let through. A rule of the code, checked (Contract).
 */
interface KeptClaims
{
    /**
     * Claims what the key names under the prefix until the moment, with a value kept beside it. Whether this call
     * is the one that claimed it; false while it is claimed already.
     */
    public function claim(string $prefix, string $key, int $until, int $now, string $value = ''): bool;

    /** The value kept with a claim, null when there is none; one that ran out is still read until it is cleared. */
    public function value(string $prefix, string $key): ?string;

    /** Keeps a new value with a claim, until a new moment: an answer once the work it claimed for is done. */
    public function keep(string $prefix, string $key, int $until, string $value): void;

    /** Gives the claim back: what it guarded did not happen, and may be tried again. */
    public function release(string $prefix, string $key): void;
}
