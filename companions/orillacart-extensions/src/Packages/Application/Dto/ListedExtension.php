<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

use OrillaCartExtensions\Packages\Domain\PackageState;

/**
 * One line of the list of installed extensions (PLAN 1027): enough to load an extension's compiled class and
 * register what it declares without reading its row.
 */
final readonly class ListedExtension
{
    /**
     * @param string $checksum the checksum of the scripts it runs, which names its compiled class (Scripts::checksum)
     */
    public function __construct(
        public string $slug,
        public string $name,
        public PackageState $state,
        public string $checksum,
    ) {}
}
