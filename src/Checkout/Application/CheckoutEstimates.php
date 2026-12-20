<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Settings\Application\SettingsService;

/**
 * Where tax and shipping are estimated before the customer enters an address.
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
}
