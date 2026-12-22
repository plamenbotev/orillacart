<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Nodes\Body;

/**
 * A package made ready to run (design 82): its declarations as data, and its functions as the Engine made them,
 * by the names the manifest calls them. Made once a request for a source, and run with a context of each run's own.
 */
final readonly class Program
{
    /**
     * @param list<array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}> $manifest
     * @param array<string, Body>                                                                                                                                                              $functions
     */
    public function __construct(private array $manifest, private array $functions) {}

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
        return isset($this->functions[$function]) ? [$this->functions[$function]->least, $this->functions[$function]->most] : null;
    }

    public function function(string $function): Body
    {
        return $this->functions[$function] ?? throw new \InvalidArgumentException(\sprintf('The program has no function "%s"', $function));
    }
}
