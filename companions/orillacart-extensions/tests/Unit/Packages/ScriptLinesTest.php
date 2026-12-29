<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCartExtensions\Packages\Application\Debugging;
use OrillaCartExtensions\Packages\Application\Dto\ScriptLines;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use PHPUnit\Framework\TestCase;

/** A line of the files joined is told by the file it is in, wherever it is asked. */
final class ScriptLinesTest extends TestCase
{
    /** The second ends in a line break, so has an empty third line; the third is empty. */
    private const array SCRIPTS = ['main.ocs' => "one\ntwo", 'prices.ocs' => "one\ntwo\n", 'empty.ocs' => '', 'last.ocs' => 'one'];

    public function testEveryLineIsToldByItsFile(): void
    {
        $joined = explode("\n", implode("\n", self::SCRIPTS));
        $lines = new ScriptLines(self::SCRIPTS);

        self::assertSame(
            ['main.ocs:1 one', 'main.ocs:2 two', 'prices.ocs:1 one', 'prices.ocs:2 two', 'prices.ocs:3 ', 'empty.ocs:1 ', 'last.ocs:1 one'],
            array_map(static function (int $at, string $text) use ($lines): string {
                $place = $lines->at($at + 1);

                return "{$place['file']}:{$place['line']} {$text}";
            }, array_keys($joined), $joined),
        );
    }

    public function testALineNotKnownIsInNoFile(): void
    {
        self::assertSame(['file' => '', 'line' => 0], new ScriptLines(self::SCRIPTS)->at(0));
        self::assertSame(['file' => '', 'line' => 4], new ScriptLines([])->at(4));
    }

    public function testTheCheckAndTheDebuggerPointToTheSamePlace(): void
    {
        foreach (range(0, 8) as $line) {
            $found = PackageService::locate(self::SCRIPTS, [new Finding($line, 5, 'Wrong.')])[0];
            $stack = Debugging::stack(self::SCRIPTS, [['fn' => 'price', 'line' => $line]])[0];

            self::assertSame([$found['file'], $found['line']], [$stack['file'], $stack['line']]);
            self::assertSame([5, 'Wrong.'], [$found['column'], $found['message']]);
        }
    }
}
