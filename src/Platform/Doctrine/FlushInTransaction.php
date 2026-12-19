<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\ORM\Event\OnFlushEventArgs;
use OrillaCart\Shared\Domain\Contract;

/**
 * Every change is saved inside a transaction (design 79, PLAN 1066): a change made of several steps is then kept
 * whole or not at all, and a refusal found halfway leaves nothing behind. A flush with something to write and no
 * transaction of the shop's open breaks that contract. (Doctrine wraps each flush in a transaction of its own, but
 * only around that one flush: what the work changed before and after it would be kept apart.)
 */
final class FlushInTransaction
{
    public function onFlush(OnFlushEventArgs $event): void
    {
        $manager = $event->getObjectManager();
        $work = $manager->getUnitOfWork();
        if ($work->getScheduledEntityInsertions() === [] && $work->getScheduledEntityUpdates() === [] && $work->getScheduledEntityDeletions() === [] && $work->getScheduledCollectionUpdates() === [] && $work->getScheduledCollectionDeletions() === []) {
            return;
        }
        Contract::holds($manager->getConnection()->isTransactionActive(), 'Entities were saved outside a transaction: change them inside Transactions::run(), so a change is kept whole or not at all.');
    }
}
