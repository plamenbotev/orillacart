<?php

declare(strict_types=1);

namespace OrillaCart\Extension;

/** Settings as a screen may show them (SettingRules::shown()). Since version 42. */
final readonly class ShownSettings
{
    /**
     * @param array<string, string|bool> $values  by key; a secret is empty
     * @param list<string>               $secrets the keys of the secrets that are saved
     */
    public function __construct(
        public array $values,
        public array $secrets,
    ) {}
}
