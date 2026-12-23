<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use OrillaCart\Platform\Doctrine\TableOptions;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Tables are made one way on every server: a host's own row format and collation broke the install. */
final class TableOptionsTest extends TestCase
{
    private const string ENDING = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci ENGINE = InnoDB ROW_FORMAT = DYNAMIC';

    #[TestWith(['utf8mb4_unicode_520_ci', 'utf8mb4_unicode_520_ci'])]
    #[TestWith(['utf8mb4_0900_ai_ci', 'utf8mb4_0900_ai_ci'])]
    #[TestWith(['', 'utf8mb4_unicode_520_ci'])]
    #[TestWith(['utf8_general_ci', 'utf8mb4_unicode_520_ci'])]
    #[TestWith(['utf8mb4_bin', 'utf8mb4_unicode_520_ci'])]
    #[TestWith(["utf8mb4_general_ci\n", 'utf8mb4_unicode_520_ci'])]
    public function testTheSitesCollationWhereTheShopsTextsFitInIt(string $site, string $shops): void
    {
        self::assertSame($shops, TableOptions::collation($site));
    }

    #[TestWith(['CREATE TABLE a (id INT NOT NULL) DEFAULT CHARACTER SET utf8mb4'])]
    #[TestWith(['CREATE TABLE a (id INT NOT NULL) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_uca1400_ai_ci` ENGINE = InnoDB COMMENT = \'\' '])]
    public function testATableIsMadeWithTheShopsOptions(string $sql): void
    {
        self::assertSame('CREATE TABLE a (id INT NOT NULL) ' . self::ENDING, TableOptions::in($sql, 'utf8mb4_general_ci'));
    }

    public function testAnyOtherStatementIsAsItWas(): void
    {
        self::assertSame('ALTER TABLE a ADD b INT', TableOptions::in('ALTER TABLE a ADD b INT', 'utf8mb4_general_ci'));
    }

    public function testATableThatWouldTakeTheServersOptionsIsRefused(): void
    {
        $this->expectException(\LogicException::class);
        TableOptions::in('CREATE TABLE a (id INT NOT NULL)', 'utf8mb4_general_ci');
    }
}
