<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress\Extensions;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Platform\WordPress\Extensions\AddOnDatabase;
use OrillaCart\Platform\WordPress\Extensions\TableNames;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use PHPUnit\Framework\TestCase;

/** PLAN 1302: what an add-on may run on its own tables, and how its values reach the database. */
final class AddOnDatabaseTest extends TestCase
{
    /** @var list<array{string, array<mixed>, array<mixed>, int}> each statement, its values, their types, and how deep in transactions */
    private array $ran = [];
    private ImmediateTransactions $transactions;
    private AddOnDatabase $database;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $connection = self::createStub(Connection::class);
        $connection->method('executeStatement')->willReturnCallback(function (string $sql, array $values, array $types): int {
            $this->ran[] = [$sql, $values, $types, $this->transactions->depth];

            return 2;
        });
        $connection->method('fetchAllAssociative')->willReturnCallback(function (string $sql, array $values, array $types): array {
            $this->ran[] = [$sql, $values, $types, $this->transactions->depth];

            return [['id' => 1]];
        });
        $connection->method('lastInsertId')->willReturn(7);
        $this->database = new AddOnDatabase(static fn(): Connection => $connection, $this->transactions, TableNames::of(new Tables('acme', 'acme.php', [1 => 'CREATE TABLE {rooms} (id INT)']), 'wp_3_'));
    }

    public function testTheDatabaseLayerStartsOnlyWhenATableIsAsked(): void
    {
        /** @var \ArrayObject<int, string> $asked */
        $asked = new \ArrayObject();
        $database = new AddOnDatabase(static function () use ($asked): Connection {
            $asked[] = 'started';

            return self::createStub(Connection::class);
        }, $this->transactions, TableNames::of(new Tables('acme', 'acme.php', [1 => 'CREATE TABLE {rooms} (id INT)']), 'wp_'));

        self::assertSame('wp_orillacart_addon_acme_rooms', $database->table('rooms'));
        self::assertCount(0, $asked, 'a request that only registers the tables');
        $database->rows('SELECT * FROM {rooms}');
        self::assertCount(1, $asked);
    }

    public function testTheShopsSchemaToolsKnowAnAddOnsTableByItsName(): void
    {
        self::assertTrue(TableNames::isAddOns('wp_3_orillacart_addon_acme_rooms', 'wp_3_orillacart_'));
        foreach (['wp_3_orillacart_addon_records', 'wp_3_orillacart_addon_fields', 'wp_3_orillacart_orders', 'wp_orillacart_addon_acme_rooms'] as $table) {
            self::assertFalse(TableNames::isAddOns($table, 'wp_3_orillacart_'), $table);
        }
    }

    public function testAWriteRunsInATransactionOfItsOwnOrJoinsTheOneOpen(): void
    {
        self::assertSame(2, $this->database->execute('UPDATE {rooms} SET floor = ?', [3]));
        $this->transactions->run(fn(): int => $this->database->insert('rooms', ['name' => 'Blue', 'floor' => null]));

        self::assertSame([
            ['UPDATE `wp_3_orillacart_addon_acme_rooms` SET floor = ?', [3], [ParameterType::INTEGER], 1],
            ['INSERT INTO `wp_3_orillacart_addon_acme_rooms` (`name`, `floor`) VALUES (?, ?)', ['Blue', null], [ParameterType::STRING, ParameterType::NULL], 1],
        ], $this->ran);
        self::assertSame(2, $this->transactions->outermost);
    }

    public function testValuesAreGivenAsTheDatabaseKeepsThem(): void
    {
        $this->database->rows('SELECT id FROM {rooms} WHERE free = :free AND at > :at AND id IN (:ids)', ['free' => true, 'at' => new \DateTimeImmutable('2026-12-22 10:00', new \DateTimeZone('Europe/Sofia')), 'ids' => [1, 2]]);

        self::assertSame(['free' => 1, 'at' => '2026-12-22 08:00:00', 'ids' => [1, 2]], $this->ran[0][1] ?? null);
        self::assertSame(['free' => ParameterType::INTEGER, 'at' => ParameterType::STRING, 'ids' => ArrayParameterType::INTEGER], $this->ran[0][2] ?? null);
    }

    public function testWhatWouldEndTheShopsTransactionAndTablesNotItsOwnAreRefused(): void
    {
        foreach ([
            fn() => $this->database->execute('ALTER TABLE {rooms} ADD x INT'),
            fn() => $this->database->execute('TRUNCATE {rooms}'),
            fn() => $this->database->execute('COMMIT'),
            fn() => $this->database->execute('SELECT 1'),
            fn() => $this->database->execute('UPDATE {orders} SET total = 0'),
            fn() => $this->database->rows('DELETE FROM {rooms}'),
            fn() => $this->database->insert('orders', ['id' => 1]),
            fn() => $this->database->insert('rooms', ['id`) SELECT' => 1]),
            fn() => $this->database->rows('SELECT 1 WHERE 1 = ?', [new \stdClass()]),
            fn() => $this->database->rows('SELECT 1 WHERE 1 IN (?)', [[1, 'a']]),
        ] as $number => $refused) {
            try {
                $refused();
                self::fail("Number {$number} ran.");
            } catch (\LogicException) {
                self::assertSame([], $this->ran);
            }
        }
    }
}
