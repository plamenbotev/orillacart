<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Domain;

/**
 * Which of an order's payments paid it: the one owner of that answer (PLAN 1076). It is the completed payment of the
 * transaction the order was marked paid with; a gateway that names no transaction leaves the order none, and then
 * the first payment that completed paid it. Any other payment that completed for a paid order is surplus: money the
 * order never asked for, such as a payment the customer left open and finished after paying again. Giving the
 * order's money back refunds the payment that paid it; giving a surplus payment back leaves the order as it is.
 */
final class PaymentThatPaid
{
    /**
     * @param list<Payment> $payments         the order's, oldest first
     * @param bool          $orderPaid        whether the order is paid
     * @param string|null   $orderTransaction the transaction the order was marked paid with
     */
    public static function among(array $payments, bool $orderPaid, ?string $orderTransaction): ?Payment
    {
        if (!$orderPaid) {
            return null;
        }
        $completed = array_values(array_filter($payments, static fn(Payment $payment): bool => $payment->status() === PaymentStatus::Completed));
        $transaction = $orderTransaction ?? '';
        if ($transaction === '') {
            return $completed[0] ?? null;
        }

        return array_find($completed, static fn(Payment $payment): bool => $payment->transactionId() === $transaction);
    }

    /**
     * Whether a payment is surplus: completed for a paid order, and not the payment that paid it.
     *
     * @param list<Payment> $payments the order's, oldest first
     */
    public static function isSurplus(Payment $payment, array $payments, bool $orderPaid, ?string $orderTransaction): bool
    {
        return $orderPaid && $payment->status() === PaymentStatus::Completed && self::among($payments, $orderPaid, $orderTransaction)?->id() !== $payment->id();
    }
}
