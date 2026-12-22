<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use PHPUnit\Framework\TestCase;

/**
 * Work PHP does in one call, which nothing interrupts, is bounded before it starts or made to ask the run's clock:
 * a pattern that takes the cube of a short text, a search whose cost is the text's length times what it looks
 * for, a replacement by keys of many lengths, a comparison of many long texts, JSON whose names share one hash.
 */
final class OneCallWorkTest extends TestCase
{
    private const string LONG = 'a long text that is not what is looked for';

    protected function tearDown(): void
    {
        Ops::timed(null);
        Ops::watched(null);
    }

    public function testAPatternThatTakesTheCubeOfAShortTextStopsBeforeItOutlastsTheRun(): void
    {
        Ops::timed(static fn(): float => 0.2);
        $at = hrtime(true);
        try {
            Ops::matches(str_repeat('a', 4096), '/(?=(a*)a*+[bc])/');
            self::fail('the pattern ran');
        } catch (BudgetExceeded) {
            self::assertLessThan(1.0, (hrtime(true) - $at) / 1e9, 'stopped by its tries, not after the call');
        }
    }

    public function testASearchThatCouldCompareTooMuchIsRefusedBeforeItStarts(): void
    {
        $text = str_repeat('a', 600_000);
        $sought = str_repeat('a', 1000) . 'b';

        foreach ([
            '"in"' => static fn(): mixed => Ops::in($sought, $text),
            '"split"' => static fn(): mixed => Ops::filter('split', $text, [$sought]),
        ] as $what => $search) {
            try {
                $search();
                self::fail($what . ' searched');
            } catch (BudgetExceeded $e) {
                self::assertStringContainsString($what, $e->getMessage());
            }
        }
        self::assertTrue(Ops::in('needle', str_repeat('hay ', 100_000) . 'needle'), 'an ordinary search is as it was');
    }

    public function testAReplacementByKeysOfManyLengthsIsRefusedBeforeItStarts(): void
    {
        $keys = [];
        for ($length = 2; $length <= 1200; ++$length) {
            $keys['a' . str_repeat('b', $length - 1)] = 'x';
        }

        $this->expectException(BudgetExceeded::class);
        $this->expectExceptionMessage('"replace"');
        Ops::filter('replace', str_repeat('a', 1000), [$keys]);
    }

    public function testComparingManyLongTextsAsksTheRunsClock(): void
    {
        $asked = 0;
        Ops::watched(static function () use (&$asked): void {
            ++$asked;
        });
        $long = str_repeat(self::LONG, 2_000);
        $many = array_fill(0, 200, $long);

        self::assertTrue(Ops::eq($many, $many));
        self::assertGreaterThan(0, $asked);
    }

    public function testJsonWithAnObjectOfTooManyMembersIsRefusedBeforeItIsRead(): void
    {
        $members = static fn(int $count): string => '{' . implode(',', array_map(static fn(int $i): string => '"k' . $i . '":1', range(1, $count))) . '}';

        self::assertCount(Ops::MOST_MEMBERS, Ops::iterable(Ops::fromJson($members(Ops::MOST_MEMBERS))));
        self::assertCount(2, Ops::iterable(Ops::fromJson('[' . $members(9_000) . ',' . $members(9_000) . ']')), 'many members in all, few in each');
        self::assertSame(['a:b' => '{:}'], Ops::plain(Ops::fromJson('{"a:b": "{:}"}')), 'marks inside strings are text');

        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('more than 10000 members');
        Ops::fromJson($members(Ops::MOST_MEMBERS + 1));
    }
}
