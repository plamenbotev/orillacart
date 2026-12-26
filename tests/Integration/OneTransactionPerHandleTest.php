<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Kernel;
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
        $ours = $this->connection(new Kernel(SiteContext::now())->container());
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

    /**
     * PLAN 1150: the second container knows it works in the first one's transaction: it is open (nothing leaves the
     * shop), its work after commit waits for the first one's commit, and it does not try the first one's work again.
     */
    public function testTheSecondContainerWorksInTheFirstOnesTransaction(): void
    {
        $theirs = $this->transactions(Plugin::booted()?->container());
        $ours = $this->transactions(new Kernel(SiteContext::now())->container());
        $after = new \ReflectionProperty(DoctrineTransactions::class, 'afterCommit')->getValue($ours);
        self::assertInstanceOf(AfterCommit::class, $after);
        /** @var \ArrayObject<int, string> $ran */
        $ran = new \ArrayObject();

        $theirs->run(function () use ($ours, $after, $ran): void {
            self::assertTrue($ours->isOpen(), 'open on the handle: a mail is queued, a request waits');
            $ours->run(static function () use ($after, $ran): void {
                $after->defer(static function () use ($ran): void {
                    $ran[] = 'kept';
                });
            });
            $after->afterwards(static function () use ($ran): void {
                $ran[] = 'ended';
            });
            self::assertSame([], $ran->getArrayCopy(), 'waits for the transaction the work is in, not for its savepoint');
        });

        self::assertSame(['kept', 'ended'], $ran->getArrayCopy());
        self::assertFalse($ours->isOpen());
    }

    /**
     * PLAN 1150: what the database gave up, it gave up for both. Before, the first one went on as if nothing had
     * happened, its statements kept one by one outside any transaction.
     */
    public function testATransactionLostInTheSecondIsLostForTheFirst(): void
    {
        $theirs = $this->connection(Plugin::booted()?->container());
        $ours = $this->connection(new Kernel(SiteContext::now())->container());
        $theirs->beginTransaction();
        try {
            $ours->beginTransaction();
            try {
                // The deadlock's error, as the database reports it.
                $ours->executeStatement("SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213, MESSAGE_TEXT = 'Deadlock found when trying to get lock'");
                self::fail('The deadlock is heard of.');
            } catch (\Doctrine\DBAL\Exception\DriverException $e) {
                self::assertSame(1213, $e->getCode());
            }
            $ours->rollBack();
            self::assertSame(0, $ours->getTransactionNestingLevel(), 'its savepoint went with the transaction: nothing to go back to');

            try {
                $theirs->fetchOne('SELECT 1');
                self::fail('The first one\'s work is refused: its transaction is gone.');
            } catch (\Doctrine\DBAL\Exception\DriverException $e) {
                self::assertSame(1213, $e->getCode());
            }
        } finally {
            $theirs->rollBack();
        }
        self::assertEquals(1, $theirs->fetchOne('SELECT 1'), 'rolled back, the connection works on');
    }

    /**
     * A deadlock that a statement of WordPress's lost ends the whole transaction, and wpdb tells nobody: the work after
     * it was then kept piece by piece, and its rollback undid nothing, in silence.
     */
    public function testATransactionWordPressLostIsHeardOf(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $ours = $this->connection(Plugin::booted()?->container());
        $transactions = $this->transactions(Plugin::booted()?->container());
        $heard = static function (\Closure $work) use ($transactions): ?int {
            try {
                $transactions->run($work);
            } catch (\Throwable $e) {
                for ($at = $e; $at !== null; $at = $at->getPrevious()) {
                    if ($at instanceof \Doctrine\DBAL\Driver\Exception) {
                        return $at->getCode();
                    }
                }
            }

            return null;
        };
        $quiet = $wpdb->suppress_errors();
        try {
            self::assertSame(1213, $heard(static function () use ($wpdb, $ours): void {
                $wpdb->query("SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213, MESSAGE_TEXT = 'Deadlock found when trying to get lock'");
                $ours->fetchOne('SELECT 1');
                self::fail('The next statement of the shop is refused.');
            }));
            // As the database leaves it, with statements of WordPress's after.
            $ended = static function () use ($wpdb): void {
                $wpdb->query('ROLLBACK');
                $wpdb->query('SELECT 1');
            };
            self::assertSame(1305, $heard($ended), 'what is saved');
            self::assertSame(1305, $heard(static function () use ($ended): never {
                $ended();

                throw new \DomainException('undone');
            }), 'what is undone');
        } finally {
            $wpdb->suppress_errors($quiet);
        }
        self::assertNull($heard(static fn(): mixed => $wpdb->get_var('SELECT 1')), 'the connection works on');
    }

    /**
     * PLAN 1137: WordPress caches what it writes, and its cache does not roll back. A rolled-back option was served
     * as saved, and an update to the same value later wrote nothing.
     */
    public function testWhatWordPressWroteInARolledBackTransactionIsNotServedFromItsCache(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $transactions = $this->transactions(Plugin::booted()?->container());
        update_option('orillacart_rollback_test', 'before');
        try {
            try {
                $transactions->run(static function (): never {
                    update_option('orillacart_rollback_test', 'rolled back');

                    throw new \DomainException('refused');
                });
            } catch (\DomainException) {
            }

            $row = $wpdb->get_var($wpdb->prepare('SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, 'orillacart_rollback_test'));
            self::assertSame('before', $row);
            self::assertSame($row, get_option('orillacart_rollback_test'));
        } finally {
            delete_option('orillacart_rollback_test');
        }
    }

    private function transactions(mixed $container): DoctrineTransactions
    {
        self::assertInstanceOf(ContainerInterface::class, $container);
        $transactions = $container->get(Transactions::class);
        self::assertInstanceOf(DoctrineTransactions::class, $transactions);

        return $transactions;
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
