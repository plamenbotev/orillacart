<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application;

use OrillaCart\Extension\Payment\AnswersNotifications;
use OrillaCart\Extension\Payment\ChecksPayments;
use OrillaCart\Extension\Payment\ConfirmsNotifications;
use OrillaCart\Extension\Payment\HandlesNotifications;
use OrillaCart\Extension\Payment\HandlesReturns;
use OrillaCart\Extension\Payment\InvalidNotification;
use OrillaCart\Extension\Payment\NamesNotifiedEvents;
use OrillaCart\Extension\Payment\NamesNotifiedPayments;
use OrillaCart\Extension\Payment\Notification;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Payment\PaymentOutcome;
use OrillaCart\Extension\Payment\PaymentReturn;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;
use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Ordering\Application\OrderPayments;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Payment\Domain\Event\PaymentCancelled;
use OrillaCart\Payment\Domain\Event\PaymentCompleted;
use OrillaCart\Payment\Domain\Event\PaymentFailed;
use OrillaCart\Payment\Domain\Event\PaymentHeld;
use OrillaCart\Payment\Domain\Event\PaymentInQuestion;
use OrillaCart\Payment\Domain\NotifiedEvent;
use OrillaCart\Payment\Domain\NotifiedEvents;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Payment\Domain\PaymentMethodNotFound;
use OrillaCart\Payment\Domain\PaymentMethodRepository;
use OrillaCart\Payment\Domain\PaymentNotFound;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Payment\Domain\PaymentRepository;
use OrillaCart\Payment\Domain\PaymentRuleViolation;
use OrillaCart\Payment\Domain\PaymentStatus;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\ProviderId;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Security\Signatures;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * How payments at providers end, whichever gateway took them: the customer coming back, and the provider's
 * notifications for customers who never did. Each payment settles once; what arrives after changes nothing,
 * except money for a payment that ended unpaid, which the order is told of as late money. The
 * provider is asked first, with nothing locked; the payment then settles in one transaction with its row locked,
 * so the customer's return and the provider's notification arriving together do not both settle it.
 * A completed payment whose amount or currency is not what the shop asked, or no longer pays the order as it stands
 * (its items changed since the payment began), is held for the shop to look at: the order is not paid by it.
 */
final readonly class PaymentOutcomes
{
    /** What the return and cancel addresses' signatures are for. */
    public const string RETURN_SIGNATURE = 'payment-return';
    /** What the key in a notification address is signed for. */
    public const string NOTIFICATION_SIGNATURE = 'payment-notification';
    /** How many days the return and cancel addresses lead to the order's receipt. */
    public const int RETURN_VALID_DAYS = 7;

    /** A payment is checked once nothing final came for this long */
    private const string CHECK_AFTER = 'PT15M';
    /** and for this long after it started: a provider forgets sessions nobody finished. */
    private const string CHECK_FOR = 'P30D';

    public function __construct(
        private PaymentRepository $payments,
        private PaymentMethodRepository $methods,
        private Gateways $gateways,
        private EventDispatcherInterface $events,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private Refunds $refunds,
        private Transactions $transactions,
        private OrderLinks $links,
        private Signatures $signatures,
        private NotifiedEvents $handled,
        private OrderPayments $orders,
    ) {}

    /**
     * What the shop signs into the return and cancel addresses of a payment: its id and the day it started.
     *
     * @return array{payment: string, day: string, sig: string}
     */
    public static function returnQuery(Signatures $signatures, string $gatewayId, int $paymentId, \DateTimeImmutable $at): array
    {
        $day = (string) intdiv($at->getTimestamp(), 86400);

        return ['payment' => (string) $paymentId, 'day' => $day, 'sig' => $signatures->sign(self::RETURN_SIGNATURE, "{$gatewayId}:{$paymentId}:{$day}")];
    }

    /** The key the shop puts in a gateway's notification address: the same for the gateway, and the site's own. */
    public static function notificationKey(Signatures $signatures, string $gatewayId): string
    {
        return $signatures->sign(self::NOTIFICATION_SIGNATURE, $gatewayId);
    }

    /**
     * The customer came back from the provider, paid or not. The address carries the payment's id and the day it
     * started, signed then, so a made-up address settles nothing. For RETURN_VALID_DAYS it leads to the order's
     * receipt, with a new link to it; an older one leads to where the customer finds the order by its number and
     * email, and settles nothing: the provider's notification does.
     *
     * @param array<string, string> $query what the provider added to the address, and the shop's payment, day and sig
     *
     * @return string where to send the customer: the order's receipt, or where to find the order
     *
     * @throws PaymentNotFound for a return that names no payment of the gateway, or not the one it was signed for
     */
    public function returned(string $gatewayId, array $query, bool $cancelled): string
    {
        $id = $query['payment'] ?? '';
        $day = $query['day'] ?? '';
        if (preg_match('/^\d{1,18}$/D', $id) !== 1 || preg_match('/^\d{1,6}$/D', $day) !== 1 || !$this->signatures->verify(self::RETURN_SIGNATURE, "{$gatewayId}:{$id}:{$day}", $query['sig'] ?? '')) {
            throw new PaymentNotFound();
        }
        $age = intdiv($this->clock->now()->getTimestamp(), 86400) - (int) $day;
        if ($age < 0 || $age >= self::RETURN_VALID_DAYS) {
            return $this->links->lookupUrl();
        }
        try {
            $gateway = $this->gateways->get($gatewayId);
        } catch (PaymentMethodNotFound) {
            throw new PaymentNotFound();
        }
        $return = new PaymentReturn($query, $cancelled);
        try {
            $reference = $gateway instanceof HandlesReturns ? $gateway->reference($return) : null;
        } catch (\Throwable $e) {
            // The gateway broke before it said which payment it is: the signed address does, and the provider's
            // notification settles it later.
            $this->logger->warning('{gateway} could not read which payment the customer came back from, taken from the address: {message}', ['gateway' => $gatewayId, 'message' => $e->getMessage(), 'exception' => $e]);
            $payment = $this->payments->find((int) $id);
            if ($payment === null || $payment->gateway() !== $gatewayId) {
                throw new PaymentNotFound();
            }

            return $this->links->receiptUrl($payment->orderId());
        }
        $payment = $reference === null ? null : $this->payments->findByReference($gatewayId, $reference);
        if ($reference === null && $gateway instanceof HandlesReturns) {
            // A provider that names nothing on the way back (Stripe's cancel address): the signed address names
            // the payment.
            $payment = $this->payments->find((int) $id);
            $reference = $payment !== null && $payment->gateway() === $gatewayId ? $payment->reference() : null;
        }
        if ($payment === null || !$gateway instanceof HandlesReturns || $reference === null || $payment->id() !== (int) $id) {
            throw new PaymentNotFound();
        }
        if (!$payment->isSettled() && !PaymentAccount::left($payment, $gateway, $this->settings($gateway))) {
            try {
                $outcome = $gateway->returned($reference, $return, $this->settings($gateway));
            } catch (\Throwable $e) {
                // The provider did not answer, or the gateway broke: the customer sees the receipt, and the
                // provider's notification settles the payment later.
                $this->logger->warning('Payment {payment} could not be looked up at {gateway} when the customer came back: {message}', ['payment' => $payment->id(), 'gateway' => $gatewayId, 'message' => $e->getMessage(), 'exception' => $e]);

                return $this->links->receiptUrl($payment->orderId());
            }
            // A customer who chose to go back without paying may still pay, at the provider again or another way:
            // the payment ends, the order waits, and the time the shop gives unpaid orders cancels it.
            $this->settle($payment, $outcome, givenUp: $cancelled);
        }

        return $this->links->receiptUrl($payment->orderId());
    }

    /**
     * The text the gateway's provider wants for a notification received (AnswersNotifications); null for the shop's
     * usual answer. One that is no short line of plain text is not sent.
     */
    public function notificationAnswer(string $gatewayId): ?string
    {
        $gateway = $this->gateways->get($gatewayId);
        $answer = $gateway instanceof AnswersNotifications ? $gateway->notificationAnswer() : null;
        if ($answer !== null && preg_match('/\A[\x20-\x7e]{1,200}\z/', $answer) !== 1) {
            $this->logger->error('Payment method {gateway} answers its notifications with what is no line of plain text of up to 200 characters: the usual answer was sent.', ['gateway' => $gatewayId]);

            return null;
        }

        return $answer;
    }

    /**
     * A notification from the provider. Notifications about payments the shop does not know are ignored.
     *
     * @throws PaymentMethodNotFound      for a gateway without notifications
     * @throws PaymentRuleViolation       for a notification the provider did not send
     * @throws PaymentProviderUnavailable when the provider could not confirm it; it sends it again
     */
    public function notified(string $gatewayId, Notification $notification): void
    {
        $gateway = $this->gateways->get($gatewayId);
        if (!$gateway instanceof HandlesNotifications) {
            throw new PaymentMethodNotFound($gatewayId);
        }
        if ($gateway instanceof ConfirmsNotifications && !$this->signatures->verify(self::NOTIFICATION_SIGNATURE, $gatewayId, $notification->query[ConfirmsNotifications::NOTIFICATION_KEY] ?? '')) {
            // Not sent to the address the shop gave the provider: the gateway never reads it.
            throw new PaymentRuleViolation('The notification is not from the payment provider.', 'orillacart_invalid_notification');
        }
        if ($gateway instanceof NamesNotifiedPayments) {
            $reference = $gateway->paymentReference($notification);
            $named = $reference === null ? null : $this->payments->findByReference($gatewayId, $reference);
            if ($reference !== null && ($named === null || $named->isSettled())) {
                // Another site's payment, or one deleted since: not this shop's to act on. Nor is one that ended
                // here: a customer who gave up, or whose payment failed, and approves at the provider after all
                // is not charged for a payment the shop no longer waits for. Left alone, the provider's session
                // runs out without taking money.
                return;
            }
        }
        try {
            $outcome = $gateway->notified($notification, $this->settings($gateway));
        } catch (InvalidNotification $e) {
            throw new PaymentRuleViolation('The notification is not from the payment provider.', 'orillacart_invalid_notification', $e);
        } catch (ProviderUnavailable $e) {
            throw new PaymentProviderUnavailable($e->provider, $e->getMessage(), $e);
        } catch (\Throwable $e) {
            // A gateway that broke: the provider sends the notification again later.
            $this->logger->error('Payment method {gateway} failed on a notification: {message}', ['gateway' => $gatewayId, 'message' => $e->getMessage(), 'exception' => $e]);

            throw new PaymentProviderUnavailable($this->methods->findByGateway($gatewayId)?->name() ?? $gateway->defaultName(), $e->getMessage(), $e);
        }
        // The same event once: a provider retrying, or a notification replayed, changes nothing again. Asked only
        // once the signature held, so an unsigned request learns nothing of which events the shop has seen.
        // Its id checked before anything is asked or changed: one longer than the shop keeps was refused only once
        // the notification was acted on, and all of it rolled back (PLAN 1168).
        $eventId = ProviderId::keptOrNull($gateway instanceof NamesNotifiedEvents ? $gateway->eventId($notification) : null);
        if ($eventId !== null && $this->handled->wasHandled($gatewayId, $eventId)) {
            return;
        }
        // Asked at the provider before the transaction: none is open while it answers.
        $confirmed = $this->confirmed($gatewayId, $gateway, $outcome);
        // Acted on and remembered in one transaction: an event that broke on the way is handled when the provider
        // sends it again, and two copies at once act once (the second is refused as remembered already).
        // Which payment it is, found before the transaction: its first read of the payment is the one that locks it
        // (PLAN 1127). A read before the lock fixes what the transaction sees of every row, so the order's other
        // payments, read after waiting for the lock, were read as they were before it.
        $paymentId = $this->paymentOf($gatewayId, $confirmed);
        if ($paymentId !== null) {
            self::keptIds($confirmed);
        }
        $this->transactions->run(function () use ($gatewayId, $gateway, $confirmed, $eventId, $paymentId): void {
            $this->act($gatewayId, $gateway, $confirmed, $paymentId === null ? null : $this->payments->find($paymentId, true));
            if ($eventId !== null) {
                $this->handled->remember(new NotifiedEvent($gatewayId, $eventId, $this->clock->now()));
            }
        });
    }

    /**
     * A gateway that confirms its notifications: money it says came is asked about at the provider first, under the
     * shop's own reference of the payment, and only what the provider answers settles it. A payment that failed or
     * was given up is asked about too: its customer may have paid after all (settleLocked()).
     *
     * @throws PaymentProviderUnavailable when the provider cannot be asked now; it sends the notification again
     */
    private function confirmed(string $gatewayId, HandlesNotifications $gateway, ?PaymentOutcome $outcome): ?PaymentOutcome
    {
        if (!$gateway instanceof ConfirmsNotifications || $outcome === null || $outcome->status !== PaymentOutcome::COMPLETED) {
            return $outcome;
        }
        $payment = $outcome->reference === '' ? null : $this->payments->findByReference($gatewayId, $outcome->reference);
        $reference = $payment?->reference();
        if ($payment === null || $reference === null || $payment->status() === PaymentStatus::Completed) {
            return null;
        }
        try {
            $checked = $gateway->check($reference, $outcome->transactionId, $this->settings($gateway));
        } catch (\Throwable $e) {
            throw new PaymentProviderUnavailable($this->methods->findByGateway($gatewayId)?->name() ?? $gateway->defaultName(), $e->getMessage(), $e);
        }

        return $checked->reference === $reference ? $checked : null;
    }

    /**
     * Refuses an outcome for a payment of the shop whose ids it would record (its transaction's, a refund's) are
     * longer than the shop keeps: before the transaction that acts on it, not once it acted (PLAN 1168). Its
     * reference is the one the shop gave, or names no payment of the shop's.
     *
     * @throws RuleViolation for an id longer than the shop keeps
     */
    private static function keptIds(?PaymentOutcome $outcome): void
    {
        ProviderId::keptOrNull($outcome?->transactionId);
        ProviderId::keptOrNull($outcome?->refundId);
    }

    /** The payment the provider's word is about: by the shop's reference, or a refund's or dispute's by its transaction. */
    private function paymentOf(string $gatewayId, ?PaymentOutcome $outcome): ?int
    {
        if ($outcome === null) {
            return null;
        }
        $payment = $outcome->reference === '' ? null : $this->payments->findByReference($gatewayId, $outcome->reference);
        if ($payment === null && $outcome->transactionId !== null && \in_array($outcome->status, [PaymentOutcome::REFUNDED, PaymentOutcome::DISPUTED], true)) {
            $payment = $this->payments->findByTransaction($gatewayId, $outcome->transactionId);
        }

        return $payment?->id();
    }

    /** @param Payment|null $payment the payment, locked */
    private function act(string $gatewayId, PaymentGateway&HandlesNotifications $gateway, ?PaymentOutcome $outcome, ?Payment $payment): void
    {
        if ($outcome === null) {
            return;
        }
        if ($payment === null || PaymentAccount::left($payment, $gateway, $this->settings($gateway))) {
            return;
        }
        if ($outcome->status === PaymentOutcome::DISPUTED) {
            $this->events->dispatch(new PaymentInQuestion($payment->orderId(), $gatewayId, $outcome->reason ?? 'The provider says the payment is in question.'));

            return;
        }
        if ($outcome->status === PaymentOutcome::REFUNDED) {
            $this->refunds->notified($payment, $outcome);

            return;
        }
        $this->settle($payment, $outcome);
    }

    /**
     * Asks the providers how payments stand that the shop heard nothing final of for a quarter of an hour: one
     * the provider holds for review, one whose customer never came back while no notification came. Settles
     * what changed, as a return or a notification would.
     *
     * @return int how many were asked about
     */
    public function reconcile(int $limit = 50): int
    {
        $now = $this->clock->now();
        $asked = 0;
        foreach ($this->payments->openBetween($now->sub(new \DateInterval(self::CHECK_FOR)), $now->sub(new \DateInterval(self::CHECK_AFTER)), $limit) as $payment) {
            // Every payment taken goes behind the others first, whatever comes of it: fifty that cannot be
            // asked about (their gateway switched off, or one that cannot check) would be taken first every hour,
            // and newer ones never. Kept before its provider is asked, in a transaction of its own: none is open
            // while it answers.
            $this->transactions->run(function () use ($payment, $now): void {
                $locked = $this->payments->find($payment->id(), true);
                $locked?->checked($now);
                if ($locked !== null) {
                    $this->payments->save($locked);
                }
            });
            $reference = $payment->reference();
            try {
                $gateway = $this->gateways->get($payment->gateway());
            } catch (PaymentMethodNotFound) {
                continue;
            }
            if (!$gateway instanceof ChecksPayments || $reference === null) {
                continue;
            }
            // Made in another account or mode (PayPal's sandbox, say) than the settings point at now: asking there
            // would read it as unknown and cancel its order. One whose account cannot be told now waits for the next round.
            try {
                if (PaymentAccount::left($payment, $gateway, $this->settings($gateway))) {
                    continue;
                }
            } catch (PaymentProviderUnavailable $e) {
                $this->logger->warning('Payment {payment} could not be checked at {gateway}: {message}', ['payment' => $payment->id(), 'gateway' => $payment->gateway(), 'message' => $e->getMessage()]);
                continue;
            }
            ++$asked;
            try {
                $outcome = $gateway->check($reference, $payment->transactionId(), $this->settings($gateway));
            } catch (\Throwable $e) {
                $this->logger->warning('Payment {payment} could not be checked at {gateway}: {message}', ['payment' => $payment->id(), 'gateway' => $payment->gateway(), 'message' => $e->getMessage()]);
                continue;
            }
            try {
                $this->settle($payment, $outcome);
            } catch (RuleViolation $e) {
                // An id the shop cannot keep: refused before anything changed; the others are still asked about.
                $this->logger->warning('Payment {payment} could not be settled from {gateway}\'s answer: {message}', ['payment' => $payment->id(), 'gateway' => $payment->gateway(), 'message' => $e->getMessage()]);
            }
        }

        return $asked;
    }

    private function settle(Payment $found, PaymentOutcome $outcome, bool $givenUp = false): void
    {
        self::keptIds($outcome);
        $this->transactions->run(function () use ($found, $outcome, $givenUp): void {
            $payment = $this->payments->find($found->id(), true);
            if ($payment !== null) {
                $this->settleLocked($payment, $outcome, $givenUp);
            }
        });
    }

    /**
     * Settles the payment, and tells the order. A payment the order replaced since (paid another way, or started
     * again) only tells it of money: its failing, being given up or held moves nothing. Money that comes for a
     * payment which had failed or been given up is the order's all the same: it is paid with it, opened again, or
     * the money goes back, as for any payment that completes after its order closed.
     */
    private function settleLocked(Payment $payment, PaymentOutcome $outcome, bool $givenUp): void
    {
        $now = $this->clock->now();
        $replaced = array_any($this->payments->ofOrder($payment->orderId()), static fn(Payment $other): bool => $other->id() > $payment->id());
        $late = $payment->endedUnpaid();
        $event = match ($outcome->status) {
            PaymentOutcome::COMPLETED => match (true) {
                $this->paysInFull($payment, $outcome) => $this->complete($payment, $outcome, $now),
                $late => $this->lateAndOdd($payment, $outcome),
                default => $this->hold($payment, $outcome),
            },
            PaymentOutcome::HELD => $this->hold($payment, $outcome),
            PaymentOutcome::FAILED => $payment->fail($outcome->transactionId, $now) ? new PaymentFailed($payment->orderId(), $payment->id(), $payment->gateway(), $outcome->transactionId ?? '') : null,
            PaymentOutcome::CANCELLED => $payment->cancel($now) ? new PaymentCancelled($payment->orderId(), $payment->id(), $payment->gateway()) : null,
            default => null,
        };
        $this->payments->save($payment);
        if ($event instanceof PaymentCompleted || $event instanceof PaymentInQuestion || ($event !== null && !$replaced && !($givenUp && $event instanceof PaymentCancelled))) {
            $this->events->dispatch($event);
        }
    }

    /** The whole amount came, in time or after the payment had ended; null where it was complete already. */
    private function complete(Payment $payment, PaymentOutcome $outcome, \DateTimeImmutable $now): ?PaymentCompleted
    {
        if (!$payment->complete($outcome->transactionId, $now) && !$payment->completeLate($outcome->transactionId, $now)) {
            return null;
        }

        return new PaymentCompleted($payment->orderId(), $payment->id(), $payment->gateway(), $outcome->transactionId ?? '', (string) $payment->amount());
    }

    /**
     * Money came for a payment that had failed or been given up, and it is not the payment's amount (or the
     * provider did not say how much), or the order asks more now than the payment was for: the shop cannot take it
     * for the order nor give it back by itself, so the order is flagged for the shop to look at the provider.
     */
    private function lateAndOdd(Payment $payment, PaymentOutcome $outcome): PaymentInQuestion
    {
        return new PaymentInQuestion($payment->orderId(), $payment->gateway(), \sprintf(
            'Money came through %s for a payment of %s %s that had ended unpaid (transaction %s), and it is not that amount, or not what the order asks now: look at it at the provider, and give it back or record it on the order.',
            $payment->gateway(),
            $payment->amount()->toFixed(),
            $payment->currency(),
            $outcome->transactionId ?? $outcome->reference,
        ));
    }

    /** The provider holds the money, or it does not match the order: the shop has to look before it ships. */
    private function hold(Payment $payment, PaymentOutcome $outcome): ?PaymentHeld
    {
        $marker = $outcome->transactionId ?? $outcome->reference;
        if ($payment->isSettled() || $payment->transactionId() === $marker) {
            return null;
        }
        $payment->hold($marker);

        return new PaymentHeld($payment->orderId(), $payment->id(), $payment->gateway(), $marker);
    }

    /**
     * Whether what the provider says was paid is the payment's amount, in its currency, and pays the order as it
     * stands now (OrderPayments::paysInFull(), the order's own rule): the payment was for what the order asked when
     * it began, and an order whose items changed since may ask more. One that does not say how much, or in what, is
     * not taken at its word: 100 of another currency is not the order's 100, and the payment waits for the shop to
     * look, as a payment of the wrong amount does. An add-on's gateway that reads the provider's answer passes the
     * amount and currency it read.
     */
    private function paysInFull(Payment $payment, PaymentOutcome $outcome): bool
    {
        if ($outcome->amount === null || $outcome->currency === null || $outcome->currency === '') {
            $this->logger->warning('{gateway} said payment {payment} was made without saying how much was paid, or in what currency; the order waits for the shop.', ['gateway' => $payment->gateway(), 'payment' => $payment->id()]);

            return false;
        }
        $paid = preg_match('/^\d{1,11}(\.\d{1,4})?$/D', $outcome->amount) === 1 ? Money::of($outcome->amount) : Money::zero();
        if (strtoupper($outcome->currency) !== $payment->currency() || !$paid->equals($payment->amount())) {
            $this->logger->warning('{gateway} paid {paid} {paidCurrency} for payment {payment} of {amount} {currency}; the order waits for the shop.', [
                'gateway' => $payment->gateway(), 'paid' => $outcome->amount, 'paidCurrency' => $outcome->currency,
                'payment' => $payment->id(), 'amount' => (string) $payment->amount(), 'currency' => $payment->currency(),
            ]);

            return false;
        }
        try {
            if ($this->orders->paysInFull($payment->orderId(), $payment->amount(), $payment->currency())) {
                return true;
            }
        } catch (OrderNotFound) {
            // Nothing to pay in part: the payment completes, and whoever settles the order says it is gone.
            return true;
        }
        $this->logger->warning('{gateway} paid {amount} {currency} for payment {payment}, which order {order} no longer asks: it asks more now. The order waits for the shop.', [
            'gateway' => $payment->gateway(), 'payment' => $payment->id(), 'order' => $payment->orderId(),
            'amount' => (string) $payment->amount(), 'currency' => $payment->currency(),
        ]);

        return false;
    }

    private function settings(PaymentGateway $gateway): Settings
    {
        return Gateways::settings($gateway, $this->methods->findByGateway($gateway->id())) ?? new Settings([]);
    }

    /** Forgets the providers' events handled more than a month ago, daily: longer than any provider retries. */
    public function forgetOldEvents(): void
    {
        $this->transactions->run(fn() => $this->handled->forgetBefore($this->clock->now()->modify('-30 days')));
    }
}
