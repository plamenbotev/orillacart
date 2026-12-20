<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\GiftCards\Application\Dto\GiftCardPlan;
use OrillaCart\Payment\Application\Dto\PaymentOptionView;
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Money;

/**
 * How an order is paid at checkout: the gift cards and store credit first, the rest a way to pay. The ways offered
 * where the order is billed, the one the summary prices in, what each adds to the order, and what an order is
 * placed with.
 *
 * @phpstan-import-type Priced from OrderPricing
 */
final readonly class CheckoutPayment
{
    public function __construct(
        private GiftCardPlans $giftCardPlans,
        private PaymentOptions $paymentOptions,
        private OrderFees $fees,
        private Currencies $currencies,
    ) {}

    /**
     * What the cart's gift cards and store credit pay of the order priced so, and why a code cannot.
     *
     * @param Priced $priced
     */
    public function giftCards(CartContents $contents, ?int $customerId, array $priced, string $currency): GiftCardPlan
    {
        return $this->giftCardPlans->plan($contents, $customerId, $priced, $currency);
    }

    /**
     * The ways to pay offered, and the one the summary prices in: the customer's when it is offered, else the first.
     * They depend on where the order is billed, not on what it costs.
     *
     * @return array{methods: list<PaymentOptionView>, gateways: list<string>, chosen: ?string}
     */
    public function offered(?string $billingCountry, string $currency, ?string $wanted): array
    {
        $methods = $this->paymentOptions->available($billingCountry, $currency);
        $gateways = array_map(static fn(PaymentOptionView $method): string => $method->gateway, $methods);

        return ['methods' => $methods, 'gateways' => $gateways, 'chosen' => \in_array($wanted, $gateways, true) ? $wanted : ($gateways[0] ?? null)];
    }

    /**
     * What each way to pay adds to an order of this much, before tax, for the customer choosing.
     *
     * @param list<string> $gateways
     *
     * @return array<string, string> by gateway, those without a fee left out
     */
    public function fees(array $gateways, Money $base, string $currency): array
    {
        $fees = [];
        foreach ($gateways as $gateway) {
            // Fees are the shop's: worked out on what the order is worth in its currency.
            $fee = $this->fees->paymentFee($gateway, $this->currencies->back($base, $currency));
            if ($fee !== null) {
                $fees[$gateway] = (string) $this->currencies->amount($fee, $currency)->rounded($this->currencies->decimals($currency));
            }
        }

        return $fees;
    }

    /**
     * What an order is placed with: its gift cards, each of which must pay, and for what they leave to pay a way
     * offered where it is billed.
     *
     * @param Priced $priced
     *
     * @return array{plan: GiftCardPlan, gateway: ?string} no way to pay when the gift cards pay it all
     *
     * @throws CheckoutRuleViolation for a gift card that cannot pay, then for no way to pay or one not offered
     */
    public function required(CartContents $contents, ?int $customerId, array $priced, string $currency, ?string $payment, string $billingCountry): array
    {
        $plan = $this->giftCards($contents, $customerId, $priced, $currency);
        foreach ($plan->refused as $code => $reason) {
            throw new CheckoutRuleViolation('The gift card %1$s cannot pay: %2$s Remove it to order.', 'orillacart_gift_card_refused', values: [$code, $reason]);
        }
        $gateway = null;
        if (!$priced['bill']->total()->subtract($plan->total())->isZero()) {
            if ($payment === null || !$this->paymentOptions->isAvailable($payment, $billingCountry, $currency)) {
                throw new CheckoutRuleViolation('Choose how to pay.', 'orillacart_payment_required');
            }
            $gateway = $payment;
        }

        return ['plan' => $plan, 'gateway' => $gateway];
    }
}
