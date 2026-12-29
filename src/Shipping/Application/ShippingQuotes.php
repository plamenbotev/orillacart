<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application;

use OrillaCart\Extension\Settings;
use OrillaCart\Extension\Shipping\OffersPickupPoints;
use OrillaCart\Extension\Shipping\PickupPoint;
use OrillaCart\Extension\Shipping\PickupQuery;
use OrillaCart\Extension\Shipping\Rate;
use OrillaCart\Extension\Shipping\Shipment;
use OrillaCart\Extension\Shipping\ShipmentItem;
use OrillaCart\Extension\Shipping\ShippingMethod;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shipping\Application\Dto\ParcelItem;
use OrillaCart\Shipping\Application\Dto\PickupPointView;
use OrillaCart\Shipping\Application\Dto\ShippingOptionView;
use OrillaCart\Shipping\Application\Dto\ShippingQuery;
use OrillaCart\Shipping\Domain\Carrier;
use OrillaCart\Shipping\Domain\CarrierRepository;
use OrillaCart\Shipping\Domain\Destination;
use OrillaCart\Shipping\Domain\Measure;
use OrillaCart\Shipping\Domain\Parcel;
use OrillaCart\Shipping\Domain\ShippingClass;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use OrillaCart\Shipping\Domain\ShippingRate;
use Psr\Log\LoggerInterface;

/**
 * Which rates can ship a parcel, priced for it: checkout's view of shipping. Taxes are checkout's to add.
 * A carrier priced by a shipping method gets its services from the method, kept for a few minutes; a method
 * that fails leaves the carrier out for a minute and is logged, so checkout still offers the others.
 */
final readonly class ShippingQuotes
{
    private const int KEEP_SECONDS = 600;
    /** Offices and lockers change rarely. */
    private const int KEEP_POINTS_SECONDS = 3600;
    /** A courier that failed is left out for a minute before it is asked again. */
    private const int FAILED_SECONDS = 60;

    public function __construct(
        private CarrierRepository $carriers,
        private ShippingClassRepository $classes,
        private ShippingMethods $methods,
        private SettingsService $settings,
        private RateCache $cache,
        private LoggerInterface $logger,
        private ShippingTexts $texts,
    ) {}

    /**
     * @return list<ShippingOptionView> active carriers in their order, each carrier's rates in theirs
     */
    public function options(ShippingQuery $query): array
    {
        $destination = self::destination($query);
        $parcel = $this->parcel($query, Money::of($query->subtotal));

        $options = [];
        $carriers = array_values(array_filter($this->carriers->all(), static fn(Carrier $carrier): bool => $carrier->isActive()));
        // In the shopper's language; the order keeps the names it was placed with.
        $words = $this->texts->shown($carriers);
        foreach ($carriers as $carrier) {
            if ($carrier->isPickup()) {
                foreach ($carrier->pickupLocations() as $own) {
                    $location = $words->place($carrier, $own);
                    $options[] = new ShippingOptionView(
                        "pickup:{$carrier->id()}:{$location->id}",
                        $carrier->id(),
                        $words->carrier($carrier),
                        $location->name,
                        (string) $location->fee,
                        $carrier->isMethodTaxable(),
                        $carrier->methodTaxGroupId(),
                        collectAt: new PickupPointView($location->id, $location->name, $location->address, $location->hours),
                        shopCarrier: $carrier->name(),
                        shopName: $own->name,
                        shopCollectAt: new PickupPointView($own->id, $own->name, $own->address, $own->hours),
                    );
                }
                continue;
            }
            if ($carrier->method() !== null) {
                foreach ($query->country === null ? [] : $this->quoted($carrier, $query) as $rate) {
                    $options[] = new ShippingOptionView(
                        "carrier:{$carrier->id()}:{$rate->code}",
                        $carrier->id(),
                        $words->carrier($carrier),
                        $rate->name,
                        (string) Money::of($rate->price),
                        $carrier->isMethodTaxable(),
                        $carrier->methodTaxGroupId(),
                        $rate->toPickupPoint,
                        shopCarrier: $carrier->name(),
                    );
                }
                continue;
            }
            foreach ($carrier->rates() as $rate) {
                if ($rate->accepts($destination, $parcel)) {
                    $options[] = new ShippingOptionView(
                        'rate:' . $rate->id(),
                        $carrier->id(),
                        $words->carrier($carrier),
                        $words->rate($rate),
                        (string) $rate->priceFor($parcel),
                        $rate->details()->taxable,
                        $rate->details()->taxGroupId,
                        shopCarrier: $carrier->name(),
                        shopName: $rate->name(),
                    );
                }
            }
        }

        return $options;
    }

    /**
     * The active carriers that would deliver the parcel there: one of their own rates takes it, or a shipping
     * method prices them (the courier is not asked: its rates are its own). The shop's own pickup delivers nothing.
     *
     * @return list<Carrier> in their order
     */
    public function delivering(ShippingQuery $query): array
    {
        $destination = self::destination($query);
        $parcel = $this->parcel($query, Money::of($query->subtotal));

        return array_values(array_filter($this->carriers->all(), fn(Carrier $carrier): bool => $carrier->isActive() && !$carrier->isPickup() && (
            $carrier->method() !== null
                ? $query->country !== null && $this->usable($carrier) !== null
                : array_filter($carrier->rates(), static fn(ShippingRate $rate): bool => $rate->accepts($destination, $parcel)) !== []
        )));
    }

    /** @return list<int> the active carriers a shipping method prices that checkout can offer: its add-on is on and set up */
    public function couriersInUse(): array
    {
        return array_values(array_map(static fn(Carrier $carrier): int => $carrier->id(), array_filter($this->carriers->all(), fn(Carrier $carrier): bool => $carrier->isActive() && $this->usable($carrier) !== null)));
    }

    /**
     * The least order value at which one of the shop's own rates would ship the parcel there for free, when it
     * is more than the order is worth now: "spend 12 more for free shipping". Null when no free rate would
     * take it, or one takes it already. Rates a shipping method quotes are the courier's, and not looked at.
     */
    public function freeFrom(ShippingQuery $query): ?string
    {
        return $this->leastFrom($query, static fn(ShippingRate $rate): bool => $rate->details()->price->isZero());
    }

    /**
     * When none of the shop's own rates ships the parcel there now, the least order value at which one would:
     * "delivery to this address needs an order of at least 30". Null when one ships it now, or none would at any
     * value. Rates a shipping method quotes are the courier's, and not looked at.
     */
    public function shipsFrom(ShippingQuery $query): ?string
    {
        return $this->leastFrom($query, static fn(ShippingRate $rate): bool => true);
    }

    /**
     * The least order value at which one of the shop's own rates of a kind takes the parcel, when that is more
     * than the order is worth now; null when one takes it already, or none would.
     *
     * @param \Closure(ShippingRate): bool $kind
     */
    private function leastFrom(ShippingQuery $query, \Closure $kind): ?string
    {
        $destination = self::destination($query);
        $subtotal = Money::of($query->subtotal);
        $least = null;
        foreach ($this->carriers->all() as $carrier) {
            if (!$carrier->isActive() || $carrier->method() !== null || $carrier->isPickup()) {
                continue;
            }
            foreach ($carrier->rates() as $rate) {
                if (!$kind($rate)) {
                    continue;
                }
                $from = Money::of((string) $rate->details()->subtotal->min());
                if ($from->compare($subtotal) <= 0) {
                    if ($rate->accepts($destination, $this->parcel($query, $subtotal))) {
                        return null;
                    }
                    continue;
                }
                if (($least === null || $from->compare($least) < 0) && $rate->accepts($destination, $this->parcel($query, $from))) {
                    $least = $from;
                }
            }
        }

        return $least === null ? null : (string) $least;
    }

    private static function destination(ShippingQuery $query): ?Destination
    {
        return $query->country === null ? null : new Destination($query->country, $query->state, $query->postcode);
    }

    private function parcel(ShippingQuery $query, Money $subtotal): Parcel
    {
        $measure = static fn(?string $value): Measure => $value === null || $value === '' ? Measure::zero() : Measure::of($value);
        $known = array_map(static fn(ShippingClass $class): int => $class->id(), $this->classes->all());

        return Parcel::of(array_map(static fn(ParcelItem $item): array => [
            'quantity' => $item->quantity,
            'weight' => $measure($item->weight),
            'length' => $measure($item->length),
            'width' => $measure($item->width),
            'height' => $measure($item->height),
            'class' => $item->shippingClassId !== null && \in_array($item->shippingClassId, $known, true) ? $item->shippingClassId : ShippingClass::NONE,
        ], $query->items), $subtotal);
    }

    /**
     * @return list<Rate> the services the carrier's method quotes, each once
     */
    private function quoted(Carrier $carrier, ShippingQuery $query): array
    {
        if ($carrier->method() === null || $query->country === null) {
            return [];
        }
        $usable = $this->usable($carrier);
        if ($usable === null) {
            $method = $this->methods->find($carrier->method());
            // The shop sees it among its problems: a carrier quietly gone from checkout reads as "cannot be shipped".
            $this->logger->warning($method === null
                ? 'Carrier {carrier} uses the shipping method {method}, whose add-on is not on: checkout leaves the carrier out. Turn the add-on on, or choose another way to price it.'
                : 'Carrier {carrier}: {method} is not set up (its settings are missing or wrong), so checkout leaves the carrier out.', ['carrier' => $carrier->name(), 'method' => $method?->name() ?? $carrier->method()]);

            return [];
        }
        [$method, $settings] = $usable;
        $shop = $this->settings->current();
        $shipment = new Shipment(
            $query->country,
            $query->state,
            $query->postcode,
            array_map(static fn(ParcelItem $item): ShipmentItem => new ShipmentItem($item->quantity, $item->weight, $item->length, $item->width, $item->height), $query->items),
            $query->subtotal,
            $shop->currency,
            $shop->weightUnit,
            $shop->dimensionUnit,
        );
        $key = "carrier:{$carrier->id()}:" . hash('sha256', serialize([$method->id(), $settings->all(), $shipment]));
        $kept = $this->cache->get($key);
        if ($kept !== null) {
            return array_values(array_filter(array_map(self::rate(...), $kept)));
        }

        try {
            $quoted = $method->quote($shipment, $settings);
        } catch (\Throwable $e) {
            $this->logger->warning('{method} could not quote for carrier {carrier}; checkout leaves it out. {message}', ['method' => $method->name(), 'carrier' => $carrier->name(), 'message' => $e->getMessage()]);
            // Not asked again on every keystroke while it is down.
            $this->cache->put($key, [], self::FAILED_SECONDS);

            return [];
        }
        $rates = [];
        foreach ($quoted as $rate) {
            $rates[$rate->code] ??= $rate;
        }
        $rates = array_values($rates);
        $this->cache->put($key, array_map(static fn(Rate $rate): array => ['code' => $rate->code, 'name' => $rate->name, 'price' => $rate->price, 'days' => $rate->deliveryDays, 'pickup' => $rate->toPickupPoint], $rates), self::KEEP_SECONDS);

        return $rates;
    }

    /**
     * The carrier's method with its settings; null when checkout leaves the carrier out: the method's add-on is off,
     * or it is not set up.
     *
     * @return array{ShippingMethod, Settings}|null
     */
    private function usable(Carrier $carrier): ?array
    {
        $method = $carrier->method() === null ? null : $this->methods->find($carrier->method());
        $settings = $method === null ? null : ShippingMethods::settings($method, $carrier);

        return $method === null || $settings === null || !$this->ready($method, $settings, $carrier) ? null : [$method, $settings];
    }

    /** Whether the method can quote with its settings; one that breaks on the question cannot, and the other carriers can. */
    private function ready(ShippingMethod $method, Settings $settings, Carrier $carrier): bool
    {
        try {
            return $method->isReady($settings);
        } catch (\Throwable $e) {
            $this->logger->warning('{method} could not say whether it is ready for carrier {carrier}: {message}', ['method' => $method->name(), 'carrier' => $carrier->name(), 'message' => $e->getMessage(), 'exception' => $e]);

            return false;
        }
    }

    /**
     * The pickup points the option's service delivers to near the address; none for an option that does not
     * deliver to them, or when the courier cannot be asked (logged).
     *
     * @return list<PickupPointView>
     */
    public function pickupPoints(string $option, string $country, ?string $postcode, ?string $city): array
    {
        if (preg_match('/^carrier:(\d+):([a-z0-9_]{1,40})$/D', $option, $parts) !== 1) {
            return [];
        }
        $carrier = $this->carriers->find((int) $parts[1]);
        $method = $carrier?->method() === null ? null : $this->methods->find($carrier->method());
        if ($carrier === null || !$method instanceof OffersPickupPoints) {
            return [];
        }
        $settings = ShippingMethods::settings($method, $carrier);
        if ($settings === null) {
            return [];
        }
        $query = new PickupQuery($parts[2], $country, $postcode, $city);
        $key = "points:{$carrier->id()}:" . hash('sha256', serialize([$method->id(), $settings->all(), $query]));
        $kept = $this->cache->get($key);
        if ($kept !== null) {
            return array_values(array_filter(array_map(self::point(...), $kept)));
        }

        try {
            $points = array_map(static fn(PickupPoint $point): PickupPointView => new PickupPointView($point->id, $point->name, $point->address, $point->hours), $method->pickupPoints($query, $settings));
        } catch (\Throwable $e) {
            $this->logger->warning('{method} could not list pickup points for carrier {carrier}. {message}', ['method' => $method->name(), 'carrier' => $carrier->name(), 'message' => $e->getMessage()]);
            $this->cache->put($key, [], self::FAILED_SECONDS);

            return [];
        }
        $this->cache->put($key, array_map(static fn(PickupPointView $point): array => ['id' => $point->id, 'name' => $point->name, 'address' => $point->address, 'hours' => $point->hours], $points), self::KEEP_POINTS_SECONDS);

        return $points;
    }

    /**
     * @param array<string, string|int|bool|null> $row
     */
    private static function rate(array $row): ?Rate
    {
        ['code' => $code, 'name' => $name, 'price' => $price] = $row + ['code' => null, 'name' => null, 'price' => null];
        if (!\is_string($code) || !\is_string($name) || !\is_string($price)) {
            return null;
        }

        return new Rate($code, $name, $price, \is_int($row['days'] ?? null) ? $row['days'] : null, ($row['pickup'] ?? false) === true);
    }

    /**
     * @param array<string, string|int|bool|null> $row
     */
    private static function point(array $row): ?PickupPointView
    {
        ['id' => $id, 'name' => $name, 'address' => $address] = $row + ['id' => null, 'name' => null, 'address' => null];
        if (!\is_string($id) || !\is_string($name) || !\is_string($address)) {
            return null;
        }

        return new PickupPointView($id, $name, $address, \is_string($row['hours'] ?? null) ? $row['hours'] : '');
    }
}
