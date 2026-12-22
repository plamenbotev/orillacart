<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\EncodingFunctions;
use OrillaCartExtensions\Scripting\Application\Host\RegexFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What fuzzing and stress found (PLAN 828–835): every operation answers a value or the script's own error,
 * whatever it is given, and no value, however it is built, outruns the run's time or the server's memory.
 */
final class HardeningTest extends TestCase
{
    /** A list that holds itself twice, sixty times over: 2^60 items in a few kilobytes. */
    private const string ITSELF = "fn f() {\n  let l = [\"x\"]\n  for i in 1..60 {\n    l = [l, l]\n  }\n";

    /** @return iterable<string, array{string, string}> what is done with the list, and how the run is stopped */
    public static function walksOfAListHoldingItself(): iterable
    {
        yield 'compared' => ['return l == l', 'The script ran longer than 0.2 seconds'];
        yield 'its halves compared' => ['return l|first == l|last', 'The script ran longer than 0.2 seconds'];
        yield 'looked for' => ['return l in [l]', 'The script ran longer than 0.2 seconds'];
        yield 'given to a function of the host' => ['return len(values(l))', 'The script ran longer than 0.2 seconds'];
        yield 'told apart' => ['return len(l|unique)', 'The script '];
        yield 'looked up in itself' => ['return len(l|intersect(l))', 'The script '];
        yield 'written as JSON' => ['return len(json.text(l))', 'The script would make more than'];
    }

    #[DataProvider('walksOfAListHoldingItself')]
    public function testAWalkThroughAListHoldingItselfEnds(string $does, string $stopped): void
    {
        $script = self::load(self::ITSELF . "  {$does}\n}", new Budget(seconds: 0.2));
        $started = hrtime(true);
        try {
            $script->run('fn_f');
            self::fail('The run went through 2^60 items.');
        } catch (BudgetExceeded $e) {
            self::assertStringContainsString($stopped, $e->getMessage());
        }
        self::assertLessThan(2.0, (hrtime(true) - $started) / 1e9);
    }

    public function testAQueryOfAListHoldingItselfStopsBeforeTheServersMemoryDoes(): void
    {
        $limit = (string) \ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage(true) + 48 * 1024 * 1024));
        try {
            $this->expectException(BudgetExceeded::class);
            // The query is counted as it is written: stopped at the run's bytes, well before the server's memory.
            $this->expectExceptionMessage('The script would make more than');
            self::load(self::ITSELF . "  return len(url.query(l))\n}", new Budget(seconds: 30.0))->run('fn_f');
        } finally {
            ini_set('memory_limit', $limit);
        }
    }

    public function testWorkOnLargeValuesIsNotBegunWhereTheServerHasTooLittleMemory(): void
    {
        $list = range(1, 200_000);
        Ops::spare($list);
        $limit = (string) \ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage(true) + 12 * 1024 * 1024));
        try {
            Ops::spare([1, 2, 3], 'a short text');
            $this->expectException(BudgetExceeded::class);
            Ops::spare($list);
        } finally {
            ini_set('memory_limit', $limit);
        }
    }

    public function testFindAllHoldsOnlyTheMatchesItGives(): void
    {
        $text = str_repeat('abcdefghij', 60_000);
        $before = memory_get_peak_usage();
        $script = self::load("fn f(text) {\n  return len(regex.find_all(text, \"/./\"))\n}");
        self::assertSame(1000, $script->run('fn_f', $text));
        // Every match of 600 000 letters, held at once, took some 250 MB.
        self::assertLessThan(32 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function testFindAllFindsWhatItDid(): void
    {
        $script = self::load("fn f() {\n  return [regex.find_all(\"baa\", \"/a*/\")|column(\"text\"), regex.find_all(\"a1b22\", \"/(?<n>\\\\d+)|x/\")|map(fn(m) { return [m.text, m.at, m.named.n] }), regex.find_all(\"éé\", \"/é/\")|column(\"at\"), regex.find_all(\"abc\", \"/z/\")]\n}");
        self::assertSame([['', 'aa', ''], [['1', 1, '1'], ['22', 3, '22']], [0, 1], []], $script->run('fn_f'));
    }

    public function testAReplacementThatWouldOutgrowTheRunIsNotMade(): void
    {
        $script = self::load("fn f(text) {\n  return len(regex.replace(text, \"/./\", \"\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\$0\"))\n}");
        $this->expectException(BudgetExceeded::class);
        $this->expectExceptionMessage('The script would make more than');
        $script->run('fn_f', str_repeat('abcdefghij', 90_000));
    }

    public function testAReplacementByAFunctionStopsWhereItOutgrowsTheRun(): void
    {
        $script = self::load("fn f(text) {\n  let long = text|slice(0, 5000)\n  return len(regex.replace(text, \"/./\", fn(found) { return long }))\n}", new Budget(steps: 10_000_000, calls: 10_000_000));
        $this->expectException(BudgetExceeded::class);
        $this->expectExceptionMessage('The script would make more than');
        $script->run('fn_f', str_repeat('abcdefghij', 2_000));
    }

    public function testALongTextIsReversedWithoutAListOfItsLetters(): void
    {
        $text = str_repeat('aé𝄞ß', 100_000);
        $before = memory_get_peak_usage();
        $reversed = Ops::filter('reverse', $text, []);
        self::assertIsString($reversed);
        self::assertSame($text, Ops::filter('reverse', $reversed, []));
        self::assertSame('ß𝄞éa', mb_substr($reversed, 0, 4));
        self::assertLessThan(8 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function testATextSplitIntoLettersCountsWhatTheLettersTake(): void
    {
        $this->expectException(BudgetExceeded::class);
        Ops::filter('split', str_repeat('a', 400_000), ['']);
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> what once broke the host, and the script's error it is */
    public static function scriptErrors(): iterable
    {
        yield 'money and a number past the largest amount' => [static fn(): mixed => Ops::add(PHP_INT_MAX, Money::of('1')), 'The amount is larger than 99999999999.9999.'];
        yield 'money times the smallest whole number' => [static fn(): mixed => Ops::mul(PHP_INT_MIN, Money::of('5')), 'The amount is larger than 99999999999.9999.'];
        yield 'a slice from a number too large' => [static fn(): mixed => Ops::filter('slice', 'abc', [1e300]), '"slice" takes a whole number, and 1.0E+300 is too large to be one'];
        yield 'a range from a number too large' => [static fn(): mixed => Ops::range(1e300, 1), '".." takes a whole number, and 1.0E+300 is too large to be one'];
        yield 'a key too large' => [static fn(): mixed => Ops::key(1e300), 'A key is a string or a whole number, not 1.0E+300'];
    }

    /** @param \Closure(): mixed $work */
    #[DataProvider('scriptErrors')]
    public function testWhatBrokeTheHostIsTheScriptsError(\Closure $work, string $message): void
    {
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage($message);
        $work();
    }

    public function testNumbersAtTheirEdgesAnswer(): void
    {
        self::assertSame('axby', Ops::filter('replace', 'a0b1', [['x', 'y']]));
        self::assertSame('abc', Ops::filter('slice', 'abc', [PHP_INT_MIN]));
        self::assertSame('', Ops::filter('slice', 'abc', [0, PHP_INT_MIN]));
        self::assertNull(Ops::get([1, 2, 3], 1e300));
        self::assertNull(Ops::get('abc', PHP_INT_MIN));
        self::assertNull(Ops::get('abc', -4));
        self::assertSame('a', Ops::get('abc', -3));
        self::assertNull(Ops::get('abc', 3));
        self::assertTrue(Ops::test('even', 1e300, []));
        self::assertTrue(Ops::test('odd', -3, []));
        self::assertFalse(Ops::test('odd', 2.5, []));
        self::assertTrue(Money::of('0')->times(PHP_INT_MIN)->isZero());
    }

    public function testSortRefusesWhatIsNotAFunction(): void
    {
        self::assertSame([1, 2, 3], Ops::filter('sort', [3, 1, 2], []));
        self::assertSame([1, 2, 3], Ops::filter('sort', [3, 1, 2], [null]));
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('"sort" takes a function of two items, and was given a string: sort(fn(a, b) { return a.price - b.price }), or sort_by("price") to sort by a key');
        Ops::filter('sort', [['price' => 2], ['price' => 1]], ['price']);
    }

    public function testAnErrorsMessageIsTextWhateverItNames(): void
    {
        self::assertTrue(mb_check_encoding(new ScriptError("No such thing as a\xC3(b")->getMessage(), 'UTF-8'));
        self::assertTrue(mb_check_encoding(new ScriptFailure(ScriptFailure::ERROR, "a\xC3(b")->getMessage(), 'UTF-8'));
    }

    private static function load(string $source, Budget $budget = new Budget()): CompiledScript
    {
        $catalog = HostCatalog::of([...new Builtins()->functions(), ...new RegexFunctions()->functions(), ...new EncodingFunctions()->functions()]);

        return new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->load($source . "\n", 'hard_' . substr(md5($source), 0, 12), \OrillaCartExtensions\Scripting\Application\Dto\RunSetup::within($budget));
    }
}
