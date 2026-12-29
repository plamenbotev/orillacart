<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\Compiled;
use OrillaCartExtensions\Scripting\Application\Dto\RunSetup;
use OrillaCartExtensions\Scripting\Domain\Parser;
use OrillaCartExtensions\Scripting\Domain\SyntaxError;

/**
 * The language's door: checks a source, prepares its program (design 82), keeps the program in the store under the
 * source's checksum and gives back a script ready to run with a budget and permissions. A program is plain data;
 * the Engine makes it into objects when it first runs. No PHP is made from a script, written or evaluated.
 */
final class Scripts
{
    /** @var array<string, Program> this request's programs, by their store keys */
    private static array $programs = [];

    public function __construct(
        private readonly Compiler $compiler,
        private readonly HostCatalog $catalog,
        private readonly ScriptStore $store,
    ) {}

    /**
     * Parses and compiles; a syntax error is a finding like any other.
     *
     * @param string $scope what the program is for: the extension's slug, or `check/<id>`, `cli`; part of its key
     *                      with the store's site and the source's checksum
     * @param bool   $debug the debug build, which reports its variables to a recording (design 71): a program of its
     *                      own, never the one the shop runs
     */
    public function compile(string $source, string $scope, bool $debug = false): Compiled
    {
        try {
            $program = Parser::parse($source);
        } catch (SyntaxError $e) {
            return new Compiled(null, [new Dto\Finding($e->sourceLine, $e->sourceColumn, preg_replace('/ \(line \d+, column \d+\)$/', '', $e->getMessage()) ?? $e->getMessage())]);
        }

        return $this->compiler->compile($program, $debug);
    }

    /**
     * The program, from this request's, the store's, or compiled and kept, as a script with its own run context.
     *
     * @param RunSetup|null $run what it runs with; the shop's budget and nothing granted when null
     *
     * @throws \InvalidArgumentException when the source does not compile; the message lists the findings
     */
    public function load(string $source, string $scope, ?RunSetup $run = null): CompiledScript
    {
        $run ??= RunSetup::plain();
        $debug = $run->recorder !== null;
        $key = self::key($this->store->site(), self::scoped($scope, $debug), $source);
        try {
            $program = (self::$programs[$key] ?? $this->kept($key))?->ready();
        } catch (\UnexpectedValueException) {
            // Sealed by this site yet no program the Compiler makes: prepared again from the source.
            $program = null;
        }
        if ($program === null) {
            $compiled = $this->compile($source, $scope, $debug);
            if (!$compiled->ok() || $compiled->program === null) {
                throw new \InvalidArgumentException("The script does not compile:\n" . implode("\n", array_map(strval(...), $compiled->findings)));
            }
            $program = self::$programs[$key] = Engine::program($compiled->program);
            $this->store->put($key, $compiled->program);
        }
        $context = new Context($run->catalog ?? $this->catalog, $run->budget, $run->grant, $run->takesPayment);
        if ($run->recorder !== null) {
            $context->record($run->recorder);
        }
        if ($run->spending !== null) {
            $context->whenSpending($run->spending);
        }

        return new CompiledScript($program, $context);
    }

    /**
     * The program of the source with this checksum in a scope, if this request or the store has it: for whoever
     * knows what runs by its checksum and not its source (the list of extensions, PLAN 1027). Null where neither
     * has it, and for what is no checksum.
     */
    public function stored(string $scope, string $checksum): ?Program
    {
        if (preg_match('/^[0-9a-f]{64}$/D', $checksum) !== 1) {
            return null;
        }
        $key = 's' . preg_replace('/[^0-9]/', '', $this->store->site()) . '-' . self::named($scope) . '-' . $checksum;

        return self::$programs[$key] ?? $this->kept($key);
    }

    /** The store's program of a key, kept for the request; null when it has none it vouches for. */
    private function kept(string $key): ?Program
    {
        $prepared = $this->store->load($key);
        if ($prepared === null) {
            return null;
        }
        try {
            return self::$programs[$key] = Engine::program($prepared);
        } catch (\UnexpectedValueException) {
            return null;
        }
    }

    /**
     * A scope as a part of a store's key: its letters and digits, and a mark of the scope as it was given, so
     * "shop-debug" and the debug build of "shop" (or "a/b" and "a-b") are never one program.
     */
    private static function named(string $scope): string
    {
        return preg_replace('/[^A-Za-z0-9]+/', '_', $scope) . '_' . substr(hash('sha256', $scope), 0, 10);
    }

    /** A debug build's scope: its store key is its own. */
    private static function scoped(string $scope, bool $debug): string
    {
        return $debug ? $scope . '/debug' : $scope;
    }

    public function catalog(): HostCatalog
    {
        return $this->catalog;
    }

    /** The store's key of one site's program for one source: `s<site>-<scope>-<checksum>`. */
    public static function key(string $site, string $scope, string $source): string
    {
        return 's' . preg_replace('/[^0-9]/', '', $site) . '-' . self::named($scope) . '-' . self::checksum($source);
    }

    /**
     * The filters and tests the language has, for the reference.
     *
     * @return array{filters: list<string>, tests: list<string>}
     */
    public static function vocabulary(): array
    {
        return ['filters' => \OrillaCartExtensions\Scripting\Domain\Ops::FILTERS, 'tests' => \OrillaCartExtensions\Scripting\Domain\Ops::TESTS];
    }

    /** The whole SHA-256 of the source: the program and the store's key go by it, so two sources never share one. */
    public static function checksum(string $source): string
    {
        return hash('sha256', $source);
    }
}
