<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Domain\GuestsAtUnpaidLimit;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Lifecycle\Languages;

/**
 * How many orders waiting for a payment made outside the shop (a transfer) one shopper may have at once, counted
 * and placed in the shopper's turn.
 */
final readonly class UnpaidOrderLimit
{
    public function __construct(
        private SettingsService $settings,
        private PaymentOptions $paymentOptions,
        private OrderService $orders,
        private CallerKeys $callers,
        private EmailConfirmations $emailConfirmations,
        private ShopperLocks $shopperLocks,
        private Languages $languages,
    ) {}

    /**
     * The work of placing an order, the shopper's turns it takes (room()) let go of after it, whatever happened.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function inTurn(\Closure $work): mixed
    {
        try {
            return $work();
        } finally {
            $this->shopperLocks->releaseAll();
        }
    }

    /**
     * Orders waiting for a transfer keep their stock: one shopper holds no more than a few at once, so a limited
     * run is not bought up by orders never paid. Counted by account, or for a guest by where they order from
     * (the order keeps a key of it while it waits), never by an email as typed, which anyone can type to lock
     * its owner out. Only orders that were placed and still wait count: one paid or cancelled makes room, a try
     * that was refused takes none. An order paid online now, or on delivery, holds nothing unpaid, and is never
     * refused. The words tell nothing of anyone's orders.
     *
     * @param string                        $caller  who places it, as the rate limits count callers
     *                                               ("ip:203.0.113.7")
     * @param (\Closure(string): bool)|null $mayMail asked, with the email, before a link to confirm it goes
     *
     * @return string|null the key the order keeps of the guest it is counted for, while it waits
     *
     * @throws CheckoutRuleViolation when the shopper has as many waiting as the shop allows
     */
    public function room(CartOwner $owner, PlaceOrder $command, ?string $gateway, bool $test, string $caller, ?\Closure $mayMail): ?string
    {
        $most = $this->settings->current()->unpaidOrdersEach;
        $offline = $gateway !== null && \in_array($gateway, $this->paymentOptions->paidOffline(), true);
        $callerKey = $offline && !$test && $owner->customerId === null && $caller !== '' ? $this->callers->of($caller) : null;
        $tooMany = static fn(): CheckoutRuleViolation => new CheckoutRuleViolation('Too many orders wait for a payment like this one. Choose another way to pay, or pay for the orders that wait first.', 'orillacart_too_many_unpaid_orders');
        // Counted and placed in the shopper's turn: two orders sent at once do not both see room (PLAN 1008).
        if ($most !== null && $offline && !$test && $owner->customerId !== null) {
            $this->turn('customer:' . $owner->customerId);
        }
        if ($most !== null && $callerKey !== null) {
            $this->turn('caller:' . $callerKey);
        }
        if ($most !== null && $offline && !$test && $owner->customerId !== null && $this->orders->countUnpaidOnHold($owner->customerId, $this->paymentOptions->paidOffline()) >= $most) {
            throw $tooMany();
        }
        if ($most !== null && $callerKey !== null && $this->orders->countUnpaidOnHoldOfCaller($callerKey, $this->paymentOptions->paidOffline()) >= $most) {
            // The place is full, which people who share an address (an office, a campus) fill between them. A
            // guest who shows the mailbox is theirs, by the link sent to it and followed on whatever device reads
            // the mail, is counted by that mailbox instead: the order keeps a key of it in place of the address's.
            if ($this->settings->current()->guestsAtUnpaidLimit !== GuestsAtUnpaidLimit::ConfirmEmail->value) {
                throw $tooMany();
            }
            if (!$this->emailConfirmations->confirmed($command->email, $owner->token)) {
                if ($owner->token === null || ($mayMail !== null && !$mayMail($command->email))) {
                    throw $tooMany();
                }
                $this->emailConfirmations->send($command->email, $owner->token, $this->languages->current());

                throw new CheckoutRuleViolation('Too many orders wait for a payment like this one. To order this way, confirm your email: we sent a link to %s. Follow it, on any device, then place the order again here; or choose another way to pay.', 'orillacart_confirm_email', values: [$command->email]);
            }
            $callerKey = $this->callers->of(EmailConfirmations::shopper($command->email));
            $this->turn('caller:' . $callerKey);
            if ($this->orders->countUnpaidOnHoldOfCaller($callerKey, $this->paymentOptions->paidOffline()) >= $most) {
                throw $tooMany();
            }
        }

        return $callerKey;
    }

    /** @throws CheckoutRuleViolation when another of the shopper's orders keeps its turn too long */
    private function turn(string $who): void
    {
        if (!$this->shopperLocks->hold($who)) {
            throw new CheckoutRuleViolation('Another of your orders is being placed right now. Wait a moment, then place this one again.', 'orillacart_order_in_progress');
        }
    }
}
