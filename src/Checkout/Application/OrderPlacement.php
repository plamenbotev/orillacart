<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\CartChanges;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Checkout\Application\Dto\PlacedOrderView;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Settings\Application\LegalSettingsService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Application\ShopOpening;
use OrillaCart\Shared\Extension\ExtensionFailures;

/**
 * Turns a cart into an order: checked as the shopper saw it (OrderChecks), stock taken and the order recorded
 * together (OrderRecording), then its payment started (OrderPaymentStart).
 */
final readonly class OrderPlacement
{
    public function __construct(
        private SettingsService $settings,
        private ShopOpening $opening,
        private LegalSettingsService $legal,
        private ExtensionFailures $failures,
        private CartChanges $carts,
        private OrderChecks $checks,
        private CheckoutAccounts $accounts,
        private UnpaidOrderLimit $limit,
        private NewOrders $newOrders,
        private OrderRecording $recording,
        private OrderPaymentStart $payment,
    ) {}

    /**
     * @throws CheckoutRuleViolation      for an empty cart, items that cannot be ordered, a missing or unknown
     *                                    shipping rate or payment method, stock that ran out, an address in a
     *                                    country the shop does not sell to, a shop that only shows its catalog,
     *                                    or a price an add-on that fails closed could not set
     * @param string                       $caller  who places it, as the rate limits count callers
     *                                              ("ip:203.0.113.7"): a guest's orders waiting for a transfer
     *                                              are counted by a key of it, up to the shop's setting
     * @param (\Closure(string): bool)|null $mayMail asked, with the email, before a link to confirm it goes:
     *                                              whether one more may be sent, so ordering is no way to flood
     *                                              an address
     *
     * @throws PaymentProviderUnavailable when the payment cannot start; the order is then cancelled
     */
    public function placeOrder(CartOwner $owner, PlaceOrder $command, string $caller = '', ?\Closure $mayMail = null): PlacedOrderView
    {
        return $this->limit->inTurn(fn(): PlacedOrderView => $this->place($owner, $command, $caller, $mayMail));
    }

    /** placeOrder(), in the shopper's turn. */
    private function place(CartOwner $owner, PlaceOrder $command, string $caller, ?\Closure $mayMail): PlacedOrderView
    {
        if ($this->settings->current()->catalogOnly) {
            throw new CheckoutRuleViolation('The shop does not take orders online.', 'orillacart_catalog_only');
        }
        if ($this->opening->closedToVisitor()) {
            throw new CheckoutRuleViolation('The shop opens soon: it takes no orders yet.', 'orillacart_opening_soon');
        }
        $acceptsTerms = $this->legal->asksToAcceptTerms();
        if ($acceptsTerms && !$command->acceptsTerms) {
            throw new CheckoutRuleViolation('Accept the terms of sale to order.', 'orillacart_terms_not_accepted');
        }
        $failed = $this->failures->mark();
        // The order is the customer's: a visitor's cart they logged in with becomes theirs before it is read (the
        // storefront's first page did so, a client of the API alone not). When that joins it with what their
        // account's cart held, the order waits: they order what they read, and they have not read this cart yet.
        $joins = $this->carts->claimJoins($owner);
        $this->carts->claim($owner);
        if ($joins) {
            throw new CheckoutRuleViolation('Your cart now also holds what you had left in it before. Look it over, then order.', 'orillacart_cart_joined');
        }
        $checked = $this->checks->check($owner, $command, $failed);
        $downloads = $this->legal->asksDownloadsNow() ? $checked->downloads() : [];
        // A file that came into the cart after the box was shown is one the customer never agreed about.
        if (array_diff($downloads, $command->downloadsNow) !== []) {
            throw new CheckoutRuleViolation('Tick the box about your downloads to order.', 'orillacart_downloads_not_accepted');
        }
        $registering = $this->accounts->registering($owner, $command);
        $test = $this->accounts->tests($owner);
        $callerKey = $this->limit->room($owner, $command, $checked->gateway, $test, $caller, $mayMail);
        $order = $this->recording->record($checked->contents, fn() => $this->newOrders->of($checked, $owner, $command, $test, $callerKey, $downloads !== []), $checked->priced['discounts'], $checked->plan);

        return $this->payment->start($order, $checked, $command, $this->failures->since($failed), $acceptsTerms, function () use ($owner, $command, $registering, $order, $checked): void {
            $this->accounts->remember($owner, $command, $registering, $order->number, $checked->billing, $checked->shipping);
        });
    }
}
