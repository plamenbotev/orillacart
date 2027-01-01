<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\DBAL\Connection;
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
 * manager is opened again once the outermost transaction has ended (ReopenedEntityManager, PLAN 1065), so the work
 * after it runs on one that works. Work deferred to AfterCommit runs once the outermost transaction commits, and
 * its failure is logged, never thrown (PLAN 1227); work for afterwards() once it ends, whatever the outcome. A rollback of the outermost
 * transaction in which WordPress ran queries lets go of WordPress's object cache (RolledBackObjectCache).
 *
 * The outermost transaction is the database handle's: a second container on WordPress's handle (a site of a
 * network on the same server, a test's own container) works inside the first one's transaction (PLAN 1150).
 */
final readonly class DoctrineTransactions implements Transactions
{
    /**
     * The savepoint set as the outermost transaction begins, there for as long as the transaction is. A statement of
     * WordPress's that lost a deadlock, or ended the transaction, takes it along, and wpdb tells nobody. Not set for a
     * migration, whose changes to tables end the transaction each (Doctrine runs those itself).
     */
    private const string MARK = 'ORILLACART_WHOLE';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private AfterCommit $afterCommit,
        private ?LoggerInterface $logger = null,
    ) {}

    /**
     * Whether the database gave the outermost transaction up for other work on the same rows: what Doctrine knows
     * as such (a deadlock, a lock waited for too long), and the errors it does not know by a name of their own,
     * after which the transaction is gone as well (LostTransaction::GIVEN_UP).
     */
    private static function givenUp(\Throwable $e): bool
    {
        return $e instanceof RetryableException || ($e instanceof DriverException && \in_array($e->getCode(), [...LostTransaction::GIVEN_UP, LostTransaction::NO_MARK], true));
    }

    public function run(\Closure $work): mixed
    {
        $outermost = !$this->isOpen();
        try {
            $result = $this->transaction($work);
        } catch (\Throwable $e) {
            // Not tried again here (PLAN 1227): the person asks again, on what the database holds then. Inside
            // other work the error goes on as it is, so the work around it rolls back too.
            throw $outermost && self::givenUp($e) ? new Contention($e) : $e;
        }
        // Once the database has kept the work, its answer stands: what waited for the commit (add-ons told of an
        // order) is logged when it fails, never told to the caller, who would do the saved work again (PLAN 1227).
        $failure = $this->afterCommit->commit();
        if ($failure !== null) {
            $this->logger?->error('Work after commit failed: {message}', ['message' => $failure->getMessage(), 'exception' => $failure]);
        }

        return $result;
    }

    /**
     * The transaction, through the database commit: run() then runs what waited for that commit.
     *
     * @template T
     *
     * @param \Closure(): T $work
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    private function transaction(\Closure $work): mixed
    {
        $connection = $this->entityManager->getConnection();
        if (!$connection->isTransactionActive()) {
            // New work: a failure before it may have closed the entity manager (PLAN 1065).
            $this->reopenIfClosed();
        }
        // What WordPress had run when the handle's outermost transaction began: whether it wrote in it (PLAN 1137).
        $outermost = !$this->isOpen();
        $wordPressAt = $outermost ? RolledBackObjectCache::mark() : null;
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
            if ($outermost) {
                $connection->executeStatement('SAVEPOINT ' . self::MARK);
            }
            $result = $work();
            $this->entityManager->flush();
            $this->afterCommit->writeLast();
            if ($outermost) {
                $connection->executeStatement('RELEASE SAVEPOINT ' . self::MARK);
            }
            $connection->commit();
        } catch (\Throwable $e) {
            FlushInTransaction::ended($connection);
            if ($handle !== null) {
                WritesInTransaction::ended($handle);
            }
            try {
                // A commit that failed has ended the transaction already: rolling back then would throw in its place.
                if ($connection->isTransactionActive()) {
                    $e = $outermost ? self::orItsLoss($connection, $e) : $e;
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

    /**
     * Why the work is undone; or that it is not, as its transaction was gone before: what was written after is kept.
     */
    private static function orItsLoss(Connection $connection, \Throwable $why): \Throwable
    {
        try {
            $connection->executeStatement('ROLLBACK TO SAVEPOINT ' . self::MARK);
        } catch (DriverException $e) {
            return $e->getCode() === LostTransaction::NO_MARK ? $e : $why;
        }

        return $why;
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

    public function last(string $what, mixed $one, \Closure $write): void
    {
        $this->afterCommit->last($what, $one, $write);
    }

    public function gathered(string $what): array
    {
        return $this->afterCommit->gathered($what);
    }

    private function reopenIfClosed(): void
    {
        if ($this->entityManager instanceof ReopenedEntityManager) {
            $this->entityManager->reopenIfClosed();
        }
    }
}
