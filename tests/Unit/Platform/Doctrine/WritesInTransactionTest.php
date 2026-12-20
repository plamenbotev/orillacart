<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use OrillaCart\Platform\Doctrine\StrictMysqli\WritesInTransaction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1159: about 55 statements written by hand changed the database with nothing to check that they ran in a
 * transaction of the shop's; one outside was kept at once, whatever became of the work around it.
 */
final class WritesInTransactionTest extends TestCase
{
    public function testAWriteOutsideTheShopsTransactionIsOutside(): void
    {
        self::assertTrue(WritesInTransaction::outside(new \stdClass(), 'UPDATE wp_orillacart_jobs SET attempts = attempts + 1 WHERE id = 7'));
        self::assertFalse(WritesInTransaction::outside(new \stdClass(), 'SELECT 1'), 'reads are free');
    }

    public function testATestsOwnStatementIsNotThePluginsToCheck(): void
    {
        // Called from here, tests/: the rows a test makes and cleans up are its own (the plugin's are refused, as
        // WritesInTransactionTest in tests/Integration shows through the plugin's code).
        WritesInTransaction::check(new \stdClass(), 'DELETE FROM wp_orillacart_jobs');
        $this->addToAssertionCount(1);
    }

    public function testAWriteInTheShopsTransactionOnItsHandleIsKept(): void
    {
        $handle = new \stdClass();
        WritesInTransaction::begun($handle);
        WritesInTransaction::begun($handle);
        WritesInTransaction::ended($handle);
        self::assertFalse(WritesInTransaction::outside($handle, 'DELETE FROM wp_orillacart_jobs WHERE id = 7'));
        WritesInTransaction::ended($handle);

        self::assertTrue(WritesInTransaction::outside($handle, 'DELETE FROM wp_orillacart_jobs WHERE id = 7'));
    }

    public function testAnotherHandlesTransactionDoesNotCount(): void
    {
        $theirs = new \stdClass();
        WritesInTransaction::begun($theirs);
        try {
            self::assertTrue(WritesInTransaction::outside(new \stdClass(), 'INSERT INTO wp_orillacart_jobs (type) VALUES (?)'));
        } finally {
            WritesInTransaction::ended($theirs);
        }
    }

    public function testTheSchemaChangesApart(): void
    {
        $handle = new \stdClass();

        $done = WritesInTransaction::apart(static fn(): bool => WritesInTransaction::outside($handle, 'ALTER TABLE wp_orillacart_jobs ADD COLUMN n INT'));

        self::assertFalse($done);
        self::assertTrue(WritesInTransaction::outside($handle, 'ALTER TABLE wp_orillacart_jobs ADD COLUMN n INT'));
    }

    #[DataProvider('statements')]
    public function testWhatChangesNoRowIsKnownAndTheRestIsAWrite(string $sql, bool $changes): void
    {
        self::assertSame($changes, WritesInTransaction::changes($sql));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function statements(): iterable
    {
        yield 'a read' => ['SELECT id FROM t WHERE id = ?', false];
        yield 'a read after space and comments' => ["  /* note */ -- a line\n# another\n select 1", false];
        yield 'a read in brackets' => ['(SELECT 1) UNION (SELECT 2)', false];
        yield 'a locking read' => ['SELECT id FROM t WHERE id = ? FOR UPDATE', false];
        yield 'the session' => ['SET SESSION innodb_lock_wait_timeout = 1', false];
        yield 'a savepoint' => ['SAVEPOINT DOCTRINE_2', false];
        yield 'a rollback to it' => ['ROLLBACK TO SAVEPOINT DOCTRINE_2', false];
        yield 'a release' => ['RELEASE SAVEPOINT ORILLACART_HANDLE_1', false];
        yield 'the tables' => ['SHOW TABLES', false];
        yield 'an insert' => ['INSERT INTO t (a) VALUES (?)', true];
        yield 'an update in lower case' => ['update t set a = 1', true];
        yield 'a delete after a comment' => ['/* SELECT */ DELETE FROM t', true];
        yield 'a replace' => ['REPLACE INTO t VALUES (1)', true];
        yield 'a common table expression' => ['WITH x AS (SELECT 1) UPDATE t JOIN x SET a = 1', true];
        yield 'the schema' => ['CREATE TABLE t (a INT)', true];
        yield 'a truncation' => ['TRUNCATE t', true];
        yield 'what is not a statement' => ['', true];
        yield 'an unknown word' => ['LOAD DATA INFILE x INTO TABLE t', true];
    }
}
