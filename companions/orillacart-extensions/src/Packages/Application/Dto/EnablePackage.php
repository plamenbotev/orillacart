<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** The permissions the manager grants when switching the extension on; those it declared must be among them. */
final readonly class EnablePackage
{
    /**
     * @param list<string> $grant
     */
    public function __construct(
        public array $grant = [],
    ) {}
}
