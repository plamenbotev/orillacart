<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** The enabled extensions: those that run, and those that could not start though the shop must not sell without them. */
final readonly class RunningPackages
{
    /**
     * @param list<LoadedPackage> $loaded
     * @param list<string>        $missed the ids of the ones with a say in what may be ordered (OrderGuards) that could not start
     */
    public function __construct(public array $loaded, public array $missed) {}
}
