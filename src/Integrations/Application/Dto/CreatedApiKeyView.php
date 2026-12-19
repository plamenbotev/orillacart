<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** A new key, with the key itself: shown this once, never again. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class CreatedApiKeyView
{
    public function __construct(
        #[\SensitiveParameter]
        public string $key,
        public ApiKeyView $apiKey,
    ) {}
}
