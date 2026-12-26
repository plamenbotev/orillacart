<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine\StrictMysqli;

use Doctrine\DBAL\Driver\Exception as DriverException;

/**
 * The transaction open on one database handle: how deep the shop's connections have begun it, and whether the
 * database gave it up, until the code rolls it back (PLAN 1013).
 *
 * One per handle, not per connection (PLAN 1150): two of the shop's containers can share WordPress's handle (a
 * container per site on a network whose sites share a server, or a test's own beside the plugin's), and the second
 * one's work then runs in the first one's transaction (WordPressConnection). What one of them learns of the
 * transaction, the other must know too: that it is open (DoctrineTransactions::isOpen(), so nothing leaves the
 * shop while it is), and that the database gave it up.
 *
 * A deadlock's loser loses its whole transaction, savepoints and all, while the code that ran in it still counts
 * its savepoints (and so with the other errors of GIVEN_UP). Rolling back to one of them then failed ("SAVEPOINT does not exist"), and that failure took the
 * deadlock's place: the work was not tried again, and the shopper saw an error. And whatever ran next on the
 * connection ran outside any transaction, each statement kept on its own.
 *
 * So from the error until the outermost rollback: going back to a savepoint is done already (isLost(), which the
 * connection answers without asking the database), and every other statement, and the commit, is refused with
 * the error itself, which the transactions' runner tries again (DoctrineTransactions).
 */
final class LostTransaction
{
    /**
     * The errors after which the database has rolled the whole transaction back: a deadlock (1213), and MariaDB's
     * "record has changed since last read" (1020, its snapshot isolation; see Connection::waitInLine()).
     */
    public const array GIVEN_UP = [1213, 1020];

    /**
     * "SAVEPOINT does not exist": the mark set as the transaction began (DoctrineTransactions) is gone, and the transaction with
     * it. WordPress's own statements on the handle say nothing of a deadlock they lost.
     */
    public const int NO_MARK = 1305;

    /** @var \WeakMap<object, self>|null */
    private static ?\WeakMap $handles = null;

    /** How many of the shop's connections have begun the transaction on the handle: 1 is the one that began it. */
    private int $depth = 0;
    private ?DriverException $lostTo = null;

    /** The transaction of the handle, a mysqli connection, whichever of the shop's connections uses it. */
    public static function on(object $handle): self
    {
        $handles = self::$handles ??= new \WeakMap();

        return $handles[$handle] ??= new self();
    }

    /** A connection began its transaction on the handle: the transaction itself, or a savepoint in the one open. */
    public function began(): void
    {
        ++$this->depth;
    }

    /** A connection ended its transaction, committed or rolled back: the handle's ends with the outermost. */
    public function ended(): void
    {
        $this->depth = max(0, $this->depth - 1);
        if ($this->depth === 0) {
            $this->lostTo = null;
        }
    }

    /** How many of the shop's connections are in the transaction now; 0 when none is open on the handle. */
    public function depth(): int
    {
        return $this->depth;
    }

    /** The database gave the open transaction up in a statement that was not the shop's own. */
    public function lost(DriverException $to): void
    {
        if ($this->depth > 0) {
            $this->lostTo ??= $to;
        }
    }

    public function isLost(): bool
    {
        return $this->lostTo !== null;
    }

    /**
     * @template T
     *
     * @param \Closure(): T $call a statement, or the commit
     *
     * @return T
     */
    public function during(\Closure $call): mixed
    {
        if ($this->lostTo !== null) {
            throw $this->lostTo;
        }
        try {
            return $call();
        } catch (DriverException $e) {
            // Outside a transaction such an error loses the statement alone, which its caller hears of.
            if ($this->depth > 0 && \in_array($e->getCode(), self::GIVEN_UP, true)) {
                $this->lostTo = $e;
            }

            throw $e;
        }
    }
}
