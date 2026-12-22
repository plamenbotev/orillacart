<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\EncodingFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Lexer;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\SyntaxError;
use PHPUnit\Framework\TestCase;

/**
 * A query's keys held while PHP writes it, an object a host call gives, a line break an editor shows where the
 * script has none, a stored map that reads as one of the store's own marks: each is counted, refused or kept as
 * it was.
 */
final class ScriptEdgesTest extends TestCase
{
    public function testAQueryNestsAtMost64Levels(): void
    {
        $nested = ['leaf' => 'x'];
        for ($level = 0; $level < Ops::DEPTH; ++$level) {
            $nested = ['k' => $nested];
        }

        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('nests at most 64 levels');
        EncodingFunctions::query($nested);
    }

    public function testTheKeysAQueryHoldsWhileItIsWrittenAreCounted(): void
    {
        $key = str_repeat('k', 1000);
        $nested = 'x';
        for ($level = 0; $level < 30; ++$level) {
            $nested = [$key => $nested];
        }
        self::assertNotSame('', EncodingFunctions::query([$key => [$key => 'x']], 40_000), 'a shallow one is written');

        $this->expectException(BudgetExceeded::class);
        EncodingFunctions::query($nested, 40_000);
    }

    public function testWhatAnObjectAHostCallGivesKeepsIsTheScripts(): void
    {
        $context = new Context(HostCatalog::of([new HostFunction('big', static fn(Context $c): \ArrayObject => new \ArrayObject([str_repeat('x', 1024 * 1024) . random_int(0, 9)]), 0, 0, '')]), new Budget(bytes: 4 * 1024 * 1024));
        $kept = [];

        $this->expectException(BudgetExceeded::class);
        for ($call = 0; $call < 20; ++$call) {
            $kept[] = $context->call('big', []);
        }
    }

    public function testALineBreakOtherThanALineFeedIsRefused(): void
    {
        self::assertNotSame([], Lexer::tokens("# a note\r\nlet x = 1\r\n"), 'a Windows line end is one');
        self::assertNotSame([], Lexer::tokens("let x = \"\\r\"\n"), 'an escape in a text is one');

        foreach (["# check the signature\rlet ok = true\n", "let x = 1\u{2028}let y = 2\n", "# note\u{2029}let z = 3\n", "let w = \"a\u{0085}b\"\n"] as $source) {
            try {
                Lexer::tokens($source);
                self::fail('read: ' . json_encode($source));
            } catch (SyntaxError $e) {
                self::assertStringContainsString('A line break other than a line feed', $e->getMessage());
            }
        }
    }

    public function testAStoredMapThatReadsAsAMarkComesBackAsItWas(): void
    {
        foreach ([['$money' => '1.00', 'currency' => 'not a currency'], ['$money' => '5'], ['$map' => [1, 2]], ['$esc' => ['a' => 1]], ['inner' => ['$money' => '2.00', 'currency' => 'EUR']]] as $map) {
            self::assertSame($map, Ops::unpack(Ops::pack($map)), (string) json_encode($map));
        }
        $money = Ops::unpack(Ops::pack(Money::of('3.50')));
        self::assertInstanceOf(Money::class, $money, 'money is money again');
        self::assertSame(['$money' => '1.00', 'currency' => 'bad'], Ops::unpack(['$money' => '1.00', 'currency' => 'bad']), 'kept data with no currency is read as kept, not refused');
    }
}
