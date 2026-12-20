<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Ordering\Domain\DownloadGrantRepository;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Ordering\Infrastructure\Doctrine\DoctrineDownloadGrantRepository;
use OrillaCart\Ordering\Infrastructure\Doctrine\DoctrineOrderRepository;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Tests\Fixtures\Ordering\DownloadGrantRepositoryContract;

/** The download grants in MySQL, to the same contract as the tests' (InMemoryDownloadGrantRepositoryTest). */
final class DoctrineDownloadGrantRepositoryTest extends DownloadGrantRepositoryContract
{
    private EntityManagerInterface $entities;
    private DoctrineTransactions $transactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entities = new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create();
        $this->transactions = new DoctrineTransactions($this->entities, new AfterCommit());
    }

    protected function tearDown(): void
    {
        // The orders the test made, with their grants; the filters' values only this test used.
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $ids = array_map(static fn($order): int => $order->id(), $this->made);
        if ($ids !== []) {
            $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE id IN (' . implode(', ', array_fill(0, \count($ids), '%d')) . ')', $wpdb->prefix . 'orillacart_orders', ...$ids));
        }
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE value LIKE %s', $wpdb->prefix . 'orillacart_order_facets', '%' . $wpdb->esc_like($this->tag) . '%'));
    }

    protected function grants(): DownloadGrantRepository
    {
        return new DoctrineDownloadGrantRepository($this->entities);
    }

    protected function orders(): OrderRepository
    {
        return new DoctrineOrderRepository($this->entities);
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void
    {
        $this->entities->clear();
    }
}
