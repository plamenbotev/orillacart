<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\RunSetup;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Application\ScriptSession;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;

/**
 * The shell's OrillaScript lines (design 80): a value worked out is the answer, what a line declares is there for
 * the next, a line that does not compile says why, and every line is a budgeted run.
 */
final class ScriptSessionTest extends TestCase
{
    public function testALineAnswersItsValueAndKeepsWhatItDeclares(): void
    {
        $session = $this->session();

        self::assertSame(3, $session->run('1 + 2'));
        self::assertNull($session->run('let x = 5'));
        self::assertNull($session->run('let items = [1, 2, 3]'));
        self::assertSame([5, 10, 15], Ops::plain($session->run('items|map(fn(i) { return i * x })')));
        self::assertNull($session->run('x = x + 1'));
        self::assertSame('Hi 6', $session->run('"Hi #{x}"'));
        self::assertNull($session->run('fn twice(n) { return n * 2 }'));
        self::assertSame(12, $session->run('twice(x)'));
        self::assertSame('19.8000', Ops::plain($session->run('money("9.90") * 2')));
        self::assertSame(['x', 'items'], array_keys($session->variables()));

        $session->reset();
        self::assertSame([], $session->variables());
    }

    public function testALineThatDoesNotCompileSaysWhyAndChangesNothing(): void
    {
        $session = $this->session();
        $session->run('let x = 1');

        foreach (['nope(1)' => 'Unknown name "nope"', 'let = 3' => 'Expected a name', 'y = 2' => '"y" is not declared'] as $line => $why) {
            try {
                $session->run($line);
                self::fail($line . ' ran');
            } catch (ScriptError $e) {
                self::assertStringContainsString($why, $e->getMessage(), $line);
                self::assertStringNotContainsString('line 2', $e->getMessage(), 'no line of the wrapper it runs in');
            }
        }
        self::assertSame(['x' => 1], $session->variables());
    }

    public function testEachLineIsABudgetedRunWithTheExtensionsFunctions(): void
    {
        $session = $this->session("fn greet(name) { return \"Hello, \" ~ name }\n", new Budget(steps: 1000));

        self::assertSame('Hello, Ana', $session->run('greet("Ana")'));
        self::assertContains('greet', $session->names(), 'completion offers the extension\'s functions');
        self::assertContains('map', $session->names(), 'and the filters');

        $this->expectException(BudgetExceeded::class);
        $session->run('let i = 0' . "\n" . 'while true { i = i + 1 }');
    }

    private function session(string $files = '', Budget $budget = new Budget()): ScriptSession
    {
        $catalog = HostCatalog::of(new Builtins()->functions());

        return new ScriptSession(new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), RunSetup::granted(new Grant('shell'), $budget), 'shell', $files);
    }
}
