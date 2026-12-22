<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

use OrillaCartExtensions\Packages\Domain\Package;

/** A new extension: its id, a name, and its files, or none to start empty. */
final readonly class InstallPackage
{
    public const int LONGEST_NAME = Package::MAX_NAME_LENGTH;

    /**
     * @param array<string, string> $files by path
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $files = [],
    ) {}
}
