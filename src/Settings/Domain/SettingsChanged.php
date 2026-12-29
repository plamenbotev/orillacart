<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Domain;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * The shop settings were saved with different values. Announced as the action orillacart_settings_changed.
 */
final readonly class SettingsChanged implements PublicEvent
{
    public function __construct(
        public StoreSettings $previous,
        public StoreSettings $current,
    ) {}

    public function hookName(): string
    {
        return 'settings_changed';
    }

    /**
     * Each with the decimals prices have, which the shop may have left to the currency.
     *
     * @return array{array<string, mixed>, array<string, mixed>} the values now, then those before (StoreSettings::values())
     */
    public function hookArguments(): array
    {
        return array_map(static fn(StoreSettings $settings): array => $settings->values() + ['price_decimals' => $settings->priceDecimals], [$this->current, $this->previous]);
    }
}
