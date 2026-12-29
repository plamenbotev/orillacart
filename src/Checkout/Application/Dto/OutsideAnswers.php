<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application\Dto;

use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Extension\Checkout\FeeQuery;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Tax\TaxRequest;
use OrillaCart\Extension\Tax\TaxResult;
use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Shipping\Application\Dto\PickupPointView;
use OrillaCart\Shipping\Application\Dto\ShippingOptionView;
use OrillaCart\Shipping\Application\Dto\ShippingQuery;

/**
 * What services outside the shop answered for an order's price: the couriers' rates and offices, the tax service's
 * taxes, and what add-ons change of the price. Gathered by pricing the order before the transaction that records it, then sealed: priced again in the
 * transaction, the order is priced from these answers only, and nothing leaves the shop while it is open (design
 * 79). A question the first pricing did not ask breaks that contract; it is refused, never sent. The time is
 * asked once too: both pricings price at the moment the first began, so an order priced across midnight, or as a
 * coupon's dates or a sale turn, asks the same questions twice (PLAN 1129).
 */
final class OutsideAnswers
{
    private bool $sealed = false;

    private ?\DateTimeImmutable $moment = null;

    /** @var array<string, list<ShippingOptionView>> */
    private array $options = [];

    /** @var array<string, list<PickupPointView>> */
    private array $points = [];

    /** @var array<string, TaxResult|null> */
    private array $taxes = [];

    /** @var array<string, mixed> */
    private array $addOns = [];

    private function __construct() {}

    /** Answers to gather: each question is asked once, and its answer kept. */
    public static function gathering(): self
    {
        return new self();
    }

    /** No question is asked from now on: the answers gathered are all there are. */
    public function seal(): void
    {
        $this->sealed = true;
    }

    /** Whether they are still being gathered: what the order holds is decided in the transaction, not now. */
    public function isGathering(): bool
    {
        return !$this->sealed;
    }

    /**
     * The moment the order is priced at: the clock's, read by the first pricing and kept for the rest.
     *
     * @param \Closure(): \DateTimeImmutable $now
     */
    public function moment(\Closure $now): \DateTimeImmutable
    {
        if ($this->moment === null) {
            $this->refuseIfSealed('the time');
            $this->moment = $now();
        }

        return $this->moment;
    }

    /**
     * @param \Closure(): list<ShippingOptionView> $ask
     *
     * @return list<ShippingOptionView>
     */
    public function shippingOptions(ShippingQuery $query, \Closure $ask): array
    {
        $key = serialize($query);
        if (!\array_key_exists($key, $this->options)) {
            $this->refuseIfSealed('the ways to ship');
            $this->options[$key] = $ask();
        }

        return $this->options[$key];
    }

    /**
     * @param \Closure(): list<PickupPointView> $ask
     *
     * @return list<PickupPointView>
     */
    public function pickupPoints(string $option, string $country, ?string $postcode, ?string $city, \Closure $ask): array
    {
        $key = serialize([$option, $country, $postcode, $city]);
        if (!\array_key_exists($key, $this->points)) {
            $this->refuseIfSealed('the offices and lockers');
            $this->points[$key] = $ask();
        }

        return $this->points[$key];
    }

    /**
     * @param \Closure(): ?TaxResult $ask
     */
    public function taxes(TaxRequest $request, \Closure $ask): ?TaxResult
    {
        $key = serialize($request);
        if (!\array_key_exists($key, $this->taxes)) {
            $this->refuseIfSealed('the taxes');
            $this->taxes[$key] = $ask();
        }

        return $this->taxes[$key];
    }

    /**
     * What an add-on's order adjuster or order fee answered: it may ask another server.
     *
     * @template T
     *
     * @param \Closure(): T $ask null when it failed, which the shop then heard of once
     *
     * @return T
     */
    public function addOn(string $id, AdjustmentQuery|FeeQuery $query, \Closure $ask): mixed
    {
        $key = serialize([$id, $query]);
        if (!\array_key_exists($key, $this->addOns)) {
            $this->refuseIfSealed('what an add-on changes of the price');
            $this->addOns[$key] = $ask();
        }

        /** @var T */
        return $this->addOns[$key];
    }

    /**
     * @throws CheckoutRuleViolation when a question comes after the answers were sealed
     */
    private function refuseIfSealed(string $what): void
    {
        if (!$this->sealed) {
            return;
        }
        Contract::holds(false, \sprintf('An order priced in a transaction asked a service outside the shop for %s; it is priced from the answers gathered before the transaction.', $what));

        throw new CheckoutRuleViolation('Something the price depends on changed while the order was being priced. Try again.', 'orillacart_cart_changed');
    }
}
