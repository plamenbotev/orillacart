<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Shipping;

/**
 * The courier answered that it will not book the shipment, so nothing was booked: the message says why, for the
 * shop (an address it does not serve, a parcel too heavy). The shop then lets the shipment's items go, to book
 * again. Any other failure of CreatesShipments::createShipment() (ProviderUnavailable: no answer, a timeout, an
 * error) may have come after the courier booked it, so the shop keeps the shipment as unanswered, its items
 * held, until it checked with the courier. Since version 37.
 */
final class ShipmentRefused extends \RuntimeException {}
