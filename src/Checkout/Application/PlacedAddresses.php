<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Tax\Application\Dto\ReverseCharge;
use OrillaCart\Tax\Application\Dto\TaxAddress;
use OrillaCart\Tax\Application\VatNumbers;

/**
 * The addresses an order is placed with: refused where the shop does not sell or an address does not hold, the
 * reverse charge the VAT number earns where it is billed, and what the shop's address checks note of them.
 */
final readonly class PlacedAddresses
{
    public function __construct(
        private AddressRules $rules,
        private VatNumbers $vatNumbers,
        private AddressChecks $checks,
    ) {}

    /**
     * The billing address, then the shipping one (the billing one when the order gives none), then the VAT number.
     *
     * @return array{billing: AddressData, shipping: AddressData, billingTax: TaxAddress, shippingTax: TaxAddress, reverse: ReverseCharge}
     *
     * @throws CheckoutRuleViolation
     */
    public function required(PlaceOrder $command): array
    {
        $billing = $this->rules->require($command->billing, 'billing');
        $shipping = $command->shippingAddress === null ? $billing : $this->rules->require($command->shippingAddress, 'shipping');

        return [
            'billing' => $billing,
            'shipping' => $shipping,
            'billingTax' => new TaxAddress($billing->country, $billing->state, $billing->postcode, $billing->city, $billing->street),
            'shippingTax' => new TaxAddress($shipping->country, $shipping->state, $shipping->postcode, $shipping->city, $shipping->street),
            'reverse' => $this->vatNumbers->reverseCharge($billing->country, $command->vatNumber),
        ];
    }

    /**
     * What the shop hears of the addresses a check would have changed: a note each. Asked before the order is
     * placed: a check the shop cannot do without that fails refuses it for now.
     *
     * @param ?AddressData $shipping the shipping address the order was given, when it ships
     *
     * @return list<string>
     *
     * @throws CheckoutRuleViolation when a check that fails closed failed
     */
    public function checked(AddressData $billing, ?AddressData $shipping): array
    {
        return $this->checks->kept($billing, $shipping);
    }
}
