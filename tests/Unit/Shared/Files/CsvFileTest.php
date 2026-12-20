<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Files;

use OrillaCart\Shared\Files\CsvFile;
use PHPUnit\Framework\TestCase;

/** What the export writes, every import reads back as it was typed (PLAN 1207): the formula guard comes off. */
final class CsvFileTest extends TestCase
{
    public function testACellReadsBackAsItWasTyped(): void
    {
        $typed = ['=SUM(A1:A2)', '+1 shop', '-sale-', '@home', '-5', '12.50', "'quoted", 'plain', ''];
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $file = new CsvFile($stream, true);
        $file->start(['a'], ['A']);
        $file->row($typed);
        rewind($stream);
        fgetcsv($stream, null, ',', '"', '');
        $written = fgetcsv($stream, null, ',', '"', '');
        self::assertIsArray($written);
        self::assertSame("'=SUM(A1:A2)", $written[0], 'a formula is written so a spreadsheet does not run it');
        self::assertSame('-5', $written[4], 'a number is written as it is');

        self::assertSame($typed, array_map(static fn(?string $cell): string => CsvFile::read($cell ?? ''), $written));
        self::assertSame('x', CsvFile::read('  x '), 'cells are trimmed');
    }
}
