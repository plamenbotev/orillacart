<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Dto;

use OrillaCartExtensions\Scripting\Application\HostCatalog;

/**
 * How a script's tests run (ScriptTests::run): undone after each or not, against which host, answering for which
 * permissions, and which one is recorded. Made by a named constructor, then told what it adds, so no caller
 * leaves one input out by its place in a long list.
 */
final readonly class TestRun
{
    /**
     * @param (\Closure(\Closure(): TestResult, string): TestResult)|null $isolate  runs one test (by its name) so that
     *                                                                             what it wrote is undone
     * @param (\Closure(HostCatalog): HostCatalog)|null                    $narrow   the host each test runs against, from
     *                                                                             the one with its stand-ins
     * @param list<string>                                                 $declared the permissions the script declares,
     *                                                                             which its stand-ins answer for
     * @param string|null                                                  $debug    the test to record for its debugger
     *                                                                             (design 71), by name
     * @param list<string>                                                 $secrets  values a recording never shows: the
     *                                                                             extension's secret settings
     */
    private function __construct(
        public ?\Closure $isolate,
        public ?\Closure $narrow = null,
        public array $declared = [],
        public ?string $debug = null,
        public array $secrets = [],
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
        return new self($this->isolate, $narrow, $this->declared, $this->debug, $this->secrets);
    }

    /** @param list<string> $declared */
    public function declaring(array $declared): self
    {
        return new self($this->isolate, $this->narrow, $declared, $this->debug, $this->secrets);
    }

    /** @param list<string> $secrets */
    public function recording(?string $debug, array $secrets): self
    {
        return new self($this->isolate, $this->narrow, $this->declared, $debug, $secrets);
    }
}
