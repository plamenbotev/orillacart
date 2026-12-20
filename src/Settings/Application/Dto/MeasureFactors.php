<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Application\Dto;

use OrillaCart\Extension\Shipping\Units;
use OrillaCart\Settings\Domain\SettingsChanged;

/**
 * What the shop's measures are multiplied by when it changes its weight or size unit (PLAN 1212): worked out once
 * here, for every part that keeps measures in the shop's units (the products and variations, the carriers'
 * ranges), so they go on meaning what they did.
 */
final readonly class MeasureFactors
{
    private function __construct(
        public float $weight,
        public float $length,
    ) {}

    /** The factors of a change of the settings; null when neither unit changed. */
    public static function of(SettingsChanged $event): ?self
    {
        $weight = Units::weightFactor($event->previous->weightUnit->value, $event->current->weightUnit->value);
        $length = Units::lengthFactor($event->previous->dimensionUnit->value, $event->current->dimensionUnit->value);

        return $weight === 1.0 && $length === 1.0 ? null : new self($weight, $length);
    }
}
