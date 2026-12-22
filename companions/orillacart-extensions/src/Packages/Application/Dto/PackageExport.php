<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** An extension as a file: what export gives and import takes. Settings and permissions are not part of it. */
final readonly class PackageExport
{
    /**
     * @param array<string, string>                                    $files        by path
     * @param array<string, array<string, list<string>|string>> $translations its words' translations by word key and locale, the forms as a list (design 57)
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $version = '',
        public array $files = [],
        public string $format = 'orillacart-extension/1',
        public array $translations = [],
    ) {}
}
