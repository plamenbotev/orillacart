<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Dto;

use OrillaCart\Packages\Domain\Package;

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
