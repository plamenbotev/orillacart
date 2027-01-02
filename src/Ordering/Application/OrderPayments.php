<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application;

use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Inventory\Application\Dto\StockNote;
use OrillaCart\Inventory\Application\Dto\TakenStock;
use OrillaCart\Inventory\Application\StockService;
use OrillaCart\Inventory\Domain\InsufficientStock;
use OrillaCart\Inventory\Domain\StockReason;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Domain\Event\OrderMarkingPaid;
use OrillaCart\Ordering\Domain\Event\OrderNeedsAttention;
use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Ordering\Domain\OrderRuleViolation;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Ordering\Domain\TakenItem;
use OrillaCart\Ordering\Domain\WhoIsTold;
use OrillaCart\Shared\Domain\Money;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * An order's money: waiting for it, its coming (from a provider, the shop, gift cards, or after the order closed),
 * its failing, and the orders cancelled because it never came.
 */
final readonly class OrderPayments
{
    /** @param iterable<GivenBackOnClosing> $givenBack */
    public function __construct(
        private OrderChanges $changes,
        private OrderRepository $orders,
        private StockService $stock,
        private EventDispatcherInterface $events,
        private ClockInterface $clock,
        private iterable $givenBack = [],
    ) {}

    /**
     * The shop waits for the money: an offline payment, or one the provider holds for review.
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation for an order that is no longer open
     */
    public function hold(int $id, string $note = '', WhoIsTold $told = WhoIsTold::Everyone): void
    {
        $this->changes->changing($id, function (Order $order) use ($note, $told): void {
            $previous = $order->status();
            if ($order->hold()) {
                $this->changes->changed($order, $previous, [], $note, told: $told);
            }
        });
    }

    /**
     * Gift cards or store credit pay part of an order being placed, or all of it. Run it in the transaction that
     * places the order and takes the money from them.
     *
     * @param list<array{label: string, amount: string}> $cards
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation
     */
    public function payWithGiftCards(int $id, array $cards): void
    {
        $order = $this->changes->get($id);
        $order->payWithGiftCards(array_map(static fn(array $card): array => ['label' => $card['label'], 'amount' => Money::of($card['amount'])], $cards));
        $this->orders->save($order);
    }

    /**
     * Whether a payment of this amount pays the order as it stands now (Order::isPaidInFullBy()): asked before a
     * provider's payment completes, in the transaction that settles it, so the order is read locked and is the one
     * the payment then pays.
     *
     * @throws OrderNotFound
     */
    public function paysInFull(int $id, Money $amount, string $currency): bool
    {
        return $this->changes->get($id)->isPaidInFullBy($amount, $currency);
    }

    /**
     * @param string|null $amount what a provider took, which pays the order in full (paysInFull()); null when all of it came
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation for an order that was cancelled or failed before the money came, or an amount that
     *                            is less than the order asks now
     */
    public function markPaid(int $id, ?string $transactionId, string $note = '', WhoIsTold $told = WhoIsTold::Everyone, ?string $amount = null): void
    {
        $this->changes->changing($id, function (Order $order) use ($transactionId, $note, $told, $amount): void {
            $previous = $order->status();
            if ($order->markPaid($transactionId, $this->clock->now(), $amount === null ? null : Money::of($amount))) {
                $this->paidOtherThanTotal($order);
                $order->status() === $previous ? $this->paidWhileFulfilled($order, $note, null) : $this->changes->changed($order, $previous, [], $note, told: $told);
            } elseif ($transactionId !== null && $transactionId !== $order->transactionId()) {
                $again = $order->paidAgain($transactionId);
                $text = $again
                    ? \sprintf('Another payment came for this order, which was already paid (transaction %s): check whether to give one back.', $transactionId)
                    : \sprintf('The payment came for this order, which was already marked paid. %s', trim($note));
                $order->record(trim($text), $this->clock->now());
                if ($again) {
                    // Paid twice, as by an earlier payment the customer left open and finished after paying again.
                    $order->needsAttention($text, $this->clock->now());
                }
                $this->orders->save($order);
            }
        });
    }

    /**
     * The shop says the money came, such as the cash of an order paid on delivery or a bank transfer. An order
     * that waited for it is fulfilled now; one being fulfilled keeps its status.
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation for an order that is paid, cancelled, failed or refunded
     */
    public function markPaidByShop(int $id, string $note, ?int $userId): OrderView
    {
        return $this->changes->changing($id, function (Order $order) use ($note, $userId): OrderView {
            $previous = $order->status();
            if ($order->paidAt() !== null) {
                throw new OrderRuleViolation('Order #%d is paid already.', 'orillacart_order_paid', values: [$order->id()]);
            }
            $marking = new OrderMarkingPaid($order->id());
            $this->events->dispatch($marking);
            $order->markPaid($marking->transactionId ?? $order->transactionId(), $this->clock->now());
            if (trim($note) !== '') {
                $order->addNote($note, false, $this->clock->now(), $userId);
            }
            $order->status() === $previous ? $this->paidWhileFulfilled($order, '', $userId) : $this->changes->changed($order, $previous, [], '', $userId);

            return $this->changes->view($order, true);
        });
    }

    /** A payment for more than the order's total, as when the order changed after it began: the shop looks. */
    private function paidOtherThanTotal(Order $order): void
    {
        if (!$order->paidAmount()->equals($order->total())) {
            $order->needsAttention(\sprintf('The payment was %s %s, but the order totals %s %s: give the difference back.', $order->paidAmount(), $order->currency(), $order->total(), $order->currency()), $this->clock->now());
        }
    }

    /**
     * Paid while it was being fulfilled: its status stays, its downloads come, its history says so.
     */
    private function paidWhileFulfilled(Order $order, string $note, ?int $userId): void
    {
        if ($order->grantDownloads(static fn(): string => bin2hex(random_bytes(32)), $this->clock->now())) {
            $order->record('The downloads were granted.', $this->clock->now());
        }
        $this->changes->noted($order, trim('Paid. ' . trim($note)), $userId);
    }

    /**
     * The money came for an order that was cancelled or failed unpaid, as when the customer approved at the
     * provider after the payment window closed. It opens again as paid when every item it gave back is still in
     * stock, and takes them again, and when what it gave back on closing can be taken again (GivenBackOnClosing): the gift
     * cards and store credit that paid part of it still have their share, and its once-a-customer code was not
     * used by the customer on another order since. Otherwise it would be paid in part, or discounted twice, and
     * treated as paid (its downloads given, its confirmation sent).
     *
     * @return string|null why the order stays closed, and the money must go back (an item no longer in stock, what
     *                     it gave back spent elsewhere); null when it opened again
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation for an order that did not close unpaid
     */
    public function paidAfterClosing(int $id, ?string $transactionId, string $note = '', ?string $amount = null): ?string
    {
        try {
            return $this->changes->changing($id, function (Order $order) use ($id, $transactionId, $note, $amount): ?string {
                $closedUnpaid = $order->closedUnpaid();
                // The stock it takes again is locked before what the questions lock (its coupons), as every order
                // takes its locks: the order, its stock sorted, the first-order turn, the coupons (PLAN 1155).
                if ($closedUnpaid) {
                    $this->stock->lock(array_map(StockItemRef::fromString(...), $order->stockGivenBack()));
                }
                // Asked with the order locked, and what is asked about locked in turn: a card spent between the
                // question and the opening would leave the order paid in part.
                // Only of an order that closed unpaid: any other is refused below, as it was, not answered with "no".
                foreach ($closedUnpaid ? $this->givenBack : [] as $given) {
                    $refusal = $given->refusal($id);
                    if ($refusal !== null) {
                        return $refusal;
                    }
                }
                $previous = $order->status();
                $order->reopenPaid($transactionId, $this->clock->now(), fn(array $wanted): array => array_map(
                    static fn(array $taken): array => array_map(static fn(TakenStock $part): TakenItem => new TakenItem($part->item, $part->stockroomId, $part->quantity), $taken),
                    $this->stock->takeAgain($wanted, new StockNote(StockReason::Sale, $order->id())),
                ), $amount === null ? null : Money::of($amount));
                $this->paidOtherThanTotal($order);
                $this->changes->changed($order, $previous, [], trim(\sprintf('The money came after the order was %s, so it was opened again and its items taken again. %s', strtolower($previous->label()), $note)));

                return null;
            });
        } catch (InsufficientStock) {
            return 'its items were no longer in stock';
        }
    }

    /**
     * The customer pays the order now, with the method chosen: the order waits for that payment from now. A
     * failed order takes its stock again.
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation for an order that cannot be paid now
     * @throws InsufficientStock  when a failed order's items sold out since
     * @param string|null $shopName  the way to pay in the shop's own language, where the customer's differs
     * @param string|null $callerKey for a guest's order that now waits for a transfer: a key of where they are, as
     *                               an order placed that way keeps (NewOrder::$callerKey)
     */
    public function awaitPayment(int $id, string $gateway, string $name, string $note, ?string $shopName = null, ?string $callerKey = null): OrderView
    {
        return $this->changes->changing($id, function (Order $order) use ($gateway, $name, $note, $shopName, $callerKey): OrderView {
            $previous = $order->status();
            $order->awaitPayment($gateway, $name, $note, $this->clock->now(), fn(array $wanted): array => array_map(
                static fn(array $taken): array => array_map(static fn(TakenStock $part): TakenItem => new TakenItem($part->item, $part->stockroomId, $part->quantity), $taken),
                $this->stock->takeAgain($wanted, new StockNote(StockReason::Sale, $order->id())),
            ), $shopName);
            if ($callerKey !== null) {
                $order->placedByCaller($callerKey);
            }
            $text = \sprintf('The customer chose to pay by %s.', $order->shopPaymentName());
            if ($order->status() !== $previous) {
                $this->changes->changed($order, $previous, [], $text);
            } else {
                $this->changes->noted($order, $text);
            }

            return $this->changes->view($order);
        });
    }

    /**
     * The gift cards that paid part of an order opened again no longer had all of it: the order asks the
     * customer's way to pay for that share, counts as paid only what came, and the shop looks at it.
     *
     * @throws OrderNotFound
     */
    public function giftCardsFellShort(int $id, Money $short): void
    {
        $this->changes->changing($id, function (Order $order) use ($short): void {
            $reason = \sprintf('The gift cards that paid this order had spent %s %s of it since it was closed: that share is now left to pay.', $short, $order->currency());
            if ($order->giftCardsFellShort($short, $reason, $this->clock->now())->isZero()) {
                return;
            }
            $order->record($reason, $this->clock->now());
            $this->orders->save($order);
            $this->events->dispatch(new OrderNeedsAttention($order->id(), $reason));
        });
    }

    /**
     * @throws OrderNotFound
     */
    public function fail(int $id, string $note = ''): void
    {
        $this->changes->changing($id, function (Order $order) use ($note): void {
            $previous = $order->status();
            $this->changes->changed($order, $previous, $order->fail(), $note);
        });
    }

    /**
     * Cancels an unpaid order on hold that waited long enough, giving its stock back; the customer hears of it.
     * One paid or no longer on hold since it was found is left.
     *
     * @return bool whether it was cancelled
     *
     * @throws OrderNotFound
     */
    public function expireUnpaid(int $id, int $days): bool
    {
        return $this->changes->changing($id, function (Order $order) use ($days): bool {
            if ($order->status() !== OrderStatus::OnHold || $order->paidAt() !== null) {
                return false;
            }
            $this->changes->changed($order, OrderStatus::OnHold, $order->cancel(), \sprintf('The payment did not come within %d days.', $days));

            return true;
        });
    }

    /**
     * Cancels orders whose customer went to pay at a provider and neither paid nor came back within the
     * payment window, so their stock is sold again.
     *
     * @return int how many were cancelled
     */
    public function cancelAbandoned(): int
    {
        $cancelled = 0;
        foreach ($this->orders->pendingPaymentSince($this->clock->now()->sub(new \DateInterval(Order::PAYMENT_WINDOW))) as $found) {
            $cancelled += $this->changes->changing($found->id(), function (Order $order): int {
                // Looked at again under the lock: the payment may have come in since the list was read.
                if ($order->status() !== OrderStatus::PendingPayment) {
                    return 0;
                }
                $this->changes->changed($order, OrderStatus::PendingPayment, $order->cancel(), 'The payment was not finished within three hours.');

                return 1;
            });
        }

        return $cancelled;
    }
}
