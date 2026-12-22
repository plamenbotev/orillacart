<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Dto;

final readonly class WriteFile
{
    public function __construct(
        public string $content = '',
        /** True to make a new file: a path the extension has already is refused (409), its file kept. */
        public bool $new = false,
    ) {}
}
