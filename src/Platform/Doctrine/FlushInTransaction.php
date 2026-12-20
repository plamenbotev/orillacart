<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Event\OnFlushEventArgs;
use OrillaCart\Shared\Domain\Contract;

/**
 * Every change is saved inside a transaction of the shop's (design 79, PLAN 1066): a change made of several steps
 * is then kept whole or not at all, and a refusal found halfway leaves nothing behind. A flush with something to
 * write and no transaction of the shop's open breaks that contract. (Doctrine wraps each flush in a transaction of
 * its own, but only around that one flush: what the work changed before and after it would be kept apart.)
 *
 * Only Transactions::run() counts (PLAN 1149): a repository that begins a transaction of its own around its save
 * satisfies a check of any open transaction, yet the work around it still commits in pieces, and a record another
 * changed meanwhile then escapes as Doctrine's error instead of the shop's ChangedMeanwhile. DoctrineTransactions
 * marks where the shop's transactions begin and end, on each connection.
 */
final class FlushInTransaction
{
    /** How deep the shop's transactions are on each connection. */
    private static ?OpenTransactions $open = null;

    /** A transaction of the shop's began on the connection. */
    public static function begun(Connection $connection): void
    {
        self::open()->begun($connection);
    }

    /** A transaction of the shop's on the connection was committed or rolled back. */
    public static function ended(Connection $connection): void
    {
        self::open()->ended($connection);
    }

    public function onFlush(OnFlushEventArgs $event): void
    {
        $manager = $event->getObjectManager();
        $work = $manager->getUnitOfWork();
        if ($work->getScheduledEntityInsertions() === [] && $work->getScheduledEntityUpdates() === [] && $work->getScheduledEntityDeletions() === [] && $work->getScheduledCollectionUpdates() === [] && $work->getScheduledCollectionDeletions() === []) {
            return;
        }
        $connection = $manager->getConnection();
        Contract::holds($connection->isTransactionActive() && self::open()->open($connection), 'Entities were saved outside a transaction of the shop\'s: change them inside Transactions::run(), so a change is kept whole or not at all.');
    }

    private static function open(): OpenTransactions
    {
        return self::$open ??= new OpenTransactions();
    }
}
