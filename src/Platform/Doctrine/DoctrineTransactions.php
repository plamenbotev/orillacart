<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use OrillaCart\Platform\Doctrine\StrictMysqli\LostTransaction;
use OrillaCart\Platform\Doctrine\StrictMysqli\WritesInTransaction;
use OrillaCart\Shared\Persistence\ChangedMeanwhile;
use OrillaCart\Shared\Persistence\Contention;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\WordPress\RolledBackObjectCache;
use Psr\Log\LoggerInterface;

/**
 * A database transaction around the work, saving the entity manager's changes before it commits. Work inside
 * other work runs in a savepoint. Unlike EntityManager::wrapInTransaction(), a failure does not close the entity
 * manager: an expected refusal, such as stock running out at checkout, leaves the request able to go on. When the
 * outermost transaction rolls back, the entity manager forgets what it had loaded, since those copies may hold
 * changes the database never got. A failed flush is different: Doctrine closes its entity manager then, and the
 * manager is opened again once the outermost transaction has ended (ReopenedEntityManager, PLAN 1065), so the retry
 * after a deadlock and the work after it run on one that works. Work deferred to AfterCommit runs once the
 * outermost transaction commits; work for afterwards() once it ends, whatever the outcome. A rollback of the outermost
 * transaction in which WordPress ran queries lets go of WordPress's object cache (RolledBackObjectCache).
 *
 * The outermost transaction is the database handle's: a second container on WordPress's handle (a site of a
 * network on the same server, a test's own container) works inside the first one's transaction (PLAN 1150).
 */
final readonly class DoctrineTransactions implements Transactions
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AfterCommit $afterCommit,
        private ?LoggerInterface $logger = null,
    ) {}

    public function runRetrying(callable $work): mixed
    {
        if ($this->isOpen()) {
            // Inside other work, this container's or another's on the handle: only the outermost transaction can
            // be tried again.
            return $this->run($work);
        }
        try {
            $result = $this->transaction($work);
        } catch (\Throwable $first) {
            if (!self::gaveWay($first)) {
                throw $first;
            }
            try {
                $result = $this->transaction($work);
            } catch (\Throwable $e) {
                throw self::gaveWay($e) && !$e instanceof ChangedMeanwhile ? new Contention($e) : $e;
            }
        }
        // Outside both attempts: a listener's conflict belongs to its own work. The order is already kept,
        // so neither place it again nor tell the caller to try again (PLAN 1224).
        try {
            $this->afterCommit->commit();
        } catch (\Throwable $e) {
            if (!$e instanceof Contention && !self::gaveWay($e)) {
                throw $e;
            }
            $this->logger?->error('Work after commit failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        }

        return $result;
    }

    /**
     * Whether the database gave the work up for other work on the same rows, and it may be tried again: what
     * Doctrine knows as such (a deadlock, a lock waited for too long), the errors it does not know by a name
     * of their own, after which the transaction is gone as well (LostTransaction::GIVEN_UP), and a save of a record
     * another changed meanwhile (its version moved, design 79): run again, the work reads it as it is now.
     */
    private static function gaveWay(\Throwable $e): bool
    {
        return $e instanceof RetryableException || $e instanceof ChangedMeanwhile || ($e instanceof DriverException && \in_array($e->getCode(), LostTransaction::GIVEN_UP, true));
    }

    public function run(callable $work): mixed
    {
        $result = $this->transaction($work);
        $this->afterCommit->commit();

        return $result;
    }

    /**
     * A single attempt through the database commit. Only the caller runs what waited for that commit.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transaction(callable $work): mixed
    {
        $connection = $this->entityManager->getConnection();
        if (!$connection->isTransactionActive()) {
            // New work: a failure before it may have closed the entity manager (PLAN 1065).
            $this->reopenIfClosed();
        }
        // What WordPress had run when the handle's outermost transaction began: whether it wrote in it (PLAN 1137).
        $wordPressAt = $this->isOpen() ? null : RolledBackObjectCache::mark();
        $connection->beginTransaction();
        // Only the shop's transactions satisfy FlushInTransaction, not one a repository begins itself (PLAN 1149), and
        // only they let a statement written by hand change the database (PLAN 1159), on the handle they run on.
        FlushInTransaction::begun($connection);
        $handle = $connection->getNativeConnection();
        $handle = \is_object($handle) ? $handle : null;
        if ($handle !== null) {
            WritesInTransaction::begun($handle);
        }
        $this->afterCommit->begin();
        try {
            $result = $work();
            $this->entityManager->flush();
            $connection->commit();
        } catch (\Throwable $e) {
            FlushInTransaction::ended($connection);
            if ($handle !== null) {
                WritesInTransaction::ended($handle);
            }
            try {
                // A commit that failed has ended the transaction already: rolling back then would throw in its place.
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
            } finally {
                if ($connection->getTransactionNestingLevel() === 0) {
                    // What was loaded is not what the database holds now; a failed flush also closed the manager.
                    $this->entityManager->clear();
                    $this->reopenIfClosed();
                }
                if (!$this->isOpen()) {
                    // WordPress's cache still holds what it wrote in the transaction, which the database never kept.
                    RolledBackObjectCache::rolledBack($wordPressAt);
                }
                // Once the rollback is done: what must be kept whatever the outcome is kept then (PLAN 1144).
                $failure = $this->afterCommit->rollBack();
                if ($failure !== null) {
                    $this->logger?->error('Work done after a rolled-back transaction failed: {message}', ['message' => $failure->getMessage(), 'exception' => $failure]);
                }
            }

            // A record another changed since it was read: refused, as saving would undo their change (design 79).
            throw $e instanceof OptimisticLockException ? new ChangedMeanwhile($e) : $e;
        }
        FlushInTransaction::ended($connection);
        if ($handle !== null) {
            WritesInTransaction::ended($handle);
        }

        return $result;
    }

    /** Open on the handle the shop's work runs on, by this container or another sharing it (PLAN 1150). */
    public function isOpen(): bool
    {
        return SharedHandle::inTransaction($this->entityManager->getConnection());
    }

    public function afterwards(\Closure $work): void
    {
        $this->afterCommit->afterwards($work);
    }

    private function reopenIfClosed(): void
    {
        if ($this->entityManager instanceof ReopenedEntityManager) {
            $this->entityManager->reopenIfClosed();
        }
    }
}
