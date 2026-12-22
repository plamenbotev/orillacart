<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\RunSetup;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\RegexFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A pattern that looks ahead over a long run of letters from every place in a text takes the square of the text's
 * length inside one PCRE call, which neither the backtracking ceiling nor the run's clock interrupts: 200 KB of
 * "a" took seconds whatever the budget (PLAN 1086). The run now stops before the call that would outlast it.
 */
final class RegexTimeTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function slowCalls(): iterable
    {
        yield 'text matches' => ['return text matches "/(?=(a*)[bc])/"'];
        yield 'regex.find' => ['return regex.find(text, "/(?=(a*)[bc])/")'];
        yield 'regex.find_all' => ['return len(regex.find_all(text, "/(?=(a*))/"))'];
        yield 'regex.replace' => ['return len(regex.replace(text, "/(?=(a*))/", "$1"))'];
        yield 'regex.replace with a function' => ['return len(regex.replace(text, "/(?=(a*)[bc])/", fn(m) { return "x" }))'];
        yield 'regex.split' => ['return len(regex.split(text, "/(?=(a*)[bc])/"))'];
    }

    #[DataProvider('slowCalls')]
    public function testAPatternThatWouldOutlastTheRunStopsItFirst(string $body): void
    {
        $script = self::load("fn f(text) {\n  {$body}\n}");
        $at = hrtime(true);
        try {
            $script->run('fn_f', str_repeat('a', 200_000));
            self::fail('The pattern ran on to the end.');
        } catch (BudgetExceeded $e) {
            // Stopped before the call that would outlast the run; on a busy machine the run's own clock may stop it
            // just before, which is the same safety. What the old code failed is the time below: it ran for seconds.
            self::assertMatchesRegularExpression('/than the script has left|ran longer than 0\.5 seconds/', $e->getMessage());
        }
        self::assertLessThan(1.0, (hrtime(true) - $at) / 1e9, 'stopped within about the run\'s half second');
    }

    public function testAQuickPatternOnALongTextRunsWhole(): void
    {
        $script = self::load("fn f(text) {\n  return [len(regex.split(text, \"/,/\")), regex.replace(text, \"/b/\", \"c\") == text, text matches \"/z\$/\"]\n}");

        self::assertSame([1000, true, true], $script->run('fn_f', str_repeat('a', 2_000_000) . str_repeat(',a', 999) . 'z'));
    }

    private static function load(string $source): CompiledScript
    {
        $catalog = HostCatalog::of([...new Builtins()->functions(), ...new RegexFunctions()->functions()]);

        return new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->load($source . "\n", 'regex_time_' . substr(md5($source), 0, 12), RunSetup::within(new Budget(seconds: 0.5)));
    }
}
