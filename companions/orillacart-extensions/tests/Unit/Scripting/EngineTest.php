<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Engine;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Domain\Parser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Design 82: the Engine makes a program of the Compiler's plain data into objects of known operations. Data that is
 * not such a program (a stored file edited past its signature, a bug) is refused whole, never run as far as it goes.
 */
final class EngineTest extends TestCase
{
    private const string SOURCE = "fn f(a, b = 2) {\n  let xs = [a, b]|map(fn(x) { return x * 10 })\n  return xs|join(\",\")\n}\n";

    public function testAProgramTheCompilerMadeRuns(): void
    {
        $program = Engine::program(self::prepared());

        self::assertSame([1, 2], $program->arity('fn_f'));
        self::assertNull($program->arity('fn_nothing'));
        self::assertSame('10,20', new CompiledScript($program, self::context())->run('fn_f', 1));
    }

    /**
     * @return iterable<string, array{\Closure(array<mixed>): array<mixed>}>
     */
    public static function notPrograms(): iterable
    {
        yield 'no manifest' => [static fn(array $p): array => ['functions' => $p['functions']]];
        yield 'a function named as PHP' => [static fn(array $p): array => self::replace($p, '"fn_f"', '"system"')];
        yield 'an unknown statement' => [static fn(array $p): array => self::replace($p, '"let"', '"eval"')];
        yield 'an unknown filter' => [static fn(array $p): array => self::replace($p, '"map"', '"exec"')];
        yield 'an unknown operator' => [static fn(array $p): array => self::replace($p, '"*"', '"<=>"')];
        yield 'a variable named as no script can' => [static fn(array $p): array => self::replace($p, '"xs"', '"$xs"')];
        yield 'an object for a value' => [static fn(array $p): array => self::replace($p, '["value",10]', '["value",{"a":1}]')];
        yield 'a line that is text' => [static fn(array $p): array => self::replace($p, '"line":1', '"line":"1"')];
    }

    /**
     * @param \Closure(array<mixed>): array<mixed> $change
     */
    #[DataProvider('notPrograms')]
    public function testWhatIsNotAProgramIsRefused(\Closure $change): void
    {
        $changed = $change(self::prepared());
        self::assertNotSame(self::prepared(), $changed, 'the change found what it changes');

        $this->expectException(\UnexpectedValueException::class);
        Engine::program($changed)->ready();
    }

    public function testWhatAProgramDeclaresIsReadWithoutMakingItsFunctions(): void
    {
        $broken = Engine::program(self::replace(self::prepared(), '"functions":{', '"functions":{"fn_g":"no function",'));

        self::assertSame([], $broken->manifest());
        $this->expectException(\UnexpectedValueException::class);
        new CompiledScript($broken, self::context())->run('fn_f', 1);
    }

    /**
     * @param array<mixed> $program
     *
     * @return array<mixed>
     */
    private static function replace(array $program, string $from, string $to): array
    {
        $json = (string) json_encode($program, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
        $changed = json_decode(str_replace($from, $to, $json), true);

        return \is_array($changed) ? $changed : [];
    }

    /** @return array<mixed> */
    private static function prepared(): array
    {
        $compiled = new Compiler(self::catalog(), null)->compile(Parser::parse(self::SOURCE));
        self::assertNotNull($compiled->program, implode("\n", array_map(strval(...), $compiled->findings)));

        return $compiled->program;
    }

    private static function catalog(): HostCatalog
    {
        return HostCatalog::of(new Builtins()->functions());
    }

    private static function context(): Context
    {
        return new Context(self::catalog(), new Budget(), new Grant('engine', [], []));
    }
}
