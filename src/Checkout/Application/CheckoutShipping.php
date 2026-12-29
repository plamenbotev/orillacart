<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shipping\Application\DeliveryDays;
use OrillaCart\Shipping\Application\Dto\DeliveryChoiceView;
use OrillaCart\Shipping\Application\Dto\DeliveryDayView;
use OrillaCart\Shipping\Application\Dto\DeliveryPick;
use OrillaCart\Shipping\Application\Dto\DeliverySlotView;
use OrillaCart\Shipping\Application\Dto\PickupPointView;
use OrillaCart\Shipping\Domain\ShippingRuleViolation;

/**
 * The way to ship at checkout, once the order is priced: the pickup points and the delivery days the summary
 * offers with the one chosen, and the way, the point and the day an order is placed with.
 *
 * @phpstan-import-type Priced from OrderPricing
 */
final readonly class CheckoutShipping
{
    public function __construct(
        private OrderPricing $pricing,
        private DeliveryDays $deliveryDays,
        private Currencies $currencies,
    ) {}

    /**
     * The pickup points and the delivery days the summary offers for the way to ship priced, and those the form
     * shows chosen.
     *
     * @param Priced $priced
     *
     * @return array{pickupPoints: list<PickupPointView>, pickupPoint: ?string, delivery: ?DeliveryChoiceView, deliveryDate: ?string, deliverySlot: ?string}
     */
    public function offered(array $priced, CheckoutDetails $details): array
    {
        $pickupPoints = $this->pricing->pickupPoints($priced, $details->shippingCountry, $details->shippingPostcode, $details->shippingCity);
        $delivery = $priced['needs_shipping'] ? $this->deliveryDays->forOption($priced['chosen']?->id) : null;
        [$date, $slot] = self::deliveryChosen($delivery, $details->deliveryDate, $details->deliverySlot);

        return [
            'pickupPoints' => $pickupPoints,
            'pickupPoint' => \in_array($details->pickupPoint, array_map(static fn(PickupPointView $point): string => $point->id, $pickupPoints), true) ? $details->pickupPoint : null,
            'delivery' => $delivery,
            'deliveryDate' => $date,
            'deliverySlot' => $slot,
        ];
    }

    /**
     * Pricing may use the first rate until one is chosen. If nothing ships to the address, two missing
     * choices do not agree either (PLAN 1225).
     *
     * @param Priced $priced
     */
    public static function matches(array $priced, ?string $shippingOption): bool
    {
        return !$priced['needs_shipping'] || ($priced['chosen'] !== null && $priced['chosen']->id === $shippingOption);
    }

    /**
     * The way to ship an order is placed with, in the order the shopper is told: the way priced must be the one
     * chosen, then the pickup point, then the day and the time of day.
     *
     * @param Priced $priced
     *
     * @return array{pickupPoint: ?PickupPointView, delivery: ?DeliveryPick}
     *
     * @throws CheckoutRuleViolation
     */
    public function required(array $priced, PlaceOrder $command, AddressData $shippingAddress, string $currency): array
    {
        $chosen = $priced['chosen'];
        if (!self::matches($priced, $command->shippingOption)) {
            if ($priced['options'] === [] && $priced['ships_from'] !== null) {
                throw new CheckoutRuleViolation('Delivery to this address needs an order of at least %1$s %2$s.', 'orillacart_shipping_required', values: [Money::of($priced['ships_from'])->format($this->currencies->decimals($currency)), $currency]);
            }
            throw new CheckoutRuleViolation($priced['options'] === [] ? 'The order cannot be shipped to this address.' : 'Choose how to ship the order.', 'orillacart_shipping_required');
        }
        $pickupPoint = $this->pricing->pickupPoint($priced, $shippingAddress->country, $shippingAddress->postcode, $shippingAddress->city, $command->pickupPoint);
        try {
            $delivery = $priced['needs_shipping'] ? $this->deliveryDays->pick($chosen?->id, $command->deliveryDate, $command->deliverySlot) : null;
        } catch (ShippingRuleViolation $e) {
            throw new CheckoutRuleViolation($e->text, $e->errorCode, $e);
        }

        return ['pickupPoint' => $pickupPoint, 'delivery' => $delivery];
    }

    /**
     * The day and time of day the form shows chosen: the customer's when they are offered, otherwise the first
     * day for a choice the customer must make.
     *
     * @return array{?string, ?string}
     */
    private static function deliveryChosen(?DeliveryChoiceView $delivery, ?string $date, ?string $slot): array
    {
        if ($delivery === null) {
            return [null, null];
        }
        $day = array_find($delivery->days, static fn(DeliveryDayView $day): bool => $day->date === $date)
            ?? ($delivery->required ? ($delivery->days[0] ?? null) : null);
        $open = array_values(array_filter($day->slots ?? [], static fn(DeliverySlotView $offered): bool => !$offered->full));
        $chosen = array_find($open, static fn(DeliverySlotView $offered): bool => $offered->id === $slot) ?? ($open[0] ?? null);

        return [$day?->date, $chosen?->id];
    }
}
