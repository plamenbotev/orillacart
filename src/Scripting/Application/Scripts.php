<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application;

use OrillaCart\Scripting\Application\Dto\Compiled;
use OrillaCart\Scripting\Application\Dto\RunSetup;
use OrillaCart\Scripting\Domain\Parser;
use OrillaCart\Scripting\Domain\SyntaxError;

/**
 * The language's door: checks a source, compiles it to its class, keeps the class in the store under the source's
 * checksum and gives back an instance ready to run with a budget and permissions. What the compiler made passes
 * the GeneratedCodeGate before it is kept, and the store checks it again before it is loaded.
 */
final readonly class Scripts
{
    public function __construct(
        private Compiler $compiler,
        private HostCatalog $catalog,
        private ScriptStore $store,
    ) {}

    /** The same compiler and host, keeping classes in another store (the shell's, in memory). */
    public function withStore(ScriptStore $store): self
    {
        return new self($this->compiler, $this->catalog, $store);
    }

    /**
     * Parses and compiles; a syntax error is a finding like any other.
     *
     * @param string $scope what the class is for: the extension's slug, or `check/<id>`, `cli`; the store's site and
     *                      the source's checksum are added, so a class is one site's and one source's
     * @param bool   $debug the debug build, which reports its variables to a recording (design 71): a class of its
     *                      own, never the one the shop runs
     */
    public function compile(string $source, string $scope, bool $debug = false): Compiled
    {
        $scope = self::scoped($scope, $debug);
        $suffix = self::named($scope) . '_' . self::checksum($source);
        try {
            $program = Parser::parse($source);
        } catch (SyntaxError $e) {
            return new Compiled($this->namespace() . '\\Script_' . $suffix, null, [new Dto\Finding($e->sourceLine, $e->sourceColumn, preg_replace('/ \(line \d+, column \d+\)$/', '', $e->getMessage()) ?? $e->getMessage())]);
        }

        $compiled = $this->compiler->compile($program, $suffix, $this->namespace(), $debug);
        if ($compiled->source !== null && ($refused = GeneratedCodeGate::refuse($compiled->source, $this->store->site())) !== null) {
            // The compiler made code outside its own grammar: a bug of the compiler's, never run.
            return new Compiled($compiled->className, null, [...$compiled->findings, new Dto\Finding(1, 1, 'The compiled code was refused (' . $refused . '); the script cannot be run until the compiler is fixed')]);
        }

        return $compiled;
    }

    /**
     * The compiled class, loaded from the store or compiled and kept, as an instance with its own run context.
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
        $className = $this->className($scope, $source, $debug);
        if (!class_exists($className, false) && !$this->store->load($key, $className)) {
            $compiled = $this->compile($source, $scope, $debug);
            if (!$compiled->ok() || $compiled->source === null) {
                throw new \InvalidArgumentException("The script does not compile:\n" . implode("\n", array_map(strval(...), $compiled->findings)));
            }
            $this->store->put($key, $className, $compiled->source);
        }
        $context = new Context($run->catalog ?? $this->catalog, $run->budget, $run->grant);
        if ($run->recorder !== null) {
            $context->record($run->recorder);
        }
        if ($run->spending !== null) {
            $context->whenSpending($run->spending);
        }
        $script = new $className($context);
        \assert($script instanceof CompiledScript);

        return $script;
    }

    /** The class a source of a scope compiles to. */
    public function className(string $scope, string $source, bool $debug = false): string
    {
        return $this->namespace() . '\\Script_' . self::named(self::scoped($scope, $debug)) . '_' . self::checksum($source);
    }

    /**
     * The class the source with this checksum compiles to in a scope, defined now if the store has it: for whoever
     * knows what runs by its checksum and not its source (the list of extensions, PLAN 1027). The store checks
     * what it loads as ever; null where it has no such class, and for what is no checksum.
     *
     * @return class-string<CompiledScript>|null
     */
    public function kept(string $scope, string $checksum): ?string
    {
        if (preg_match('/^[0-9a-f]{64}$/', $checksum) !== 1) {
            return null;
        }
        $className = $this->namespace() . '\\Script_' . self::named($scope) . '_' . $checksum;
        $key = 's' . preg_replace('/[^0-9]/', '', $this->store->site()) . '-' . self::named($scope) . '-' . $checksum;
        if (!class_exists($className, false) && !$this->store->load($key, $className)) {
            return null;
        }

        return is_subclass_of($className, CompiledScript::class) ? $className : null;
    }

    /**
     * A scope as a part of a class's name and a store's key: its letters and digits, and a mark of the scope as it
     * was given, so "shop-debug" and the debug build of "shop" (or "a/b" and "a-b") are never one class.
     */
    private static function named(string $scope): string
    {
        return preg_replace('/[^A-Za-z0-9]+/', '_', $scope) . '_' . substr(hash('sha256', $scope), 0, 10);
    }

    /** A debug build's scope: its class and its store key are its own. */
    private static function scoped(string $scope, bool $debug): string
    {
        return $debug ? $scope . '/debug' : $scope;
    }

    public function catalog(): HostCatalog
    {
        return $this->catalog;
    }

    /** The namespace of this site's classes: `OrillaCart\Generated\Scripts\Site<id>`. */
    public function namespace(): string
    {
        return Compiler::NAMESPACE . '\\Site' . preg_replace('/[^0-9]/', '', $this->store->site());
    }

    /** The store's key of one site's class for one source: `s<site>-<scope>-<checksum>`. */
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
        return ['filters' => \OrillaCart\Scripting\Domain\Ops::FILTERS, 'tests' => \OrillaCart\Scripting\Domain\Ops::TESTS];
    }

    /** The whole SHA-256 of the source: the class and the cache key go by it, so two sources never share one. */
    public static function checksum(string $source): string
    {
        return hash('sha256', $source);
    }
}
