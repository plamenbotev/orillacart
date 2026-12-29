<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Tax\Application\Dto\TaxAddress;

/**
 * Where tax and shipping are estimated before the customer enters an address, and the addresses the checkout's
 * summary is priced for.
 */
final readonly class CheckoutEstimates
{
    public function __construct(
        private CustomerService $customers,
        private SettingsService $settings,
    ) {}

    /**
     * Where to estimate tax and shipping for a customer who has not entered an address: their saved address, else
     * the shop's.
     *
     * @return array{country: string, state: ?string, postcode: ?string, city: ?string}|null
     */
    public function estimateAt(CartOwner $owner): ?array
    {
        $address = $owner->customerId === null ? null : $this->customers->savedAddress($owner->customerId);
        if ($address !== null) {
            return ['country' => $address->country, 'state' => $address->state, 'postcode' => $address->postcode, 'city' => $address->city];
        }
        $shop = $this->settings->current();

        return $shop->shopCountry === null || $shop->shopCountry === '' ? null : ['country' => $shop->shopCountry, 'state' => $shop->shopState, 'postcode' => $shop->shopPostcode, 'city' => null];
    }

    /**
     * The addresses the checkout's summary prices for: those the customer entered, or without any, as in the cart,
     * an estimate for their saved address or the shop's. The billing address is the shipping one when none is
     * entered, and in the same country takes its postcode and city when it leaves them out.
     *
     * @return array{details: CheckoutDetails, estimatedFor: ?string, shipping: ?TaxAddress, billing: ?TaxAddress} for an estimate, details of its address and the ways to ship and pay alone, and the country estimated for
     */
    public function addresses(CartOwner $owner, CheckoutDetails $details): array
    {
        $estimatedFor = null;
        if ($details->shippingCountry === null && $details->billingCountry === null) {
            $at = $this->estimateAt($owner);
            if ($at !== null) {
                $estimatedFor = $at['country'];
                $details = new CheckoutDetails($at['country'], $at['state'], $at['country'], $at['state'], $details->shippingOption, $at['postcode'], payment: $details->payment, billingPostcode: $at['postcode'], shippingCity: $at['city'], billingCity: $at['city']);
            }
        }
        $shipping = $details->shippingCountry === null ? null : new TaxAddress($details->shippingCountry, $details->shippingState, $details->shippingPostcode, $details->shippingCity);
        $billing = $details->billingCountry === null ? $shipping : new TaxAddress($details->billingCountry, $details->billingState, $details->billingPostcode ?? ($details->billingCountry === $details->shippingCountry ? $details->shippingPostcode : null), $details->billingCity ?? ($details->billingCountry === $details->shippingCountry ? $details->shippingCity : null));

        return ['details' => $details, 'estimatedFor' => $estimatedFor, 'shipping' => $shipping, 'billing' => $billing];
    }
}
