<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\Doctrine\ReopenedEntityManager;
use OrillaCart\Platform\PluginContext;

/**
 * For a contract's real side (PLAN 1160): an entity manager of the test's own, and the shop's transactions on it
 * (only those let a save flush, FlushInTransaction). Rows that name an order no shop has are kept without one: the
 * foreign keys are off on this connection only, and the test removes what it made.
 */
trait OwnShopTransactions
{
    private ReopenedEntityManager $entities;
    private DoctrineTransactions $transactions;

    private function openEntities(): void
    {
        $this->entities = new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create();
        $this->transactions = new DoctrineTransactions($this->entities, new AfterCommit());
        $this->entities->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
    }

    /** Runs the work as the shop does: in one of its transactions. */
    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    /**
     * Removes the rows of the shop's table that the condition finds.
     *
     * @param literal-string $where
     */
    private function removeRows(string $table, string $where, int|string ...$values): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query((string) $wpdb->prepare("DELETE FROM %i WHERE {$where}", $wpdb->prefix . 'orillacart_' . $table, ...$values));
    }
}
