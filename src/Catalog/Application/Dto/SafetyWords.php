<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

/** A product's warnings, as plain text, and its instruction files, in one language. */
final readonly class SafetyWords
{
    /** The longest warnings of one language. */
    public const int MOST = 10_000;

    /**
     * @param list<array{name: string, url: string}> $files PDF files of the media library
     */
    public function __construct(
        public string $warnings = '',
        public array $files = [],
    ) {}
}
