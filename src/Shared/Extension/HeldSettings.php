<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Extension;

use OrillaCart\Extension\Marketing\MailingList;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\SettingsHolder;
use OrillaCart\Extension\Shipping\ShippingMethod;

/** Whose saved settings are: a provider is given those saved for it, never those another of the same id was given. */
final class HeldSettings
{
    public static function holder(PaymentGateway|ShippingMethod|MailingList $provider): string
    {
        return $provider instanceof SettingsHolder ? $provider->settingsHolder() : '';
    }

    /**
     * @param array<string, string|bool> $saved
     *
     * @return Settings|null of the saved settings those the provider declares; null when they were saved for another
     */
    public static function of(PaymentGateway|ShippingMethod $provider, string $savedFor, array $saved): ?Settings
    {
        if (self::holder($provider) !== $savedFor) {
            return null;
        }
        $declared = [];
        foreach ($provider->settings() as $setting) {
            $declared[$setting->key] = true;
        }

        return new Settings(array_intersect_key($saved, $declared));
    }
}
