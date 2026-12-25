<?php

declare(strict_types=1);

namespace OrillaCart\Extension;

/**
 * The settings of payment gateways, shipping methods and mailing lists, which the shop keeps for the add-ons
 * (Registry::savedSettings()). Since version 43.
 */
interface SavedSettings
{
    /**
     * Forgets the settings saved for a holder, keys and passwords included, and switches off the payment methods,
     * carriers and mailing lists they were for: when what it brought is removed, or comes from someone else now.
     *
     * @param string $holder as SettingsHolder says it
     */
    public function forget(string $holder): void;
}
