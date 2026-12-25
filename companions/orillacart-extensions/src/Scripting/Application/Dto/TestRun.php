<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Dto;

use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\HostCatalog;

/**
 * How a script's tests run (ScriptTests::run): undone after each or not, against which host, and which one is recorded. Made by a named constructor, then told what it adds, so no caller
 * leaves one input out by its place in a long list.
 */
final readonly class TestRun
{
    /**
     * @param (\Closure(\Closure(): TestResult, string): TestResult)|null $isolate  runs one test (by its name) so that
     *                                                                             what it wrote is undone
     * @param (\Closure(HostCatalog): HostCatalog)|null                    $narrow   the host each test runs against, from
     *                                                                             the one with its stand-ins
     * @param string|null                                                  $debug    the test to record for its debugger
     *                                                                             (design 71), by name
     * @param list<string>                                                 $secrets  values a recording never shows: the
     *                                                                             extension's secret settings
     * @param array<string, Example>                                        $examples the situations a test may name
     * @param (\Closure(CompiledScript, string, string, array<array-key, mixed>, ?int): array{html: string, data: mixed})|null $draws draws a view, by
     *                                                                             its kind, its name, what it is given and the
     *                                                                             product shown; null where no views are
     */
    private function __construct(
        public ?\Closure $isolate,
        public ?\Closure $narrow = null,
        public ?string $debug = null,
        public array $secrets = [],
        public array $examples = [],
        public ?\Closure $draws = null,
    ) {}

    /** Each test as it is, nothing undone after it: a script whose host keeps nothing (a test's own fakes). */
    public static function plain(): self
    {
        return new self(null);
    }

    /** @param callable(\Closure(): TestResult, string): TestResult $isolate runs one test so what it wrote is undone */
    public static function isolated(callable $isolate): self
    {
        return new self($isolate(...));
    }

    /** @param (\Closure(HostCatalog): HostCatalog)|null $narrow */
    public function narrowedBy(?\Closure $narrow): self
    {
        return new self($this->isolate, $narrow, $this->debug, $this->secrets, $this->examples, $this->draws);
    }

    /** @param list<string> $secrets */
    public function recording(?string $debug, array $secrets): self
    {
        return new self($this->isolate, $this->narrow, $debug, $secrets, $this->examples, $this->draws);
    }

    /** @param array<string, Example> $examples by name */
    public function with(array $examples): self
    {
        return new self($this->isolate, $this->narrow, $this->debug, $this->secrets, $examples, $this->draws);
    }

    /** @param \Closure(CompiledScript, string, string, array<array-key, mixed>, ?int): array{html: string, data: mixed} $draws */
    public function drawing(\Closure $draws): self
    {
        return new self($this->isolate, $this->narrow, $this->debug, $this->secrets, $this->examples, $draws);
    }
}
