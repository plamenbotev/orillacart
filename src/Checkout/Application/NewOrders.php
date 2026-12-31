<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Checkout\Application\Dto\CheckedOrder;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Ordering\Application\Dto\NewOrder;
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Lifecycle\Languages;

/**
 * The order a checked checkout records: its lines, shipping, payment, taxes and currency as they were priced.
 */
final readonly class NewOrders
{
    public function __construct(
        private PricedOrderLines $orderLines,
        private OrderPricing $pricing,
        private PaymentOptions $paymentOptions,
        private Languages $languages,
        private SettingsService $settings,
        private Currencies $currencies,
    ) {}

    /**
     * @param bool        $test      placed by a customer made to try the shop out (design 62)
     * @param string|null $callerKey the key of the guest the order is counted for while it waits for a payment
     * @param bool        $downloadsNow checkout asked the customer to get the downloads at once and lose the right to
     *                                  withdraw from them, and they accepted
     */
    public function of(CheckedOrder $checked, CartOwner $owner, PlaceOrder $command, bool $test, ?string $callerKey, bool $downloadsNow): NewOrder
    {
        $priced = $checked->priced;
        $gateway = $checked->gateway;
        $currency = $checked->currency;
        $delivery = $checked->delivery;

        return new NewOrder(
            $owner->customerId,
            $command->email,
            $checked->billing,
            $checked->shipping,
            $this->orderLines->orderLines($priced),
            $this->pricing->shipping($priced, $checked->pickupPoint),
            (string) $priced['bill']->total(),
            $currency,
            $gateway,
            $gateway === null ? '' : $this->paymentOptions->name($gateway),
            $gateway === null ? '' : $this->paymentOptions->receiptNote($gateway),
            $command->note,
            $checked->answers,
            $priced['bill']->includesTax(),
            $checked->reverse->number,
            $checked->reverse->applies,
            $this->languages->current(),
            $delivery?->date,
            $delivery?->slot,
            $delivery?->key,
            $priced['exemption'],
            $this->pricing->taxProvider($priced),
            $priced['import']->scheme,
            $priced['import']->charges ? $priced['import']->number : null,
            $currency === $this->settings->current()->currency ? null : $this->settings->current()->currency,
            $currency === $this->settings->current()->currency ? null : $this->currencies->rate($currency),
            $command->buyerReference,
            $gateway === null ? null : $this->paymentOptions->shopName($gateway),
            $checked->shopAnswers,
            test: $test,
            callerKey: $callerKey,
            downloadsNow: $downloadsNow,
            importCharges: $priced['import']->dueAtBorder,
        );
    }
}
