<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/**
 * A manager's yes to an extension: to the files they were shown (Package::filesDigest()), with the permissions they
 * grant, among which those it declared must be.
 */
final readonly class EnablePackage
{
    /**
     * @param list<string> $grant
     */
    public function __construct(
        public string $filesDigest,
        public array $grant = [],
    ) {}
}
