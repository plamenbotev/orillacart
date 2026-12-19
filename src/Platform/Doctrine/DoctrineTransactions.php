<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use OrillaCart\Platform\Doctrine\StrictMysqli\LostTransaction;
use OrillaCart\Shared\Persistence\ChangedMeanwhile;
use OrillaCart\Shared\Persistence\Contention;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * A database transaction around the work, saving the entity manager's changes before it commits. Work inside
 * other work runs in a savepoint. Unlike EntityManager::wrapInTransaction(), a failure does not close the entity
 * manager: an expected refusal, such as stock running out at checkout, leaves the request able to go on. When the
 * outermost transaction rolls back, the entity manager forgets what it had loaded, since those copies may hold
 * changes the database never got. A failed flush is different: Doctrine closes its entity manager then, and the
 * manager is opened again once the outermost transaction has ended (ReopenedEntityManager, PLAN 1065), so the retry
 * after a deadlock and the work after it run on one that works. Work deferred to AfterCommit runs once the
 * outermost transaction commits.
 */
final readonly class DoctrineTransactions implements Transactions
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private AfterCommit $afterCommit,
    ) {}

    public function runRetrying(callable $work): mixed
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            // Inside other work: only the outermost transaction can be tried again.
            return $this->run($work);
        }
        try {
            return $this->run($work);
        } catch (\Throwable $first) {
            if (!self::gaveWay($first)) {
                throw $first;
            }
            try {
                return $this->run($work);
            } catch (\Throwable $e) {
                throw self::gaveWay($e) && !$e instanceof ChangedMeanwhile ? new Contention($e) : $e;
            }
        }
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
        $connection = $this->entityManager->getConnection();
        if (!$connection->isTransactionActive()) {
            // New work: a failure before it may have closed the entity manager (PLAN 1065).
            $this->reopenIfClosed();
        }
        $connection->beginTransaction();
        $this->afterCommit->begin();
        try {
            $result = $work();
            $this->entityManager->flush();
            $connection->commit();
        } catch (\Throwable $e) {
            $this->afterCommit->rollBack();
            // A commit that failed has ended the transaction already: rolling back then would throw in its place.
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            if ($connection->getTransactionNestingLevel() === 0) {
                // What was loaded is not what the database holds now; a failed flush also closed the manager.
                $this->entityManager->clear();
                $this->reopenIfClosed();
            }

            // A record another changed since it was read: refused, as saving would undo their change (design 79).
            throw $e instanceof OptimisticLockException ? new ChangedMeanwhile($e) : $e;
        }
        $this->afterCommit->commit();

        return $result;
    }

    public function isOpen(): bool
    {
        return $this->entityManager->getConnection()->isTransactionActive();
    }

    private function reopenIfClosed(): void
    {
        if ($this->entityManager instanceof ReopenedEntityManager) {
            $this->entityManager->reopenIfClosed();
        }
    }
}
