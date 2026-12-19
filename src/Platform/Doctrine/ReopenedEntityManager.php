<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\Common\EventManager;
use Doctrine\ORM\Decorator\EntityManagerDecorator;
use Doctrine\ORM\EntityManager;
use OrillaCart\Shared\Domain\Contract;

/**
 * The shop's entity manager, opened again after a failure closed it (PLAN 1065).
 *
 * Doctrine closes its entity manager for good when a flush fails (a deadlock, a duplicate key): every later write
 * on it throws "the EntityManager is closed". The container holds one, so before this the retry after a deadlock,
 * and every later job of a worker, failed too. Whatever holds this one gets a working manager again, on the same
 * connection, configuration and listeners, once the transaction the failure happened in has ended: opened inside
 * it, what was written before the failure would be lost from view while the transaction still held it.
 */
final class ReopenedEntityManager extends EntityManagerDecorator
{
    /**
     * Opens a new manager in place of a closed one. Called where a new piece of work starts: the outermost
     * transaction (Transactions::run()), and after one that failed.
     */
    public function reopenIfClosed(): void
    {
        if ($this->wrapped->isOpen()) {
            return;
        }
        $connection = $this->wrapped->getConnection();
        $events = $this->wrapped->getEventManager();
        \assert($events instanceof EventManager);
        Contract::holds(!$connection->isTransactionActive(), 'The entity manager was reopened inside the transaction whose failure closed it: reopen it once that transaction has ended.');
        $this->wrapped = new EntityManager($connection, $this->wrapped->getConfiguration(), $events);
    }
}
