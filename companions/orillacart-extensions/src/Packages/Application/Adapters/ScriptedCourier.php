<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\Shipping\BookedShipment;
use OrillaCart\Extension\Shipping\CreatesShipments;
use OrillaCart\Extension\Shipping\Label;
use OrillaCart\Extension\Shipping\ShipmentRefused;
use OrillaCart\Extension\Shipping\ShipmentRequest;
use OrillaCart\Extension\Shipping\Tracking;
use OrillaCart\Extension\Shipping\TracksShipments;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;

/**
 * A scripted shipping method with `create_shipment(request, settings)`: it books shipments, and with `label`,
 * `cancel_shipment` and `track` prints labels, cancels and tracks them. A booking the script answers with
 * `fail refused(…)` is the courier's sure no (ShipmentRefused); any other failure leaves it unknown whether the
 * courier booked it (ProviderUnavailable).
 */
final class ScriptedCourier extends ScriptedShippingMethod implements CreatesShipments, TracksShipments
{
    public function createShipment(ShipmentRequest $request, Settings $settings): BookedShipment
    {
        try {
            return $this->call('create_shipment', [Values::shipmentRequest($request), self::values($settings)], self::one(BookedShipment::class, 'create_shipment'));
        } catch (HandlerFailed $e) {
            // `fail refused(…)`: the courier said no, nothing was booked (PLAN 1138). Anything else, `fail unavailable`
            // or an error, reaches here as ProviderUnavailable: the courier may have booked it.
            throw new ShipmentRefused($e->getMessage(), 0, $e);
        }
    }

    public function label(string $shipmentNumber, Settings $settings): Label
    {
        if (!$this->has('label')) {
            throw new ProviderUnavailable($this->title(), 'This courier prints no labels.');
        }
        try {
            return $this->call('label', [$shipmentNumber, self::values($settings)], self::one(Label::class, 'label'));
        } catch (HandlerFailed $e) {
            throw new ProviderUnavailable($this->title(), $e->getMessage(), $e);
        }
    }

    public function cancelShipment(string $shipmentNumber, Settings $settings): void
    {
        if (!$this->has('cancel_shipment')) {
            throw new ProviderUnavailable($this->title(), 'This courier takes no cancellations.');
        }
        try {
            $this->call('cancel_shipment', [$shipmentNumber, self::values($settings)], self::nothing());
        } catch (HandlerFailed $e) {
            throw new ProviderUnavailable($this->title(), $e->getMessage(), $e);
        }
    }

    public function track(string $shipmentNumber, Settings $settings): Tracking
    {
        if (!$this->has('track')) {
            return new Tracking('booked');
        }
        try {
            return $this->call('track', [$shipmentNumber, self::values($settings)], self::one(Tracking::class, 'track'));
        } catch (HandlerFailed $e) {
            throw new ProviderUnavailable($this->title(), $e->getMessage(), $e);
        }
    }
}
