<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Settings;
use OrillaCart\Extension\SettingsHolder;
use OrillaCart\Extension\Shipping\OffersPickupPoints;
use OrillaCart\Extension\Shipping\PickupPoint;
use OrillaCart\Extension\Shipping\PickupQuery;
use OrillaCart\Extension\Shipping\Rate;
use OrillaCart\Extension\Shipping\Shipment;
use OrillaCart\Extension\Shipping\ShippingMethod;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * A `shipping_method "id" { … }` declaration as the shop's shipping contract. Its functions: `quote(shipment,
 * settings)` (required) answering a list of shipping.rate(), `is_ready(settings)`, `pickup_points(query,
 * settings)`; with `create_shipment` it is a ScriptedCourier that books, labels and tracks.
 */
class ScriptedShippingMethod extends ScriptedProvider implements ShippingMethod, OffersPickupPoints, SettingsHolder
{
    public function name(): string
    {
        return $this->title();
    }

    public function isReady(Settings $settings): bool
    {
        if (!$this->has('is_ready')) {
            return $this->missingSetting($settings) === null;
        }
        try {
            return $this->call('is_ready', [self::values($settings)], Ops::truthy(...));
        } catch (HandlerFailed) {
            return false;
        }
    }

    public function quote(Shipment $shipment, Settings $settings): array
    {
        try {
            return $this->call('quote', [Values::shipment($shipment), self::values($settings)], self::each(Rate::class, 'quote'));
        } catch (HandlerFailed) {
            // Refused: this method does not ship there.
            return [];
        }
    }

    public function pickupPoints(PickupQuery $query, Settings $settings): array
    {
        if (!$this->has('pickup_points')) {
            return [];
        }
        try {
            return $this->call('pickup_points', [Values::pickupQuery($query), self::values($settings)], self::each(PickupPoint::class, 'pickup_points'));
        } catch (HandlerFailed) {
            return [];
        }
    }
}
