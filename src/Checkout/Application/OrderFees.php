<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Checkout\Application\Dto\OutsideAnswers;
use OrillaCart\Extension\Checkout\Fee;
use OrillaCart\Extension\Checkout\FeeQuery;
use OrillaCart\Extension\Checkout\OrderFee;
use OrillaCart\Extension\FailsClosed;
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Extension\ExtensionFailures;
use OrillaCart\Shared\Extension\InstalledExtensions;
use Psr\Log\LoggerInterface;

/**
 * The fees an order pays besides its items and shipping: the one the shop set on the chosen way to pay, then those
 * add-ons add (OrderFee), in the order they were registered. A fee that fails is left out and the order says so; one
 * that fails closed has checkout refuse the order.
 *
 * @phpstan-type PricedFee array{label: string, amount: Money, taxable: bool, tax_group_id: ?int, shop_label?: string, as_line?: bool}
 */
final readonly class OrderFees
{
    private const int MAX_LABEL_LENGTH = 100;

    public function __construct(
        private PaymentOptions $payments,
        private InstalledExtensions $extensions,
        private LoggerInterface $logger,
        private ExtensionFailures $failures,
    ) {}

    /**
     * @param OutsideAnswers|null $answers keeps what the add-ons answer, for an order priced twice
     *
     * @return list<PricedFee> each for more than nothing
     */
    public function of(FeeQuery $query, ?OutsideAnswers $answers = null): array
    {
        $fees = [];
        // Nothing to pay, nothing for paying.
        $base = Money::of($query->subtotal)->add(Money::of($query->shipping));
        $gateway = $base->isZero() ? null : $query->paymentMethod;
        $payment = $gateway === null ? null : $this->payments->fee($gateway);
        $amount = $gateway === null ? null : $this->paymentFee($gateway, $base);
        if ($payment !== null && $amount !== null) {
            // The label in the shop's own language too, for the order it keeps (design 51).
            $fees[] = ['label' => $payment->label, 'amount' => $amount, 'taxable' => true, 'tax_group_id' => null, 'shop_label' => $payment->shopLabel ?? $payment->label];
        }

        return [...$fees, ...$this->addOnFees($query, $answers)];
    }

    /**
     * Whether add-ons ask the same fees of the order paid one way as paid another: an order placed one way keeps the
     * fees it was priced with, so it is paid later only in a way that costs no other. One whose fees cannot be
     * worked out now is not the same.
     */
    public function sameAddOnFees(FeeQuery $one, FeeQuery $other): bool
    {
        if ($this->extensions->orderFees() === []) {
            return true;
        }
        $mark = $this->failures->mark();
        $same = self::said($this->addOnFees($one)) === self::said($this->addOnFees($other));

        return $same && $this->failures->since($mark) === [];
    }

    /**
     * @param list<PricedFee> $fees
     *
     * @return list<array{string, string, bool, ?int}>
     */
    private static function said(array $fees): array
    {
        return array_map(static fn(array $fee): array => [$fee['label'], (string) $fee['amount'], $fee['taxable'], $fee['tax_group_id']], $fees);
    }

    /** @return list<PricedFee> */
    private function addOnFees(FeeQuery $query, ?OutsideAnswers $answers = null): array
    {
        $fees = [];
        foreach ($this->extensions->orderFees() as $orderFee) {
            $ask = fn(): ?Fee => $this->asked($orderFee, $query);
            $fee = $answers === null ? $ask() : $answers->addOn($orderFee->id(), $query, $ask);
            if ($fee === null) {
                continue;
            }
            $amount = Money::of($fee->amount);
            if ($amount->compare(Money::zero()) > 0) {
                $fees[] = ['label' => trim($fee->label), 'amount' => $amount, 'taxable' => $fee->taxable, 'tax_group_id' => $fee->taxGroupId, 'as_line' => $fee->asLine];
            }
        }

        return $fees;
    }

    /** Null for none, and for one that failed or cannot be charged, which the shop hears of. */
    private function asked(OrderFee $orderFee, FeeQuery $query): ?Fee
    {
        try {
            $fee = $orderFee->fee($query);
        } catch (\Throwable $e) {
            $this->logger->error('The order fee {fee} failed: {message}', ['fee' => $orderFee->id(), 'message' => $e->getMessage(), 'exception' => $e]);
            $this->failed($orderFee, 'failed');

            return null;
        }
        $label = $fee === null ? '' : trim($fee->label);
        if ($fee !== null && (preg_match('/^-?\d{1,11}(\.\d{1,' . Money::DECIMALS . '})?\z/', $fee->amount) !== 1 || $label === '' || mb_strlen($label) > self::MAX_LABEL_LENGTH)) {
            $this->logger->error('The order fee {fee} answered "{label}: {amount}", which is not a label of up to {longest} characters and an amount; it is left out.', ['fee' => $orderFee->id(), 'label' => $fee->label, 'amount' => $fee->amount, 'longest' => self::MAX_LABEL_LENGTH]);
            $this->failed($orderFee, 'gave no fee the shop can charge');

            return null;
        }

        return $fee;
    }

    /** @param string $how "failed", or what was wrong with its answer */
    private function failed(OrderFee $orderFee, string $how): void
    {
        if ($orderFee instanceof FailsClosed) {
            $this->failures->refusing('order_fee:' . $orderFee->id(), \sprintf('The order fee %s %s: no order can be placed until it answers with one. The log says why.', $orderFee->id(), $how));

            return;
        }
        $this->failures->record(\sprintf('The order fee %s %s; the order was priced without it.', $orderFee->id(), $how));
    }

    /**
     * What paying with the method adds to an order of this much (the items, less discounts, and shipping), before
     * tax is added; null for nothing.
     */
    public function paymentFee(string $gateway, Money $base): ?Money
    {
        $fee = $this->payments->fee($gateway);
        $amount = $fee === null ? Money::zero() : Money::of($fee->fixed)->add($base->atLeastZero()->percent($fee->percent));

        return $amount->compare(Money::zero()) > 0 ? $amount : null;
    }
}
