<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine\StrictMysqli;

use Doctrine\DBAL\Driver\Connection as ConnectionInterface;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Mysqli\Exception\ConnectionError;
use Doctrine\DBAL\Driver\Result as ResultInterface;
use Doctrine\DBAL\Driver\Statement as StatementInterface;

final class Connection extends AbstractConnectionMiddleware
{
    /** @var \WeakMap<object, true> the database connections whose locking reads were set to wait in line */
    private readonly \WeakMap $inLine;

    public function __construct(ConnectionInterface $wrappedConnection)
    {
        parent::__construct($wrappedConnection);
        $this->inLine = new \WeakMap();
    }

    public function prepare(string $sql): StatementInterface
    {
        WritesInTransaction::check($this->handle(), $sql);
        $transaction = $this->transaction();

        return new Statement($transaction->during(fn(): StatementInterface => StrictErrors::run(fn(): StatementInterface => parent::prepare($sql))), $transaction);
    }

    public function query(string $sql): ResultInterface
    {
        WritesInTransaction::check($this->handle(), $sql);

        return new Result($this->transaction()->during(fn(): ResultInterface => StrictErrors::run(fn(): ResultInterface => parent::query($sql))));
    }

    public function exec(string $sql): int|string
    {
        // The database rolled the whole transaction back, this savepoint with it: there is nothing left to undo,
        // and nothing to mark (the work's next statement is refused with the error).
        WritesInTransaction::check($this->handle(), $sql);
        $transaction = $this->transaction();
        if ($transaction->isLost() && preg_match('/^(ROLLBACK TO )?SAVEPOINT \w+$/D', $sql) === 1) {
            return 0;
        }

        return $transaction->during(fn(): int|string => StrictErrors::run(fn(): int|string => parent::exec($sql)));
    }

    public function lastInsertId(): int|string
    {
        return StrictErrors::run(fn(): int|string => parent::lastInsertId());
    }

    public function beginTransaction(): void
    {
        $this->waitInLine();
        $transaction = $this->transaction();
        StrictErrors::run(fn() => parent::beginTransaction());
        $transaction->began();
    }

    public function commit(): void
    {
        $transaction = $this->transaction();
        try {
            // A transaction the database gave up has nothing to commit: saying it did would lose the work in silence.
            $transaction->during(fn() => StrictErrors::run(fn() => parent::commit()));
        } finally {
            // Ended either way: a commit that failed, or was refused, has ended the transaction on the server too.
            $transaction->ended();
        }
    }

    public function rollBack(): void
    {
        $transaction = $this->transaction();
        try {
            StrictErrors::run(fn() => parent::rollBack());
        } finally {
            $transaction->ended();
        }
    }

    /** The transaction of the handle this connection runs on, which other connections may share (PLAN 1150). */
    private function transaction(): LostTransaction
    {
        $handle = $this->handle();
        $transaction = LostTransaction::on($handle);
        // The statement before was WordPress's, and it lost the transaction: wpdb answers false and goes on.
        if ($handle instanceof \mysqli && \in_array($handle->errno, LostTransaction::GIVEN_UP, true)) {
            $transaction->lost(ConnectionError::new($handle));
        }

        return $transaction;
    }

    /** The handle this connection runs on: a mysqli connection; one without a handle of its own shares nothing. */
    private function handle(): object
    {
        $native = $this->getNativeConnection();

        return \is_object($native) ? $native : $this;
    }

    /**
     * The shop takes stock, places an order and pays it by locking the rows first (SELECT … FOR UPDATE) and
     * reading them as they are then: whoever comes second waits, then sees what the first left. MariaDB, from
     * 11.6.2, by default refuses instead a locking read of a row that changed since the transaction first read
     * anything (innodb_snapshot_isolation; error 1020), and gives up the whole transaction: two shoppers buying
     * the same lamp at once, and one of them was told the shop is busy. The switch is the session's to set, so the
     * connection's transactions read as the shop was written for, and as MySQL reads. A MariaDB without the switch
     * reads so already; where it cannot be set, the refusal is tried again (LostTransaction).
     */
    private function waitInLine(): void
    {
        $native = $this->getNativeConnection();
        if (!\is_object($native) || isset($this->inLine[$native])) {
            return;
        }
        $this->inLine[$native] = true;
        if (!str_contains($this->getServerVersion(), 'MariaDB')) {
            return;
        }
        try {
            StrictErrors::run(fn(): int|string => parent::exec('SET SESSION innodb_snapshot_isolation = OFF'));
        } catch (DriverException) {
            // No such switch, or it cannot be set: see above.
        }
    }

    public function getServerVersion(): string
    {
        return StrictErrors::run(fn(): string => parent::getServerVersion());
    }
}
