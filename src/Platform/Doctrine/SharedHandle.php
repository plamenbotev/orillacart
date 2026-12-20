<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\DBAL\Connection;
use OrillaCart\Platform\Doctrine\StrictMysqli\LostTransaction;

/**
 * The database handle a connection's statements run on, and the transaction open there, whichever of the shop's
 * containers began it (PLAN 1150). Under WordPress every container's connection shares wpdb's handle
 * (WordPressConnection), so a container that has begun nothing itself may still be inside another's transaction:
 * what it does is kept or dropped with that one.
 */
final class SharedHandle
{
    /**
     * The handle, or null while the connection has none open of its own and WordPress none to share: nothing can
     * be open on it then, and nothing is opened only to ask.
     */
    public static function of(Connection $connection): ?object
    {
        if (!$connection->isConnected() && !WordPressConnection::available()) {
            return null;
        }
        $native = $connection->getNativeConnection();

        return \is_object($native) ? $native : null;
    }

    /** Whether a transaction is open on the connection's handle, its own or another container's. */
    public static function inTransaction(Connection $connection): bool
    {
        if ($connection->isTransactionActive()) {
            return true;
        }
        $handle = self::of($connection);

        return $handle !== null && LostTransaction::on($handle)->depth() > 0;
    }
}
