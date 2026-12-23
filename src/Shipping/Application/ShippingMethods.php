<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application;

use OrillaCart\Extension\Settings;
use OrillaCart\Extension\Shipping\ShippingMethod;
use OrillaCart\Extension\TestsSettings;
use OrillaCart\Shared\Extension\HeldSettings;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Extension\SettingValues;
use OrillaCart\Shipping\Application\Dto\ShippingMethodView;
use OrillaCart\Shipping\Domain\Carrier;
use OrillaCart\Shipping\Domain\ShippingRuleViolation;

/**
 * The shipping methods add-ons registered, which carriers can be priced with.
 */
final readonly class ShippingMethods
{
    public function __construct(private InstalledExtensions $extensions) {}

    /**
     * @return list<ShippingMethodView> as registered
     */
    public function methods(): array
    {
        return array_map(static function (ShippingMethod $method): ShippingMethodView {
            $settings = $method->settings();
            SettingValues::declare($settings);

            return new ShippingMethodView($method->id(), $method->name(), $settings, $method instanceof TestsSettings);
        }, $this->extensions->shippingMethods());
    }

    /** Null when no add-on registers the method, as when it was turned off. */
    public function find(string $id): ?ShippingMethod
    {
        foreach ($this->extensions->shippingMethods() as $method) {
            if ($method->id() === $id) {
                return $method;
            }
        }

        return null;
    }

    /** The settings the carrier keeps for the method; null when it keeps none for it, or for another of its id. */
    public static function settings(ShippingMethod $method, ?Carrier $carrier): ?Settings
    {
        return $carrier?->method() !== $method->id() ? null : HeldSettings::of($method, $carrier->methodSettingsHolder(), $carrier->methodSettings());
    }

    /**
     * @throws ShippingRuleViolation
     */
    public function get(string $id): ShippingMethod
    {
        return $this->find($id) ?? throw new ShippingRuleViolation('There is no shipping method "%s"; is its add-on active?', 'orillacart_unknown_shipping_method', values: [$id]);
    }
}
