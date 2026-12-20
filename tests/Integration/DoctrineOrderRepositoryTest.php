<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Ordering\Infrastructure\Doctrine\DoctrineOrderRepository;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Tests\Fixtures\Ordering\OrderRepositoryContract;

/** The orders in MySQL, to the same contract as the tests' (InMemoryOrderRepositoryTest). */
final class DoctrineOrderRepositoryTest extends OrderRepositoryContract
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
        $orders = $this->orders();
        $this->forget();
        foreach ($this->made as $made) {
            $this->inTransaction(static function () use ($orders, $made): void {
                $order = $orders->find($made->id(), true);
                if ($order !== null) {
                    $orders->remove($order);
                }
            });
        }
        // The filters' values only this test used.
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE value LIKE %s', $wpdb->prefix . 'orillacart_order_facets', '%' . $wpdb->esc_like($this->tag()) . '%'));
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
