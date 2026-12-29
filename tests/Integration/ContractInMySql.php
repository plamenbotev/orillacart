<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Ordering\Infrastructure\Doctrine\DoctrineOrderRepository;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineLoadedEntities;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\Doctrine\ReopenedEntityManager;
use OrillaCart\Tests\Fixtures\Ordering\ContractOrders;

/**
 * The real side of a port's contract (PLAN 1160, 1183): an entity manager of the test's own, its work run in the
 * shop's transactions (only those let a save flush), what it loaded forgotten when the contract asks, real orders
 * for the rows that name one (the foreign keys stay on), and only the test's own rows taken away after it, as the
 * database is the site's.
 */
trait ContractInMySql
{
    private ?ReopenedEntityManager $contractEntities = null;
    private ?DoctrineTransactions $contractTransactions = null;
    /** @var list<int> the orders made for the test, the first asked for first */
    private array $contractOrders = [];
    private string $contractTag = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        $this->deleteOrders();
        parent::tearDown();
    }

    /** Takes away the test's own rows, before it (a run broken off left them) and after; what goes with its orders needs none. */
    private function clean(): void {}

    private function entities(): ReopenedEntityManager
    {
        return $this->contractEntities ??= new EntityManagerFactory(DatabaseConfig::fromWordPress(), SiteContext::now())->create();
    }

    private function transactions(): DoctrineTransactions
    {
        return $this->contractTransactions ??= new DoctrineTransactions($this->entities(), new AfterCommit());
    }

    /** What the request loaded, read again after a statement past the entities, as the shop's own is. */
    private function loaded(): DoctrineLoadedEntities
    {
        return new DoctrineLoadedEntities($this->entities());
    }

    /** Runs the work as the shop does: in one of its transactions. */
    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions()->run($work);
    }

    /** Forgets what was loaded: the next read is the database's. */
    protected function forget(): void
    {
        $this->entities()->clear();
    }

    /**
     * A real order for the test's rows to name, made the first time it is asked for: the n-th of the test's, made
     * after those before it, so their ids rise as their numbers do.
     */
    protected function order(int $which = 0): int
    {
        if ($this->contractTag === '') {
            $this->contractTag = 'c1183' . bin2hex(random_bytes(4));
        }
        $orders = new DoctrineOrderRepository($this->entities());
        while (\count($this->contractOrders) <= $which) {
            $order = ContractOrders::one($this->contractTag, 'order' . \count($this->contractOrders), '5.00');
            $this->inTransaction(static fn() => $orders->save($order));
            $this->contractOrders[] = $order->id();
        }

        return $this->contractOrders[$which];
    }

    /**
     * Deletes the test's own rows, those of the plugin's table the condition picks, as WordPress writes.
     *
     * @param literal-string $where
     */
    private function deleteOwn(string $table, string $where, int|string ...$values): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $sql = "DELETE FROM %i WHERE {$where}";
        $wpdb->query((string) $wpdb->prepare($sql, $wpdb->prefix . 'orillacart_' . $table, ...$values));
    }

    /**
     * Takes away the orders made for the test, with what names them: what keeps an order (its payments, refunds,
     * returns and invoices) first, the rest goes with it (the keys' ON DELETE CASCADE).
     */
    private function deleteOrders(): void
    {
        if ($this->contractOrders === []) {
            return;
        }
        $in = 'order_id IN (' . implode(', ', array_fill(0, \count($this->contractOrders), '%d')) . ')';
        foreach (['returns', 'invoices', 'refunds', 'payments'] as $table) {
            $this->deleteOwn($table, $in, ...$this->contractOrders);
        }
        $this->deleteOwn('orders', 'id IN (' . implode(', ', array_fill(0, \count($this->contractOrders), '%d')) . ')', ...$this->contractOrders);
        $this->deleteOwn('order_facets', 'value LIKE %s', '%' . $this->contractTag . '%');
        $this->contractOrders = [];
    }
}
