<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Inventory\Infrastructure\Doctrine\DoctrineStockLevelRepository;
use OrillaCart\Inventory\Infrastructure\Doctrine\DoctrineStockMovements;
use OrillaCart\Inventory\Infrastructure\Doctrine\DoctrineStockroomRepository;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\PluginContext;

/**
 * The inventory's stores in MySQL, for their contracts (PLAN 1160): an entity manager of the test's own, and only
 * the rows its contract made taken away after it, as the database is the site's.
 */
trait InventoryInMySql
{
    private EntityManagerInterface $entities;
    private DoctrineTransactions $transactions;

    protected function setUp(): void
    {
        $this->entities = new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create();
        $this->transactions = new DoctrineTransactions($this->entities, new AfterCommit());
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void
    {
        $this->entities->clear();
    }

    private function stockroomsInMySql(): DoctrineStockroomRepository
    {
        return new DoctrineStockroomRepository($this->entities);
    }

    private function levelsInMySql(): DoctrineStockLevelRepository
    {
        return new DoctrineStockLevelRepository($this->entities, $this->transactions);
    }

    private function movementsInMySql(): DoctrineStockMovements
    {
        return new DoctrineStockMovements($this->entities);
    }

    private function clean(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        // The contracts' items are numbered from 9 160 000, their stockrooms named "Contract 1160 …".
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE item_id BETWEEN %d AND %d', $wpdb->prefix . 'orillacart_stock_movements', 9_160_000, 9_160_999));
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE item_id BETWEEN %d AND %d', $wpdb->prefix . 'orillacart_stock_levels', 9_160_000, 9_160_999));
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE name LIKE %s', $wpdb->prefix . 'orillacart_stockrooms', $wpdb->esc_like('Contract 1160 ') . '%'));
    }
}
