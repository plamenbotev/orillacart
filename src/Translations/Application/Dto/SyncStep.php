<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application\Dto;

/**
 * What one page of the registering or pulling did (TranslationPackages), and where the next one starts: the kind
 * and the cursor after which it goes on; none when every kind is done.
 */
final readonly class SyncStep
{
    public function __construct(
        public int $changed,
        public int $refused,
        public ?string $nextKind = null,
        public int $nextAfter = 0,
    ) {}

    public function done(): bool
    {
        return $this->nextKind === null;
    }
}
