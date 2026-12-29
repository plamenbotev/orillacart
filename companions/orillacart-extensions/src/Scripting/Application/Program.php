<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Nodes\Body;

/**
 * A package made ready to run (design 82): its declarations as data, and its functions as the Engine made them,
 * by the names the manifest calls them. Made once a request for a source, and run with a context of each run's own.
 * The declarations are read on every request, of every enabled extension; the functions are made when the first of
 * them is asked for, all together, so a program with one that is none is refused before any of it runs.
 */
final class Program
{
    /** @var array<string, Body>|null */
    private ?array $functions = null;

    /**
     * @param list<array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}> $manifest
     * @param \Closure(): array<string, Body> $make the Engine's: throws \UnexpectedValueException for what is no function of a prepared program
     */
    public function __construct(private readonly array $manifest, private readonly \Closure $make) {}

    /**
     * The program with its functions made: for whoever is about to run it.
     *
     * @throws \UnexpectedValueException when one is not what the Compiler makes
     */
    public function ready(): self
    {
        $this->functions();

        return $this;
    }

    /** @return array<string, Body> */
    private function functions(): array
    {
        return $this->functions ??= ($this->make)();
    }

    /**
     * The declarations as data: for each, kind, words, name, props (specs as `['$spec' => name, …options]`,
     * functions as their names), functions by name, nested declarations, and the handler's name.
     *
     * @return list<array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}>
     */
    public function manifest(): array
    {
        return $this->manifest;
    }

    /**
     * How many arguments a function takes, at least and at most; null when the program has no such function.
     *
     * @return array{int, int}|null
     */
    public function arity(string $function): ?array
    {
        $body = $this->functions()[$function] ?? null;

        return $body === null ? null : [$body->least, $body->most];
    }

    public function function(string $function): Body
    {
        return $this->functions()[$function] ?? throw new \InvalidArgumentException(\sprintf('The program has no function "%s"', $function));
    }
}
