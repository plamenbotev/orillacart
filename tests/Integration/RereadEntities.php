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
 * The real side of a repository's contract (PLAN 1160): an entity manager of the test's own, its work run in the
 * shop's transactions, and what it loaded forgotten when the contract asks, so the next read is the database's.
 */
trait RereadEntities
{
    private ?ReopenedEntityManager $rereadEntities = null;

    private function entities(): ReopenedEntityManager
    {
        return $this->rereadEntities ??= new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create();
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return new DoctrineTransactions($this->entities(), new AfterCommit())->run($work);
    }

    protected function forget(): void
    {
        $this->entities()->clear();
    }

    /** Deletes the test's own rows, those of the plugin's table the condition picks, as WordPress writes. */
    private function deleteOwn(string $table, string $where): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query('DELETE FROM ' . DatabaseConfig::fromWordPress()->tablePrefix . $table . ' WHERE ' . $where);
    }
}
