<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** The console: one top-level function of the extension, with its arguments. */
final readonly class RunFunction
{
    /**
     * @param list<mixed> $arguments
     */
    public function __construct(
        public string $function,
        public array $arguments = [],
        /** Records the run for its debugger (design 71): the answer has its recording. */
        public bool $debug = false,
    ) {}
}
