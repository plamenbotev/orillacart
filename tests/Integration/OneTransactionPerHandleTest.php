<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Plugin;
use OrillaCart\Shared\Persistence\Transactions;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Runs inside wp-env. Two of the shop's containers share WordPress's database handle: one per site on a network
 * whose sites share a server, or a test's own beside the plugin's. MySQL's START TRANSACTION commits what is open
 * on the handle, so the second container beginning one there kept the first one's work half done (design 79). It
 * begins a savepoint in it instead: what it keeps is kept only if the first is.
 */
final class OneTransactionPerHandleTest extends TestCase
{
    public function testASecondConnectionNestsInTheTransactionOpenOnItsHandle(): void
    {
        $theirs = $this->connection(Plugin::booted()?->container());
        $ours = $this->connection(new Kernel(new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->container());
        self::assertNotSame($theirs, $ours);
        $theirs->executeStatement('CREATE TEMPORARY TABLE oc_handle_test (n INT)');
        $count = static fn(): int => is_numeric($n = $theirs->fetchOne('SELECT COUNT(*) FROM oc_handle_test')) ? (int) $n : -1;

        try {
            $theirs->beginTransaction();
            $theirs->executeStatement('INSERT INTO oc_handle_test VALUES (1)');
            $ours->beginTransaction();
            $ours->executeStatement('INSERT INTO oc_handle_test VALUES (2)');
            $ours->rollBack();
            self::assertSame(1, $count(), 'the second rolled back its own row only');
            $ours->beginTransaction();
            $ours->executeStatement('INSERT INTO oc_handle_test VALUES (3)');
            $ours->commit();
            self::assertSame(2, $count());
            $theirs->rollBack();

            self::assertSame(0, $count(), 'the first one rolled back took all with it: nothing was committed half done');
            self::assertSame(0, $ours->getTransactionNestingLevel());
        } finally {
            $theirs->executeStatement('DROP TEMPORARY TABLE IF EXISTS oc_handle_test');
        }
    }

    private function connection(mixed $container): Connection
    {
        self::assertInstanceOf(ContainerInterface::class, $container);
        // The connection the shop's transactions are begun on: only services are public.
        $transactions = $container->get(Transactions::class);
        self::assertInstanceOf(DoctrineTransactions::class, $transactions);
        $entities = new \ReflectionProperty(DoctrineTransactions::class, 'entityManager')->getValue($transactions);
        self::assertInstanceOf(EntityManagerInterface::class, $entities);

        return $entities->getConnection();
    }
}
