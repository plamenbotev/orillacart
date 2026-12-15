<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine\StrictMysqli;

use Doctrine\DBAL\Driver\Exception as DriverException;

/**
 * Remembers that the database gave up the connection's transaction, until the code rolls it back (PLAN 1013).
 *
 * A deadlock's loser loses its whole transaction, savepoints and all, while the code that ran in it still counts
 * its savepoints (and so with the other errors of GIVEN_UP). Rolling back to one of them then failed ("SAVEPOINT does not exist"), and that failure took the
 * deadlock's place: the work was not tried again, and the shopper saw an error. And whatever ran next on the
 * connection ran outside any transaction, each statement kept on its own.
 *
 * So from the error until the rollback: going back to a savepoint is done already (isLost(), which the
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

    private bool $open = false;
    private ?DriverException $lostTo = null;

    public function began(): void
    {
        $this->open = true;
        $this->lostTo = null;
    }

    public function ended(): void
    {
        $this->open = false;
        $this->lostTo = null;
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
            if ($this->open && \in_array($e->getCode(), self::GIVEN_UP, true)) {
                $this->lostTo = $e;
            }

            throw $e;
        }
    }
}
