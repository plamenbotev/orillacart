<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use Doctrine\DBAL\Connection;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\WordPress\Extensions\AddOnDatabase;
use OrillaCart\Platform\WordPress\Extensions\AddOnSecrets;
use OrillaCart\Platform\WordPress\Extensions\AddOnTransactions;
use OrillaCart\Platform\WordPress\Extensions\TableNames;
use OrillaCart\Platform\WordPress\Security\SiteSignatures;
use OrillaCart\Tests\Integration\SiteContext;
use OrillaCartExtensions\Packages\Infrastructure\Database\ExtensionTables;
use OrillaCartExtensions\Platform\OwnPlugin;

/**
 * The extensions' tables on the site, for the database's side of their contracts: on a connection and transactions of
 * the test's own, with only the test's rows (its extensions' ids begin with contract_1314_) taken away after it.
 */
trait ExtensionTablesInMySql
{
    private ?DoctrineTransactions $extensionTransactions = null;
    private ?ExtensionTables $extensionTables = null;

    private function tables(): ExtensionTables
    {
        if ($this->extensionTables !== null) {
            return $this->extensionTables;
        }
        $entities = new EntityManagerFactory(DatabaseConfig::fromWordPress(), SiteContext::now())->create();
        $afterCommit = new AfterCommit();
        $transactions = new DoctrineTransactions($entities, $afterCommit);
        $registry = self::createStub(Registry::class);
        $registry->method('transactions')->willReturn(new AddOnTransactions($transactions, $afterCommit));
        $registry->method('secrets')->willReturn(new AddOnSecrets(SiteSignatures::createSecrets()));
        $registry->method('tables')->willReturnCallback(static fn(Tables $tables): AddOnDatabase => new AddOnDatabase(static fn(): Connection => $entities->getConnection(), $transactions, TableNames::of($tables, self::site()->prefix)));
        $tables = new ExtensionTables($registry->tables(new Tables(ExtensionTables::NAME, new OwnPlugin()->file, ExtensionTables::STEPS)), $registry);
        $this->extensionTransactions = $transactions;

        return $this->extensionTables = $tables;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        $this->tables();
        self::assertNotNull($this->extensionTransactions);

        return $this->extensionTransactions->run($work);
    }

    protected function tearDown(): void
    {
        foreach (['packages' => 'slug', 'extension_runs' => 'extension', 'extension_recordings' => 'extension', 'extension_failures' => 'extension', 'extension_kept' => 'extension'] as $table => $column) {
            self::site()->query((string) self::site()->prepare('DELETE FROM %i WHERE %i LIKE %s', $this->tables()->database()->table($table), $column, self::site()->esc_like('contract_1314_') . '%'));
        }
        parent::tearDown();
    }

    private static function site(): \wpdb
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        self::assertInstanceOf(\wpdb::class, $wpdb);

        return $wpdb;
    }
}
