<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Extension;

use OrillaCart\Extension\Data\Tables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** PLAN 1302: what an add-on may give as the steps of its own tables. */
final class TablesTest extends TestCase
{
    public function testEachKindOfStepIsTakenAndItsTablesAreKnown(): void
    {
        $tables = new Tables('bookings', 'acme.php', [
            1 => "\n    CREATE TABLE {appointments} (\n        id INT AUTO_INCREMENT PRIMARY KEY,\n        at DATETIME NOT NULL\n    )",
            2 => 'CREATE TABLE IF NOT EXISTS {rooms}(id INT PRIMARY KEY)',
            3 => 'ALTER TABLE {appointments} ADD room INT NULL',
            4 => 'CREATE UNIQUE INDEX at_room ON {appointments} (at, room)',
            5 => 'INSERT INTO {rooms}(id) VALUES (1), (2)',
            6 => 'UPDATE {appointments} SET room = 1 WHERE room IS NULL',
            7 => 'DELETE FROM {rooms}',
            8 => 'drop table {rooms}',
        ]);

        self::assertSame(['appointments', 'rooms'], $tables->names());
    }

    /** @param array<int, string> $steps */
    #[DataProvider('refused')]
    public function testAnythingElseIsRefused(string $name, array $steps): void
    {
        $this->expectException(\LogicException::class);
        new Tables($name, 'acme.php', $steps);
    }

    /** @return iterable<string, array{string, array<int, string>}> */
    public static function refused(): iterable
    {
        $good = [1 => 'CREATE TABLE {a} (id INT)'];
        yield 'a name with an underscore, which could meet another add-on\'s table' => ['acme_bookings', $good];
        yield 'a name with a line after it' => ["acme\n", $good];
        yield 'no steps' => ['acme', []];
        yield 'steps from zero' => ['acme', [$good[1]]];
        yield 'a number left out' => ['acme', [1 => $good[1], 3 => 'DROP TABLE {a}']];
        yield 'a table not in braces' => ['acme', [1 => 'CREATE TABLE wp_orillacart_orders (id INT)']];
        yield 'another table first' => ['acme', [1 => 'DROP TABLE wp_posts']];
        yield 'an engine of its own' => ['acme', [1 => 'CREATE TABLE {a} (id INT) ENGINE=MyISAM']];
        yield 'another statement' => ['acme', [1 => 'TRUNCATE {a}']];
        yield 'names too long together' => ['acme', [1 => 'CREATE TABLE {' . str_repeat('a', 28) . '} (id INT)']];
    }
}
