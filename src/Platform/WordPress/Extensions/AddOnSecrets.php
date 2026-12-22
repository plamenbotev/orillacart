<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Security\Secrets;
use OrillaCart\Shared\Security\Secrets as ShopSecrets;

/** Seals the add-ons' values as the shop seals its own (design 84, PLAN 1310). */
final readonly class AddOnSecrets implements Secrets
{
    public function __construct(private ShopSecrets $secrets) {}

    public function seal(#[\SensitiveParameter] string $plain): string
    {
        return $this->secrets->seal($plain);
    }

    public function open(string $sealed): ?string
    {
        return $this->secrets->open($sealed);
    }
}
