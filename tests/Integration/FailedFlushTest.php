<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Catalog\Domain\MarkedProduct;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\Doctrine\ReopenedEntityManager;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Shared\Domain\ContractBroken;
use PHPUnit\Framework\TestCase;

/**
 * Runs inside wp-env. Doctrine closes its entity manager when a flush fails; the shop's is opened again for the
 * work after it (PLAN 1065): before, the retry after a deadlock and every later job of a worker failed with "the
 * EntityManager is closed". And a flush outside a transaction breaks a contract (PLAN 1066).
 */
final class FailedFlushTest extends TestCase
{
    private const int PRODUCT = 999_999_065;

    private ReopenedEntityManager $entities;
    private DoctrineTransactions $transactions;
    private string $table;

    protected function setUp(): void
    {
        $database = DatabaseConfig::fromWordPress();
        $this->entities = new EntityManagerFactory($database, new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create();
        $this->transactions = new DoctrineTransactions($this->entities, new AfterCommit());
        $this->table = $database->tablePrefix . 'product_marks';
        // The rows name no product: the index and the manager are under test, not the product's foreign key.
        $this->entities->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
    }

    protected function tearDown(): void
    {
        $connection = $this->entities->getConnection();
        $connection->executeStatement("DELETE FROM {$this->table} WHERE product_id = " . self::PRODUCT);
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
    }

    public function testTheWorkAfterAFailedFlushSavesAgain(): void
    {
        $this->transactions->run(fn() => $this->entities->persist(new MarkedProduct(self::PRODUCT, 'first')));
        try {
            $this->transactions->run(fn() => $this->entities->persist(new MarkedProduct(self::PRODUCT, 'first')));
            self::fail('A second mark of the same name was saved.');
        } catch (UniqueConstraintViolationException) {
        }

        $this->transactions->run(fn() => $this->entities->persist(new MarkedProduct(self::PRODUCT, 'second')));

        self::assertTrue($this->entities->isOpen());
        self::assertSame(['first', 'second'], $this->entities->getConnection()->fetchFirstColumn("SELECT mark FROM {$this->table} WHERE product_id = ? ORDER BY mark", [self::PRODUCT]));
    }

    public function testASaveOutsideATransactionBreaksAContract(): void
    {
        $this->entities->persist(new MarkedProduct(self::PRODUCT, 'outside'));

        $this->expectException(ContractBroken::class);
        $this->entities->flush();
    }
}
