<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Extension;

/** Without the extensions companion (design 81) no extension declares fields: the shop's records show none. */
final readonly class NoExtensionFieldValues implements ExtensionFieldValues
{
    public function of(string $owner, int $id): array
    {
        return [];
    }
}
