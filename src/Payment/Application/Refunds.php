<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application;

use OrillaCart\Extension\Payment\ChecksRefunds;
use OrillaCart\Extension\Payment\FindsRefunds;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Payment\PaymentOutcome;
use OrillaCart\Extension\Payment\RefundRefused;
use OrillaCart\Extension\Payment\RefundRequest;
use OrillaCart\Extension\Payment\RefundResult;
use OrillaCart\Extension\Payment\RefundsPayments;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\RefundedView;
use OrillaCart\Ordering\Application\Dto\RefundLine;
use OrillaCart\Ordering\Application\Dto\RefundOrder;
use OrillaCart\Ordering\Application\Dto\TaxLineView;
use OrillaCart\Ordering\Application\OrderRefunds;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderRuleViolation;
use OrillaCart\Payment\Application\Dto\CreditRefund;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\OrderRefundsView;
use OrillaCart\Payment\Application\Dto\RefundView;
use OrillaCart\Payment\Application\Dto\SurplusPaymentView;
use OrillaCart\Payment\Domain\Event\PaymentInQuestion;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentMethodNotFound;
use OrillaCart\Payment\Domain\PaymentMethodRepository;
use OrillaCart\Payment\Domain\PaymentRepository;
use OrillaCart\Payment\Domain\PaymentRuleViolation;
use OrillaCart\Payment\Domain\PaymentStatus;
use OrillaCart\Payment\Domain\PaymentThatPaid;
use OrillaCart\Payment\Domain\Refund;
use OrillaCart\Payment\Domain\RefundMethod;
use OrillaCart\Payment\Domain\RefundRepository;
use OrillaCart\Payment\Domain\RefundStatus;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Gives money back for orders: through the gateway that took the payment when it can (RefundsPayments), or as
 * a record of a refund the shop made outside. The order records the refund only once the money went: a
 * provider's refund is saved as pending first, so one the provider took while the shop timed out is tried again
 * under the same id, never sent twice. Refunds made at the provider's own site arrive as notifications. The order's
 * money is given back from the payment that paid it (PaymentThatPaid); money of a surplus payment that is given back
 * (giveBackSurplus(), or at the provider) leaves the order as it is.
 */
final readonly class Refunds
{
    /**
     * A refund sent this long ago is looked up at its provider before it is sent again (F7): a provider keeps the id
     * it refunds once under for a while only, Stripe a day.
     */
    private const string LOOK_UP_AFTER = 'PT20H';
    /** A refund whose answer never came is asked about by the hourly check once it waited this long. */
    private const string CHECK_AFTER = 'PT15M';

    public function __construct(
        private RefundRepository $refunds,
        private PaymentRepository $payments,
        private PaymentMethodRepository $methods,
        private Gateways $gateways,
        private OrderService $orders,
        private OrderRefunds $orderRefunds,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private Transactions $transactions,
        private StoreCredit $giftCards,
        private EventDispatcherInterface $events,
        private PaymentUrls $urls,
    ) {}

    /**
     * @throws OrderNotFound
     */
    public function forOrder(int $orderId): OrderRefundsView
    {
        $order = $this->orders->order($orderId);
        $payment = $this->refundablePayment($orderId);
        $payments = $this->payments->ofOrder($orderId);
        $surplus = array_values(array_filter($payments, static fn(Payment $payment): bool => PaymentThatPaid::isSurplus($payment, $payments, $order->paidAt !== null, $order->transactionId)));
        $surplusIds = array_map(static fn(Payment $payment): int => $payment->id(), $surplus);

        return new OrderRefundsView(
            $order->refundable,
            $order->currency,
            $order->paidAt !== null && $order->status !== 'refunded',
            $payment === null ? null : $this->name($payment->gateway()),
            array_map(static fn(Refund $refund): RefundView => RefundView::fromRefund($refund, \in_array($refund->paymentId(), $surplusIds, true)), $this->refunds->ofOrder($orderId)),
            array_map(fn(Payment $payment): SurplusPaymentView => new SurplusPaymentView(
                $payment->id(),
                $this->name($payment->gateway()),
                (string) $payment->amount(),
                (string) $this->leftOf($payment),
                $payment->currency(),
                $payment->transactionId() ?? $payment->reference(),
                $this->surplusRefusal($payment) === null,
            ), $surplus),
        );
    }

    /**
     * @param (\Closure(int): void)|null $recorded what goes with the refund, by its id, in the same transaction with the
     *                                           order locked, before the provider is asked: a return marking itself
     *                                           refunding. What it throws undoes the refund.
     * @param Money|null                 $couponsTaken what of the items' worth it keeps back for the coupons they no
     *                                                 longer earn, for a refund of items outside a return
     *                                                 (ItemRefunds, PLAN 1157)
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation         for a refund the order does not allow
     * @throws PaymentRuleViolation       when the provider refused it, or another refund is still pending
     *                                    or when the provider did not answer, and the refund waits to be tried again,
     *                                    or for no amount: the lines it names, and its amount, are as given
     */
    public function refund(int $orderId, MakeRefund $command, ?int $userId, ?\Closure $recorded = null, ?Money $couponsTaken = null): OrderRefundsView
    {
        if ($command->amount === null) {
            // What items are worth is the returns' to say (ItemRefunds): a refund here gives what it is told.
            throw new PaymentRuleViolation('Say how much to refund.', 'orillacart_invalid_refund_amount');
        }
        $amount = Money::of($command->amount);
        // Checked and saved with the order locked: a second click, or a request tried again after a slow answer,
        // finds the first one pending and is refused, rather than both reaching the provider.
        [$refund, $payment, $credit] = $this->orders->whileLocked($orderId, function () use ($orderId, $command, $amount, $userId, $recorded, $couponsTaken): array {
            $order = $this->orders->order($orderId);
            if ($command->storeCredit && $order->test) {
                // Design 62: a test order issues nothing the customer could spend, as it issues no gift card.
                throw new PaymentRuleViolation('Order #%d is a test order: it gives no store credit or gift card. Record the refund as given back outside the shop.', 'orillacart_refund_test_credit', values: [$orderId]);
            }
            $this->orderRefunds->checkRefund($orderId, $command->forOrder());
            $this->refuseWhileOneWaits($orderId);
            $payment = $command->outside || $command->storeCredit ? null : $this->refundablePayment($orderId);
            $gateway = $payment === null ? null : $this->gateways->get($payment->gateway());
            if ($payment !== null && $gateway !== null && PaymentAccount::left($payment, $gateway, $this->settings($gateway))) {
                throw new PaymentRuleViolation('The payment through %s was made in another of its accounts or modes (sandbox or live) than the one set up now: switch back to refund it, or refund it at the provider and record it here as refunded outside the shop.', 'orillacart_refund_other_account', values: [$this->name($payment->gateway())]);
            }
            if ($payment !== null) {
                $left = $this->leftOf($payment);
                if ($amount->compare($left) > 0) {
                    throw new PaymentRuleViolation('The payment through %1$s has %2$s %3$s left to give back; refund the rest outside the shop.', 'orillacart_refund_over_payment', values: [$this->name($payment->gateway()), $left, $payment->currency()]);
                }
            }
            $refund = new Refund(
                $orderId,
                $payment?->id(),
                $payment?->gateway() ?? $order->paymentGateway,
                match (true) {
                    $command->storeCredit => RefundMethod::StoreCredit,
                    $payment === null => RefundMethod::Manual,
                    default => RefundMethod::Provider,
                },
                $amount,
                $order->currency,
                self::quantities($command->forOrder()),
                $command->shipping,
                $command->restock,
                trim($command->reason),
                $userId,
                $this->clock->now(),
            );
            if ($couponsTaken !== null) {
                $refund->keptForCoupons($couponsTaken);
            }
            // Saved before the provider is asked: an answer lost on the way leaves it pending, never forgotten.
            $this->refunds->save($refund);
            $this->named($refund);
            if ($recorded !== null) {
                $recorded($refund->id());
            }
            $credit = null;
            if ($payment === null) {
                $credit = $command->storeCredit
                    ? $this->giftCards->refundAsCredit(CreditRefund::ofOrder($order, $amount, $userId))
                    : null;
                $this->taxed($refund, $this->orderRefunds->refund($orderId, $command->forOrder(), $credit->how ?? 'outside the shop', $userId, credit: $credit?->kind()));
            }

            return [$refund, $payment, $credit];
        });
        if ($payment !== null) {
            $this->send($refund, $payment, $userId);
        } elseif ($credit !== null && !$credit->send()) {
            // A guest's new card goes out once the refund is saved: never a code that a rollback took away. Only its
            // hash is kept, so a card whose email did not go cannot be spent until it gets a new code.
            $this->orders->needsAttention($orderId, \sprintf('The refund was given %s, but the email with its code did not go (the gift card email is off, or the mail failed): give the card a new code on the Gift cards screen to send it.', $credit->how));
        }

        return $this->forOrder($orderId);
    }

    /**
     * Gives back all that is left of a surplus payment (PaymentThatPaid), through the provider that took it: money
     * the order never asked for, such as a payment the customer left open and finished after paying again. Checked
     * and saved with the order locked, as every refund is; the order stays as it is, its history says where the
     * money went, and its refunds show it as a second payment given back (PLAN 1123).
     *
     * @throws PaymentRuleViolation for a payment that paid the order, or one that cannot go back from here
     * @throws OrderNotFound
     */
    public function giveBackSurplus(int $paymentId, ?int $userId): OrderRefundsView
    {
        $found = $this->payments->find($paymentId) ?? throw new PaymentRuleViolation('There is no payment %d.', 'orillacart_payment_not_found', values: [$paymentId]);
        [$refund, $payment] = $this->orders->whileLocked($found->orderId(), function () use ($paymentId, $userId): array {
            $payment = $this->payments->find($paymentId, true) ?? throw new PaymentRuleViolation('There is no payment %d.', 'orillacart_payment_not_found', values: [$paymentId]);
            $why = $this->surplusRefusal($payment);
            if ($why !== null) {
                throw $why;
            }
            $this->refuseWhileOneWaits($payment->orderId());
            $refund = new Refund(
                $payment->orderId(),
                $payment->id(),
                $payment->gateway(),
                RefundMethod::Provider,
                $this->leftOf($payment),
                $payment->currency(),
                [],
                false,
                false,
                'A second payment of the order, given back.',
                $userId,
                $this->clock->now(),
            );
            // Saved before the provider is asked: an answer lost on the way leaves it pending, never forgotten.
            $this->refunds->save($refund);
            $this->named($refund);

            return [$refund, $payment];
        });
        $this->send($refund, $payment, $userId);

        return $this->forOrder($payment->orderId());
    }

    /**
     * Why a payment cannot be given back from here as surplus: it paid the order, its provider cannot refund it or
     * the settings point at another of its accounts, or nothing is left of it. Null when it can.
     */
    private function surplusRefusal(Payment $payment): ?PaymentRuleViolation
    {
        if (!$this->isSurplus($payment)) {
            return new PaymentRuleViolation('This payment paid the order: give its money back with a refund of the order.', 'orillacart_payment_not_surplus');
        }
        try {
            $gateway = $this->gateways->get($payment->gateway());
        } catch (PaymentMethodNotFound) {
            $gateway = null;
        }
        if (!$gateway instanceof RefundsPayments) {
            return new PaymentRuleViolation('%s cannot give money back from the shop: give the second payment back at the provider; the shop records it when the provider tells of it.', 'orillacart_refund_unsupported', values: [$this->name($payment->gateway())]);
        }
        if (PaymentAccount::left($payment, $gateway, $this->settings($gateway))) {
            return new PaymentRuleViolation('The payment through %s was made in another of its accounts or modes (sandbox or live) than the one set up now: switch back to give it back, or give it back at the provider.', 'orillacart_refund_other_account', values: [$this->name($payment->gateway())]);
        }
        if ($this->leftOf($payment)->isZero()) {
            return new PaymentRuleViolation('All of this payment was given back already.', 'orillacart_surplus_given_back');
        }

        return null;
    }

    /**
     * Refuses a refund while another of the order's waits for its provider: sent at once, the two could give back
     * more than is left.
     *
     * @throws PaymentRuleViolation
     */
    private function refuseWhileOneWaits(int $orderId): void
    {
        foreach ($this->refunds->ofOrder($orderId) as $earlier) {
            if ($earlier->status() === RefundStatus::Pending) {
                throw new PaymentRuleViolation('A refund of this order is still waiting for the provider: try it again or give it up first.', 'orillacart_refund_pending');
            }
            if ($earlier->status() === RefundStatus::Accepted) {
                throw new PaymentRuleViolation('The provider is still sending the money of a refund of this order; refund more once it is done.', 'orillacart_refund_pending');
            }
        }
    }

    /** The order a payment is of; null for no such payment. */
    public function orderOfPayment(int $paymentId): ?int
    {
        return $this->payments->find($paymentId)?->orderId();
    }

    /** The order a refund is of; null for no such refund. */
    public function orderOf(int $refundId): ?int
    {
        return $this->refunds->find($refundId)?->orderId();
    }

    /**
     * Asks the provider again about a refund it did not answer, under the same id.
     *
     * @throws PaymentRuleViolation
     */
    public function retry(int $refundId, ?int $userId): OrderRefundsView
    {
        // Checked with the order and the refund locked, as every path that settles a refund takes them: one the
        // provider's notification completed meanwhile is not sent again.
        $refund = $this->pendingLocked($refundId, static fn(Refund $refund): null => null);
        $payment = $refund->paymentId() === null ? null : $this->payments->find($refund->paymentId());
        if ($payment === null) {
            throw new PaymentRuleViolation('The payment this refund is for is gone.', 'orillacart_refund_payment_missing');
        }
        $this->send($refund, $payment, $userId);

        return $this->forOrder($refund->orderId());
    }

    /**
     * Gives up a refund the provider never answered, after the shop checked at the provider that it did not
     * go through. The order is not changed.
     *
     * @throws PaymentRuleViolation
     */
    public function giveUp(int $refundId): OrderRefundsView
    {
        // Failed with the order and the refund locked: never over the provider's answer that it went through.
        $refund = $this->pendingLocked($refundId, function (Refund $refund): void {
            $refund->fail('Given up by the shop: the provider never confirmed it.', $this->clock->now());
            $this->refunds->save($refund);
        });

        return $this->forOrder($refund->orderId());
    }

    /**
     * Money that came for an order which closed unpaid and could not open again, its items sold since: all of it
     * goes back through the provider. The order stays closed; its history, and the customer, are told why.
     *
     * @param string|null $why why the order could not open again (OrderPayments::paidAfterClosing())
     */
    public function giveBackUnclaimed(int $paymentId, ?string $why = null): void
    {
        $payment = $this->payments->find($paymentId);
        if ($payment === null) {
            return;
        }
        $refund = null;
        // Checked and saved with the order locked, as every refund is: the job run twice at once asks once.
        $this->withOrderLocked($payment->orderId(), function () use ($payment, $why, &$refund): void {
            foreach ($this->refunds->ofOrder($payment->orderId()) as $earlier) {
                if ($earlier->paymentId() === $payment->id() && $earlier->status() !== RefundStatus::Failed) {
                    // Asked for already (the job ran twice): a second refund would give the money back twice.
                    return;
                }
            }
            $refund = new Refund(
                $payment->orderId(),
                $payment->id(),
                $payment->gateway(),
                RefundMethod::Provider,
                $payment->amount(),
                $payment->currency(),
                [],
                false,
                false,
                \sprintf('The order was closed when the money came, and could not be opened again: %s.', $why ?? 'its items were no longer in stock, or what it gave back on closing was used since'),
                null,
                $this->clock->now(),
            );
            $this->refunds->save($refund);
            $this->named($refund);
        });
        if (!$refund instanceof Refund) {
            return;
        }
        try {
            // The provider is asked once the refund is saved, outside the transaction.
            $this->send($refund, $payment, null);
        } catch (PaymentRuleViolation $e) {
            // Refused, unanswered (the shop can try it again from the order) or not refundable through the provider.
            $this->logger->error('Payment {payment} came for order {order} after it closed and could not be given back: {message}', ['payment' => $payment->id(), 'order' => $payment->orderId(), 'message' => $e->getMessage()]);
            $this->orders->note($payment->orderId(), \sprintf('%s %s came after the order closed and must be given back: %s', $payment->amount()->toFixed(), $payment->currency(), $e->getMessage()), false);
        }
    }

    /**
     * A refund the provider told of. One the shop sent is recognised by its id, or completes a refund of the
     * same amount still waiting for the provider's answer; any other was made at the provider's own site and is
     * recorded as an amount alone.
     */
    public function notified(Payment $payment, PaymentOutcome $outcome): void
    {
        $refundId = $outcome->refundId ?? '';
        if ($refundId === '') {
            return;
        }
        try {
            // Under the order's lock, as every refund is recorded: a notification sent twice at once waits for its
            // twin, then finds the refund recorded. The refunds' unique (gateway, reference) stands behind it.
            $this->orders->whileLocked($payment->orderId(), function () use ($payment, $outcome, $refundId): void {
                $this->record($payment, $outcome, $refundId);
            });
        } catch (OrderNotFound $e) {
            $this->logger->warning('{gateway} refunded {amount} of order {order}, which the shop could not record: {message}', ['gateway' => $payment->gateway(), 'amount' => $outcome->amount ?? '', 'order' => $payment->orderId(), 'message' => $e->getMessage()]);
        } catch (OrderRuleViolation $e) {
            // Rolled back whole, the refund with it: the shop records what went back by hand.
            $this->logger->warning('{gateway} refunded {amount} of order {order}, which the shop could not record: {message}', ['gateway' => $payment->gateway(), 'amount' => $outcome->amount ?? '', 'order' => $payment->orderId(), 'message' => $e->getMessage()]);
            $this->attention($payment->orderId(), \sprintf('%s refunded %s %s from its own dashboard, which the shop could not record: %s', $this->name($payment->gateway()), $outcome->amount ?? '', $payment->currency(), $e->getMessage()));
        }
    }

    /**
     * @throws OrderNotFound
     */
    private function record(Payment $payment, PaymentOutcome $outcome, string $refundId): void
    {
        // Read locked the first time: completed() locks the refund it finds (PLAN 1169).
        $known = $this->refunds->findByProviderReference($payment->gateway(), $refundId, true);
        if ($known !== null) {
            // One the provider accepted to finish later, now done; any other was recorded before.
            if ($known->status() === RefundStatus::Accepted) {
                $this->completed($known, $refundId, null);
            }

            return;
        }
        // One the shop asked for, whose answer it never heard: known by the id it sent, never by its amount.
        foreach ($this->refunds->ofOrder($payment->orderId(), true) as $refund) {
            if ($refund->isOpen() && $refund->paymentId() === $payment->id() && $outcome->request !== null && $outcome->request === $refund->idempotencyKey()) {
                $this->completed($refund, $refundId, null);

                return;
            }
        }
        if ($outcome->currency !== null && $outcome->currency !== '' && strtoupper($outcome->currency) !== strtoupper($payment->currency())) {
            // An amount in another currency is not the order's money: recorded as it, 16 USD would be 16 EUR.
            $currency = mb_substr(preg_replace('/[^A-Za-z]/', '', $outcome->currency) ?? '', 0, 3);
            $this->logger->warning('{gateway} refunded {amount} {currency} of order {order}, paid in {paid}; record it by hand.', ['gateway' => $payment->gateway(), 'amount' => $outcome->amount ?? '', 'currency' => $currency, 'order' => $payment->orderId(), 'paid' => $payment->currency()]);
            $this->attention($payment->orderId(), \sprintf('%s refunded %s %s from its own dashboard, but the order was paid in %s: check it at the provider, and record what went back as refunded outside the shop.', $this->name($payment->gateway()), mb_substr(preg_replace('/[^0-9.]/', '', $outcome->amount ?? '') ?? '', 0, 20), $currency, $payment->currency()));

            return;
        }
        $amount = preg_match('/^\d{1,11}(\.\d{1,4})?$/D', $outcome->amount ?? '') === 1 ? Money::of($outcome->amount ?? '0') : Money::zero();
        if ($this->isSurplus($payment)) {
            $this->surplusGivenBack($payment, $amount, $refundId);

            return;
        }

        if ($payment->status() !== PaymentStatus::Completed) {
            // Money the shop never saw come: what the order was paid with is another payment's, and stays.
            $this->logger->warning('{gateway} told of a refund of {amount} for payment {payment} of order {order}, which the shop has not seen paid.', ['gateway' => $payment->gateway(), 'amount' => (string) $amount, 'payment' => $payment->id(), 'order' => $payment->orderId()]);
            $this->attention($payment->orderId(), \sprintf('%s told of a refund of %s %s for a payment the shop has not seen paid: check it at the provider.', $this->name($payment->gateway()), (string) $amount, $payment->currency()));

            return;
        }
        $order = $this->orders->order($payment->orderId());
        // No more than the order has left, nor than this payment brought.
        $ofPayment = $this->leftOf($payment);
        $left = Money::of($order->refundable);
        $left = $ofPayment->compare($left) < 0 ? $ofPayment : $left;
        if ($amount->isZero() || $amount->compare($left) > 0) {
            $this->logger->warning('{gateway} refunded {amount} of order {order}, which has {left} left to refund; record it by hand.', ['gateway' => $payment->gateway(), 'amount' => (string) $amount, 'order' => $payment->orderId(), 'left' => (string) $left]);
            $this->attention($payment->orderId(), \sprintf('%s refunded %s %s from its own dashboard, more than the %s left to refund: check it at the provider, and record what went back as refunded outside the shop.', $this->name($payment->gateway()), (string) $amount, $payment->currency(), (string) $left));

            return;
        }
        $refund = new Refund($payment->orderId(), $payment->id(), $payment->gateway(), RefundMethod::External, $amount, $payment->currency(), [], false, false, '', null, $this->clock->now());
        $refund->refer($refundId);
        $command = new RefundOrder((string) $amount, reason: \sprintf('Made at %s.', $this->name($payment->gateway())));
        // A refusal goes up to notified(), rolling back the whole transaction: rolled back to a savepoint, the
        // refund saved here would stay loaded while its row was gone.
        $this->orderRefunds->checkRefund($payment->orderId(), $command);
        $this->refunds->save($refund);
        $this->taxed($refund, $this->orderRefunds->refund($payment->orderId(), $command, \sprintf('through %s (refund %s)', $this->name($payment->gateway()), $refundId), null));
        // Made at the provider, the refund names no items: whether they came back is the shop's to say.
        $order = $this->orders->order($payment->orderId());
        if (array_filter($order->lines, static fn(OrderLineView $line): bool => $line->restockable > 0) !== []) {
            $this->orders->needsAttention($payment->orderId(), \sprintf('%s refunded %s %s of the order from its own dashboard: if items came back, put them back in stock from the order.', $this->name($payment->gateway()), (string) $amount, $payment->currency()));
        }
    }

    /**
     * A refund made at the provider's site of a surplus payment (F3): the money the order never asked for went back,
     * so the order stays as it is, its refunds, status, downloads and credit notes with it. The refund is recorded
     * against the payment, up to what is left of it.
     */
    private function surplusGivenBack(Payment $payment, Money $amount, string $refundId): void
    {
        $left = $this->leftOf($payment);
        if ($amount->isZero() || $amount->compare($left) > 0) {
            $this->logger->warning('{gateway} refunded {amount} of payment {payment} of order {order}, which has {left} left; record it by hand.', ['gateway' => $payment->gateway(), 'amount' => (string) $amount, 'payment' => $payment->id(), 'order' => $payment->orderId(), 'left' => (string) $left]);
            $this->attention($payment->orderId(), \sprintf('%s refunded %s %s of a second payment of the order from its own dashboard, more than the %s left of it: check it at the provider.', $this->name($payment->gateway()), (string) $amount, $payment->currency(), (string) $left));

            return;
        }
        $refund = new Refund($payment->orderId(), $payment->id(), $payment->gateway(), RefundMethod::External, $amount, $payment->currency(), [], false, false, 'A second payment of the order, given back.', null, $this->clock->now());
        $refund->refer($refundId);
        $this->refunds->save($refund);
        $this->surplusNoted($refund, $refundId);
    }

    /** The order's history says a surplus payment's money went back, and that the order is as it was. */
    private function surplusNoted(Refund $refund, string $reference): void
    {
        $this->orders->note($refund->orderId(), \sprintf('%s %s of a second payment of this order went back through %s (refund %s). The order was paid once and stays as it is.', $refund->amount()->toFixed(), $refund->currency(), $this->name((string) $refund->gateway()), $reference), false);
    }

    private function send(Refund $refund, Payment $payment, ?int $userId): void
    {
        $gateway = $this->gateways->get($payment->gateway());
        if (!$gateway instanceof RefundsPayments) {
            throw new PaymentRuleViolation('This payment method cannot give money back; record a refund made outside the shop.', 'orillacart_refund_unsupported');
        }
        $old = $refund->createdAt() <= $this->clock->now()->sub(new \DateInterval(self::LOOK_UP_AFTER));
        if ($old && !$gateway instanceof FindsRefunds) {
            // Its provider may have forgotten the id it refunds once under: sent again, it could refund twice.
            throw new PaymentRuleViolation('This refund was sent to %1$s more than a day ago, and %1$s cannot be asked whether it made it: sent again, it could be paid twice. Look at the payment at %1$s; if the money went back, record it on the order as refunded outside the shop. Then give this refund up.', 'orillacart_refund_too_old', values: [$this->name($payment->gateway())]);
        }
        $order = $this->orders->order($refund->orderId());
        $request = self::request($refund, $payment);
        $settings = $this->settings($gateway);
        try {
            // One sent a day ago is looked up first (F7): what the provider made under its id is recorded, not made again.
            $found = $old && $gateway instanceof FindsRefunds ? $gateway->findRefund($request, $settings) : null;
            $result = $found ?? $gateway->refund($request, $settings);
        } catch (RefundRefused $e) {
            $this->stillPending($refund, function (Refund $refund) use ($e): void {
                $refund->fail($e->getMessage(), $this->clock->now());
            });

            throw new PaymentRuleViolation('%1$s refused the refund: %2$s', 'orillacart_refund_refused', $e, values: [$this->name($payment->gateway()), $e->getMessage()]);
        } catch (ProviderUnavailable $e) {
            $this->stillPending($refund, static fn(Refund $refund) => $refund->unanswered($e->getMessage()));
            $this->logger->warning('Refund {refund} of order {order}: {message}', ['refund' => $refund->id(), 'order' => $order->number, 'message' => $e->getMessage()]);

            throw new PaymentRuleViolation('%s did not answer, so the refund waits. Try it again: it is never sent twice.', 'orillacart_refund_unanswered', $e, values: [$this->name($payment->gateway())]);
        } catch (\Throwable $e) {
            // The gateway broke; whether the money moved is not known. The refund waits with the error, to be
            // tried again under the same id (never refunding twice) or given up.
            $this->stillPending($refund, static fn(Refund $refund) => $refund->unanswered($e->getMessage()));
            $this->logger->error('Refund {refund} of order {order} failed in {gateway}: {message}', ['refund' => $refund->id(), 'order' => $order->number, 'gateway' => $payment->gateway(), 'message' => $e->getMessage(), 'exception' => $e]);

            throw new PaymentRuleViolation('%1$s failed: %2$s The refund waits: try it again, or give it up.', 'orillacart_refund_unanswered', $e, values: [$this->name($payment->gateway()), $e->getMessage()]);
        }
        $this->answered($refund, $result, $userId);
    }

    /** What the provider answered of a refund it made: on its way, or done. */
    private function answered(Refund $refund, RefundResult $result, ?int $userId): void
    {
        if ($result->pending) {
            $this->accepted($refund, $result->reference);

            return;
        }
        $this->completed($refund, $result->reference, $userId);
    }

    /**
     * Gives a refund about to be sent its id with the site's mark, as a payment's carries it (the gateway's
     * notification address, hashed), kept with it: every try sends the same.
     */
    private function named(Refund $refund): void
    {
        if ($refund->method() !== RefundMethod::Provider) {
            return;
        }
        $refund->sentFrom(substr(hash('sha256', $this->urls->notificationUrl((string) $refund->gateway())), 0, 12));
        $this->refunds->save($refund);
    }

    /** The refund as the provider is asked for it, the same each time: its id is what the provider refunds once under. */
    private static function request(Refund $refund, Payment $payment): RefundRequest
    {
        return new RefundRequest(
            $refund->idempotencyKey(),
            $refund->orderId(),
            $payment->reference(),
            $payment->transactionId(),
            $refund->amount()->toFixed(),
            $refund->currency(),
            $refund->reason(),
        );
    }

    private function settings(PaymentGateway $gateway): Settings
    {
        return Gateways::settings($gateway, $this->methods->findByGateway($gateway->id())) ?? new Settings([]);
    }

    /**
     * The provider took the refund and sends the money later: the order learns of it once it is done, so no
     * stock goes back and no email goes out for money that may never move.
     */
    private function accepted(Refund $refund, string $reference): void
    {
        $this->withOrderLocked($refund->orderId(), function () use ($refund, $reference): void {
            $refund = $this->refunds->find($refund->id(), true);
            if ($refund === null || !$refund->accept($reference)) {
                return;
            }
            $this->refunds->save($refund);
            $this->orders->note($refund->orderId(), \sprintf('A refund of %s %s was sent through %s, which sends the money later (refund %s).', $refund->amount()->toFixed(), $refund->currency(), $this->name((string) $refund->gateway()), $reference), false);
        });
    }

    /**
     * Asks the providers how refunds stand that the shop heard nothing final of: those they accepted to finish
     * later, and those whose answer never came (F7), looked up by the shop's id for them. A done one is recorded on
     * its order, one the provider gave up on is failed and its order flagged for the shop; one the provider never
     * got waits for the shop to send it again or give it up. The least recently asked are taken first, and every
     * one taken goes behind the others (F35), so fifty that cannot be asked about never keep the rest waiting.
     *
     * @return int how many were settled
     */
    public function reconcile(int $limit = 50): int
    {
        $now = $this->clock->now();
        $settled = 0;
        foreach ($this->refunds->unsettled($now->sub(new \DateInterval(self::CHECK_AFTER)), $limit) as $refund) {
            // In a transaction of its own, before its provider is asked: none is open while it answers.
            $this->withOrderLocked($refund->orderId(), function () use ($refund, $now): void {
                $locked = $this->refunds->find($refund->id(), true);
                $locked?->checked($now);
                if ($locked !== null) {
                    $this->refunds->save($locked);
                }
            });
            try {
                $result = $this->asked($refund);
            } catch (RefundRefused $e) {
                $this->givenUp($refund, $e->getMessage());
                ++$settled;
                continue;
            } catch (\Throwable $e) {
                $this->logger->warning('Refund {refund} could not be checked at {gateway}: {message}', ['refund' => $refund->id(), 'gateway' => $refund->gateway(), 'message' => $e->getMessage()]);
                continue;
            }
            if ($result !== null && (!$result->pending || $refund->status() === RefundStatus::Pending)) {
                $this->answered($refund, $result, null);
                $settled += $result->pending ? 0 : 1;
            }
        }

        return $settled;
    }

    /**
     * How the provider says a refund stands: one it accepted, by its reference; one whose answer never came, by the
     * shop's id for it. Null when it cannot be asked (its gateway is gone, or cannot tell), or made none.
     *
     * @throws RefundRefused when the provider gave up on it
     */
    private function asked(Refund $refund): ?RefundResult
    {
        try {
            $gateway = $this->gateways->get((string) $refund->gateway());
        } catch (PaymentMethodNotFound) {
            return null;
        }
        $settings = $this->settings($gateway);
        $reference = $refund->providerReference();
        if ($refund->status() === RefundStatus::Accepted) {
            return $gateway instanceof ChecksRefunds && $reference !== null ? $gateway->checkRefund($reference, $settings) : null;
        }
        $payment = $refund->paymentId() === null ? null : $this->payments->find($refund->paymentId());

        return $gateway instanceof FindsRefunds && $payment !== null ? $gateway->findRefund(self::request($refund, $payment), $settings) : null;
    }

    /**
     * The provider gave up on a refund it had accepted: the money did not go back.
     */
    private function givenUp(Refund $refund, string $why): void
    {
        $this->withOrderLocked($refund->orderId(), function () use ($refund, $why): void {
            $refund = $this->refunds->find($refund->id(), true);
            if ($refund === null || !$refund->fail($why, $this->clock->now())) {
                return;
            }
            $this->refunds->save($refund);
            $this->events->dispatch(new PaymentInQuestion($refund->orderId(), (string) $refund->gateway(), \sprintf('The refund of %s %s did not go through: %s', $refund->amount()->toFixed(), $refund->currency(), $why)));
        });
    }

    /**
     * The refund row and the order learn of the money together, in one transaction.
     */
    private function completed(Refund $refund, string $reference, ?int $userId): void
    {
        $this->withOrderLocked($refund->orderId(), function () use ($refund, $reference, $userId): void {
            // Read again under the lock: the provider's notification and its answer may both complete it.
            $refund = $this->refunds->find($refund->id(), true);
            if ($refund === null || !$refund->complete($reference, $this->clock->now())) {
                return;
            }
            $this->refunds->save($refund);
            $command = new RefundOrder(
                $refund->amount()->toFixed(),
                array_map(static fn(int $line, int $quantity): RefundLine => new RefundLine($line, $quantity), array_keys($refund->quantities()), array_values($refund->quantities())),
                $refund->coversShipping(),
                $refund->restocks(),
                $refund->reason(),
            );
            try {
                if ($this->orders->order($refund->orderId())->paidAt === null) {
                    // Money that came after the order closed: it stays closed, and says so.
                    $this->orders->note($refund->orderId(), \sprintf('%s The %s %s were given back in full through %s.', $refund->reason(), $refund->amount()->toFixed(), $refund->currency(), $this->name((string) $refund->gateway())), true);

                    return;
                }
                $payment = $refund->paymentId() === null ? null : $this->payments->find($refund->paymentId());
                if ($payment !== null && $this->isSurplus($payment)) {
                    // Money of a payment the order did not need: the order stays as it is (F3).
                    $this->surplusNoted($refund, $reference);

                    return;
                }
                $this->taxed($refund, $this->orderRefunds->refund($refund->orderId(), $command, \sprintf('through %s (refund %s)', $this->name((string) $refund->gateway()), $reference), $userId));
            } catch (OrderNotFound|OrderRuleViolation $e) {
                // The money went back: the order must learn of it, even if not item by item.
                $this->logger->error('Refund {refund} went through but order {order} could not record it: {message}', ['refund' => $refund->id(), 'order' => $refund->orderId(), 'message' => $e->getMessage()]);
                $this->attention($refund->orderId(), \sprintf('%s %s went back to the customer, but the order could not record it: %s Record it on the order as refunded outside the shop.', $refund->amount()->toFixed(), $refund->currency(), $e->getMessage()));
            }
        });
    }

    /**
     * Runs the work in one transaction with the order's row locked, then the refund's: every path that settles a
     * refund (the shop's own, a retry, the provider's notification, the reconciling job) takes the two in that
     * order, so none waits for the other in a circle. An order deleted since locks only the refund.
     *
     * @param \Closure(): void $work
     */
    private function withOrderLocked(int $orderId, \Closure $work): void
    {
        $started = false;
        try {
            $this->orders->whileLocked($orderId, static function () use ($work, &$started): void {
                $started = true;
                $work();
            });
        } catch (OrderNotFound $e) {
            if ($started) {
                throw $e;
            }
            $this->transactions->run($work);
        }
    }

    /** Money moved and the order could not follow: the shop has to. */
    private function attention(int $orderId, string $why): void
    {
        try {
            $this->orders->needsAttention($orderId, $why);
        } catch (OrderNotFound) {
            // The shop's problems say so.
        }
    }

    /**
     * The refund, read again with its order and itself locked, when it still waits for the provider; the work runs
     * under the same locks.
     *
     * @param \Closure(Refund): mixed $work
     *
     * @throws PaymentRuleViolation for one that does not wait
     */
    private function pendingLocked(int $refundId, \Closure $work): Refund
    {
        $found = $this->refunds->find($refundId);
        $refund = null;
        if ($found !== null) {
            $this->withOrderLocked($found->orderId(), function () use ($refundId, $work, &$refund): void {
                $locked = $this->refunds->find($refundId, true);
                if ($locked !== null && $locked->status() === RefundStatus::Pending) {
                    $refund = $locked;
                    $work($locked);
                }
            });
        }
        if (!$refund instanceof Refund) {
            throw new PaymentRuleViolation('Only a refund waiting for the provider can be tried again or given up.', 'orillacart_refund_not_pending');
        }

        return $refund;
    }

    /**
     * What the provider's answer changes on a refund that still waits for it, read again under the locks: one
     * that the provider's notification settled meanwhile, or the shop gave up, is left as it is.
     *
     * @param \Closure(Refund): mixed $change
     */
    private function stillPending(Refund $sent, \Closure $change): void
    {
        $this->withOrderLocked($sent->orderId(), function () use ($sent, $change): void {
            $refund = $this->refunds->find($sent->id(), true);
            if ($refund === null || $refund->status() !== RefundStatus::Pending) {
                return;
            }
            $change($refund);
            $this->refunds->save($refund);
        });
    }

    /** What a payment has left to give back: its amount, less the refunds through it that went or are on the way. */
    private function leftOf(Payment $payment): Money
    {
        $left = $payment->amount();
        foreach ($this->refunds->ofOrder($payment->orderId()) as $refund) {
            if ($refund->paymentId() === $payment->id() && $refund->status() !== RefundStatus::Failed) {
                $left = $left->subtract($refund->amount());
            }
        }

        return $left->atLeastZero();
    }

    /** The order recorded the refund: the refund keeps the tax it gave back, for the credit note and the books. */
    private function taxed(Refund $refund, RefundedView $recorded): void
    {
        $refund->taxed(Money::of($recorded->tax), array_map(static fn(TaxLineView $tax): array => ['name' => $tax->name, 'percent' => $tax->percent, 'amount' => $tax->amount, 'code' => $tax->code], $recorded->taxes));
        $this->refunds->save($refund);
    }

    /** The payment that paid the order (PaymentThatPaid), when its gateway can refund it: never a surplus one. */
    private function refundablePayment(int $orderId): ?Payment
    {
        $order = $this->orders->order($orderId);
        $payment = PaymentThatPaid::among($this->payments->ofOrder($orderId), $order->paidAt !== null, $order->transactionId);
        try {
            return $payment !== null && $this->gateways->get($payment->gateway()) instanceof RefundsPayments ? $payment : null;
        } catch (PaymentMethodNotFound) {
            return null;
        }
    }

    /** Whether the payment is surplus: completed for a paid order that another payment paid (F3). */
    private function isSurplus(Payment $payment): bool
    {
        try {
            $order = $this->orders->order($payment->orderId());
        } catch (OrderNotFound) {
            return false;
        }

        return PaymentThatPaid::isSurplus($payment, $this->payments->ofOrder($payment->orderId()), $order->paidAt !== null, $order->transactionId);
    }

    private function name(string $gateway): string
    {
        $method = $this->methods->findByGateway($gateway);
        if ($method !== null) {
            return $method->name();
        }
        try {
            return $this->gateways->get($gateway)->defaultName();
        } catch (PaymentMethodNotFound) {
            return $gateway;
        }
    }

    /**
     * @return array<int, int>
     */
    private static function quantities(RefundOrder $command): array
    {
        $quantities = [];
        foreach ($command->lines as $line) {
            $quantities[$line->line] = ($quantities[$line->line] ?? 0) + $line->quantity;
        }

        return $quantities;
    }
}
