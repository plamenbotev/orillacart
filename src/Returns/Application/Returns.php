<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Ordering\Application\Dto\AddOrderNote;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\Dto\RefundLine;
use OrillaCart\Ordering\Application\Dto\RefundOrder;
use OrillaCart\Ordering\Application\OrderRefunds;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\RefundView;
use OrillaCart\Payment\Application\Refunds;
use OrillaCart\Payment\Domain\PaymentRuleViolation;
use OrillaCart\Returns\Application\Dto\AnswerReturn;
use OrillaCart\Returns\Application\Dto\DeclareWithdrawal;
use OrillaCart\Returns\Application\Dto\FindWithdrawableOrder;
use OrillaCart\Returns\Application\Dto\OrderReturnsView;
use OrillaCart\Returns\Application\Dto\RefundReturn;
use OrillaCart\Returns\Application\Dto\RequestReturn;
use OrillaCart\Returns\Application\Dto\ReturnedItemView;
use OrillaCart\Returns\Application\Dto\ReturnItem;
use OrillaCart\Returns\Application\Dto\ReturnView;
use OrillaCart\Returns\Application\Dto\WithdrawableOrderView;
use OrillaCart\Returns\Application\Dto\WithdrawalView;
use OrillaCart\Returns\Domain\Event\ReturnStatusChanged;
use OrillaCart\Returns\Domain\ItemReturn;
use OrillaCart\Returns\Domain\ReturnNotFound;
use OrillaCart\Returns\Domain\ReturnReason;
use OrillaCart\Returns\Domain\ReturnRepository;
use OrillaCart\Returns\Domain\ReturnRuleViolation;
use OrillaCart\Returns\Domain\ReturnStatus;
use OrillaCart\Returns\Domain\WithdrawalOrderNotFound;
use OrillaCart\Returns\Domain\WithdrawalProof;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Domain\FreeItemsOnReturn;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Items customers send back. Within the shop's return window, counted from when the order left, the customer asks
 * from the receipt, for items that shipped and were not refunded or asked for already, saying why; the shop hears
 * of it (the order needs attention), approves it with how to send the items or refuses it saying why (the customer
 * gets the answer as a note), says when the items came back, and refunds them, putting them back in stock.
 */
final readonly class Returns
{
    /** What the shop reads of a withdrawal by someone who gave only the order's number and email. */
    public const string UNPROVEN = 'Not confirmed by email yet: sent with only the order\'s number and email, which others may know. Check with the customer before you stop a shipment or refund, unless the return says it was confirmed.';
    public const array CLOSED = ['cancelled', 'failed', 'refunded'];

    public function __construct(
        private ReturnRepository $returns,
        private OrderService $orders,
        private OrderRefunds $orderRefunds,
        private Refunds $refunds,
        private SettingsService $settings,
        private ClockInterface $clock,
        private Translations $translations,
        private Jobs $jobs,
        private ReturnAmounts $amounts,
        private EventDispatcherInterface $events,
    ) {}

    /**
     * The order's returns as the shop sees them, in its own words.
     *
     * @throws OrderNotFound
     */
    public function forOrder(int $orderId): OrderReturnsView
    {
        return $this->view($this->orders->order($orderId));
    }

    /** The order a return is of; null for no such return. */
    public function orderOf(int $id): ?int
    {
        return $this->returns->find($id)?->orderId();
    }

    /**
     * The order's returns as its customer sees them, in the words they read (design 51).
     *
     * @throws OrderNotFound
     */
    public function forCustomer(int $orderId): OrderReturnsView
    {
        return $this->view($this->orders->inCustomerWords($orderId));
    }

    /**
     * The order's returns as the customer holding its receipt sees them.
     *
     * @throws OrderNotFound
     * @throws RuleViolation for a link that expired
     */
    public function forReceipt(string $receipt): OrderReturnsView
    {
        return $this->view($this->orders->byReceipt($receipt));
    }

    /**
     * @throws OrderNotFound
     * @throws RuleViolation       for a link that expired
     * @throws ReturnRuleViolation for an order not to return now, or items that cannot go back
     */
    public function request(string $receipt, RequestReturn $command): ReturnView
    {
        $order = $this->orders->byReceipt($receipt);

        // The order locked: a request sent twice makes one return, the second finding the items held already.
        return $this->orders->whileLocked($order->number, fn(): ReturnView => $this->requested($this->orders->inCustomerWords($order->number), $command));
    }

    /**
     * @throws ReturnRuleViolation for an order not to return now, or items that cannot go back
     */
    private function requested(OrderView $order, RequestReturn $command): ReturnView
    {
        if (!$this->accepting($order)) {
            throw new ReturnRuleViolation('This order cannot be returned now.', 'orillacart_return_not_accepted');
        }
        $left = $this->returnable($order);
        $items = [];
        foreach ($command->items as $item) {
            \assert($item instanceof ReturnItem);
            $items[$item->line] = ($items[$item->line] ?? 0) + $item->quantity;
        }
        foreach ($items as $line => $quantity) {
            if ($quantity > ($left[$line] ?? 0)) {
                throw new ReturnRuleViolation('%1$d of "%2$s" can go back.', 'orillacart_invalid_return_items', values: [$left[$line] ?? 0, $order->lineAt($line)->name ?? (string) ($line + 1)]);
            }
        }
        ksort($items);
        if ($this->settings->current()->freeItemsOnReturn === FreeItemsOnReturn::ComeBack->value) {
            foreach ($this->amounts->unearned($order, $items) as $position => $units) {
                throw new ReturnRuleViolation('Send back %1$d of "%2$s" too: it came free with the items you return.', 'orillacart_return_free_items', values: [$units, $order->lines[$position]->name]);
            }
        }
        $items = $this->amounts->withCharges($order, $items);
        $return = new ItemReturn($order->number, $items, ReturnReason::from($command->reason), $command->comment, $this->clock->now());
        $this->announced($return);
        // The shop reads the items in its own words, the customer in theirs (design 51).
        $this->orders->needsAttention($order->number, \sprintf('The customer asks to return %s: %s.%s', self::listed($this->orders->order($order->number), $items), strtolower((string) $return->reason()->label()), $return->comment() === '' ? '' : ' "' . $return->comment() . '"'));

        return $this->returnView($order, $return);
    }

    /**
     * The order a consumer withdraws from, found by its number and the email it was placed with, and what of it
     * they may withdraw from: every item not refunded or returned already, delivered or not.
     *
     * @throws WithdrawalOrderNotFound for no order with that number and email, said the same either way
     * @throws ReturnRuleViolation for an order that is closed
     */
    public function withdrawable(FindWithdrawableOrder $command): WithdrawableOrderView
    {
        $order = $this->ordered($command->number, $command->email);
        $lines = [];
        foreach ($this->withdrawableItems($order) as $line => $quantity) {
            $lines[] = ['line' => $line, 'name' => $order->lineAt($line)->name ?? '', 'quantity' => $quantity];
        }

        return new WithdrawableOrderView($order->number, $order->placedAt, $lines);
    }

    /**
     * Records a consumer's withdrawal, as the law's withdrawal function asks: in time whenever it is sent within
     * the period, so it is taken as it comes and the shop judges it; it holds the items as a return does, the order
     * needs the shop's attention, and the consumer is told at once what they declared and when.
     *
     * @throws WithdrawalOrderNotFound
     * @throws ReturnRuleViolation     for an order that is closed, or items it does not have left
     */
    public function withdraw(DeclareWithdrawal $command): WithdrawalView
    {
        // "All" is the items left out, never an empty list: a list emptied by mistake withdraws from nothing.
        if ($command->items === []) {
            throw new ReturnRuleViolation('Choose at least one item to withdraw from, or leave the items out to withdraw from the whole order.', 'orillacart_no_withdrawal_items');
        }
        $order = $this->ordered($command->number, $command->email);

        return $this->orders->whileLocked($order->number, function () use ($command, $order): WithdrawalView {
            $order = $this->orders->inCustomerWords($order->number);
            $left = $this->withdrawableItems($order);
            $items = [];
            foreach ($command->items ?? [] as $item) {
                \assert($item instanceof ReturnItem);
                $items[$item->line] = ($items[$item->line] ?? 0) + $item->quantity;
            }
            foreach ($items as $line => $quantity) {
                if ($quantity > ($left[$line] ?? 0)) {
                    throw new ReturnRuleViolation('%1$d of "%2$s" are left to withdraw from.', 'orillacart_invalid_return_items', values: [$left[$line] ?? 0, $order->lineAt($line)->name ?? (string) ($line + 1)]);
                }
            }
            // The items left out: the whole contract.
            $items = $command->items === null ? $left : array_filter($items, static fn(int $quantity): bool => $quantity > 0);
            if ($items === []) {
                throw new ReturnRuleViolation('Nothing of this order is left to withdraw from.', 'orillacart_nothing_to_withdraw');
            }
            $items = $this->amounts->withCharges($order, $items);
            // In time by when it was declared, though the items may be named later, from the emailed link.
            $now = $command->declaredAt ?? $this->clock->now();
            $itemsNamedAt = $command->itemsNamedAt !== null && $command->itemsNamedAt->getTimestamp() > $now->getTimestamp() ? $command->itemsNamedAt->format(DATE_ATOM) : null;
            $name = trim($command->name);
            $confirmation = trim($command->confirmationEmail);
            $return = new ItemReturn($order->number, $items, ReturnReason::Withdrawal, \sprintf('Declared by %s on %s; confirmation to %s.', $name, $now->format(DATE_ATOM), $confirmation), $now);
            if (!$command->proven) {
                $return->awaitProof();
            }
            $this->announced($return);
            $this->orders->needsAttention($order->number, \sprintf('The customer withdrew from %s (declared by %s on %s).%s', self::listed($this->orders->order($order->number), $items), $name, $now->format('Y-m-d H:i T'), $command->proven ? '' : ' ' . self::UNPROVEN));
            $listed = [];
            foreach ($items as $line => $quantity) {
                $listed[] = ['name' => $order->lineAt($line)->name ?? '', 'quantity' => $quantity];
            }
            // The acknowledgement goes out from a job, not from inside the order's lock: a slow mail server holds
            // no order up, and the mail goes only once the withdrawal is saved.
            $this->jobs->push(SendWithdrawalAcknowledgements::TYPE, ['order' => $order->number, 'return' => $return->id(), 'name' => $name, 'confirmation' => $confirmation, 'declared_at' => $now->format(DATE_ATOM), 'items_named_at' => $itemsNamedAt]);

            return new WithdrawalView($order->number, $name, $confirmation, $listed, $now->format(DATE_ATOM), $itemsNamedAt);
        });
    }

    /**
     * The withdrawal filed for the order as declared at that moment, as its customer sees it; null for none.
     *
     * @throws OrderNotFound
     */
    public function withdrawalOf(int $number, \DateTimeImmutable $declaredAt): ?ReturnView
    {
        $return = $this->declaredAt($number, $declaredAt);

        return $return === null ? null : $this->returnView($this->orders->inCustomerWords($number), $return);
    }

    /**
     * The order's customer says whether the withdrawal declared at that moment is theirs. The shop is told; nothing is
     * refused or refunded by it, and a withdrawal not confirmed counts all the same.
     *
     * @throws OrderNotFound
     */
    public function withdrawalIsTheirs(int $number, \DateTimeImmutable $declaredAt, bool $theirs): void
    {
        $this->orders->whileLocked($number, function () use ($number, $declaredAt, $theirs): void {
            $return = $this->declaredAt($number, $declaredAt, true);
            if ($return !== null) {
                if (!$return->said($theirs ? WithdrawalProof::Given : WithdrawalProof::Denied)) {
                    return;
                }
                $this->returns->save($return);
            }
            $when = $declaredAt->format('Y-m-d H:i T');
            if ($theirs) {
                $this->orders->note($number, \sprintf('The customer confirmed by email that the withdrawal of %s is theirs.', $when), false);
            } else {
                $this->orders->needsAttention($number, \sprintf('The customer says they did not send the withdrawal of %s. Ask them before you act on it.', $when));
            }
        });
    }

    private function declaredAt(int $number, \DateTimeImmutable $at, bool $lock = false): ?ItemReturn
    {
        return array_find(
            $this->returns->forOrder($number, $lock),
            static fn(ItemReturn $return): bool => $return->reason() === ReturnReason::Withdrawal && $return->requestedAt()->getTimestamp() === $at->getTimestamp(),
        );
    }

    /**
     * @throws WithdrawalOrderNotFound the same for a number that is not an order and an email that is not its
     * @throws ReturnRuleViolation for an order closed: cancelled, failed or refunded
     */
    private function ordered(int $number, string $email): OrderView
    {
        try {
            $order = $this->orders->inCustomerWords($number);
        } catch (OrderNotFound) {
            $order = null;
        }
        if ($order === null || strcasecmp($order->email, trim($email)) !== 0) {
            throw new WithdrawalOrderNotFound();
        }
        if (\in_array($order->status, self::CLOSED, true)) {
            throw new ReturnRuleViolation('This order is closed: there is nothing to withdraw from.', 'orillacart_order_closed');
        }

        return $order;
    }

    /**
     * What may be withdrawn from: every line's items, shipped or not, less those refunded and those a return holds.
     *
     * @return array<int, int> quantities by line position
     */
    private function withdrawableItems(OrderView $order): array
    {
        $left = [];
        foreach ($order->lines as $position => $line) {
            \assert($line instanceof OrderLineView);
            $left[$position] = $line->quantity - $line->refundedQuantity;
        }
        foreach ($this->returns->forOrder($order->number) as $return) {
            if ($return->status()->holdsItems()) {
                foreach ($return->items() as $position => $quantity) {
                    $left[$position] = ($left[$position] ?? 0) - $quantity;
                }
            }
        }

        return array_filter($left, static fn(int $quantity): bool => $quantity > 0);
    }

    /**
     * @throws ReturnNotFound
     * @throws ReturnRuleViolation for a return answered already
     */
    public function approve(int $id, AnswerReturn $command, ?int $userId): ReturnView
    {
        return $this->changing($id, function (ItemReturn $return, OrderView $order) use ($command, $userId): void {
            $return->approve($command->answer, $this->clock->now());
            $this->announced($return);
            // The customer reads the note: the items in their words (design 51).
            $this->orders->addNote($order->number, new AddOrderNote(trim($this->translations->text(Text::of('Your return of %1$s is approved. %2$s', self::listed($this->orders->inCustomerWords($order->number), $return->items()), $return->answer()))), true), $userId);
        });
    }

    /**
     * @throws ReturnNotFound
     * @throws ReturnRuleViolation for a return answered already, or no reason given
     */
    public function refuse(int $id, AnswerReturn $command, ?int $userId): ReturnView
    {
        return $this->changing($id, function (ItemReturn $return, OrderView $order) use ($command, $userId): void {
            $return->refuse($command->answer, $this->clock->now());
            $this->announced($return);
            $this->orders->addNote($order->number, new AddOrderNote($this->translations->text(Text::of('Your return of %1$s is refused: %2$s', self::listed($this->orders->inCustomerWords($order->number), $return->items()), $return->answer())), true), $userId);
        });
    }

    /**
     * @throws ReturnNotFound
     * @throws ReturnRuleViolation for a return refused, or received already
     */
    public function receive(int $id, ?int $userId): ReturnView
    {
        return $this->changing($id, function (ItemReturn $return, OrderView $order) use ($userId): void {
            $return->receive($this->clock->now());
            $this->announced($return);
            $this->orders->addNote($order->number, new AddOrderNote(\sprintf('The returned %s came back.', self::listed($order, $return->items()))), $userId);
        });
    }

    /**
     * A change to a return, with its order locked and the return read again under the lock: two answers to it
     * sent at once are made one after the other, the second finding it answered.
     *
     * @param \Closure(ItemReturn, OrderView): void $change given the return and its order in the shop's words
     *
     * @param-immediately-invoked-callable $change
     *
     * @throws ReturnNotFound
     */
    private function changing(int $id, \Closure $change): ReturnView
    {
        $orderId = $this->get($id)->orderId();

        return $this->orders->whileLocked($orderId, function () use ($id, $orderId, $change): ReturnView {
            $return = $this->returns->find($id, true) ?? throw new ReturnNotFound($id);
            $order = $this->orders->order($orderId);
            $change($return, $order);

            return $this->returnView($order, $return);
        });
    }

    /**
     * Gives the money back for the items that came back, with their tax, through the payment provider when it
     * can; the items go back in stock.
     *
     * @throws ReturnNotFound
     * @throws ReturnRuleViolation for a return whose items did not come back
     * @throws RuleViolation       when the refund cannot be made, as the order says why
     */
    public function refund(int $id, RefundReturn $command, ?int $userId): ReturnView
    {
        $return = $this->get($id);
        $order = $this->orders->order($return->orderId());
        if ($return->status() !== ReturnStatus::Received) {
            throw new ReturnRuleViolation('Return %1$d is %2$s; its items are refunded once they came back.', 'orillacart_return_not_refundable', values: [$id, $return->status()->value]);
        }
        try {
            [$amount, $couponsTaken, $values] = $this->amounts->priced($order, $return->items(), $return->id());
            if ($amount->isZero()) {
                return $this->closeWithoutMoney($id, $order, $command, $values, $userId);
            }
            $refunds = $this->refunds->refund($order->number, new MakeRefund(
                (string) $amount,
                array_map(static fn(int $line, int $quantity): RefundLine => new RefundLine($line, $quantity), array_keys($return->items()), $return->items()),
                restock: $command->restock,
                reason: \sprintf('Return %d', $id),
                outside: $command->outside && !$command->storeCredit,
                storeCredit: $command->storeCredit,
            ), $userId, function (int $refundId) use ($id, $couponsTaken, $values): void {
                // With the refund, under the order's lock, the return takes it as its own: a second refund of the
                // return sent at the same time waits, finds it refunding, and is refused, undoing its refund.
                $return = $this->returns->find($id, true) ?? throw new ReturnNotFound($id);
                $return->refunding($refundId, $couponsTaken, $values);
                $this->returns->save($return);
            });
        } catch (PaymentRuleViolation $e) {
            // The provider refused it, or did not answer: the return follows the refund it took (settle()), back to
            // received when the refund failed, refunded once a waiting one goes, rather than staying received with
            // its lines refunded under it.
            $this->settle($order->number);

            throw $e;
        }
        $refundId = $this->get($id)->refundId();
        if (array_filter($refunds->refunds, static fn(RefundView $refund): bool => $refund->id === $refundId) === []) {
            throw new \LogicException("Return {$id}'s refund was not recorded.");
        }
        // Refunded once the money went, under the order's lock in a transaction (settle()); a provider that sends it
        // later says so, and the return follows then. Before, it was marked refunded with no lock and no transaction.
        $this->settle($order->number);

        return $this->returnView($this->orders->order($order->number), $this->get($id));
    }

    /**
     * A return whose items cost nothing, such as a free item sent back alone where the shop does not share deals
     * out: the order counts them as back, in stock when the shop says so, and the return is done with no money and
     * no credit note.
     *
     * @param array<int, Money> $values what it gives back of each line's worth, by line position
     */
    private function closeWithoutMoney(int $id, OrderView $order, RefundReturn $command, array $values, ?int $userId): ReturnView
    {
        $this->orders->whileLocked($order->number, function () use ($id, $order, $command, $values, $userId): void {
            // Read again under the order's lock: a second click finds it refunded and is refused.
            $return = $this->returns->find($id, true) ?? throw new ReturnNotFound($id);
            $return->closedWithoutMoney($this->clock->now(), $values);
            $this->orderRefunds->refund($order->number, new RefundOrder(
                '0',
                array_map(static fn(int $line, int $quantity): RefundLine => new RefundLine($line, $quantity), array_keys($return->items()), $return->items()),
                restock: $command->restock,
                reason: \sprintf('Return %d', $id),
            ), 'with no money: the items cost nothing', $userId, false);
            $this->announced($return);
        });

        return $this->returnView($this->orders->order($order->number), $this->get($id));
    }

    /**
     * Returns whose refund the provider was sending, or did not answer: refunded once it went, back to received when
     * it failed or was given up, for the shop to refund again; left as they are while it waits.
     */
    public function settle(int $orderId): void
    {
        // Asked without reading the returns: most orders have none waiting, and a view asks each time it is read.
        if (!$this->returns->refunding($orderId)) {
            return;
        }
        // The change in a transaction of its own, under the order's lock, the returns locked at their first read
        // (PLAN 1127): a view read them, then changed them unlocked, beside a refund that changed them too.
        $this->orders->whileLocked($orderId, function () use ($orderId): void {
            $refunding = array_filter($this->returns->forOrder($orderId, true), static fn(ItemReturn $return): bool => $return->status() === ReturnStatus::Refunding);
            if ($refunding === []) {
                return;
            }
            $refunds = [];
            foreach ($this->refunds->forOrder($orderId)->refunds as $refund) {
                $refunds[$refund->id] = $refund;
            }
            foreach ($refunding as $return) {
                $refund = $refunds[$return->refundId() ?? 0] ?? null;
                if ($refund?->status === 'done') {
                    $return->refunded($refund->settledAt === null ? $this->clock->now() : ShopTime::kept($refund->settledAt));
                    $this->announced($return);
                } elseif ($refund === null || $refund->status === 'failed') {
                    $return->refundFailed();
                    $this->returns->save($return);
                    $this->orders->addNote($orderId, new AddOrderNote(\sprintf('The refund of return %d did not go through%s: refund it again.', $return->id(), $refund?->error === null ? '' : ' (' . $refund->error . ')')), null);
                }
            }
        });
    }

    private function view(OrderView $order): OrderReturnsView
    {
        // The change first, in its own locked transaction; then the read.
        $this->settle($order->number);
        $until = $this->until($order);
        $left = $this->returnable($order);

        return new OrderReturnsView(
            $this->accepting($order) && $left !== [],
            $until?->format('Y-m-d'),
            array_map(static fn(int $line, int $quantity): ReturnedItemView => new ReturnedItemView($line, $order->lineAt($line)->name ?? '', $quantity), array_keys($left), $left),
            array_map(fn(ItemReturn $return): ReturnView => $this->returnView($order, $return), $this->returns->forOrder($order->number)),
        );
    }

    /** The last moment the customer may ask: the window's last day, in full. */
    private function until(OrderView $order): ?\DateTimeImmutable
    {
        $days = $this->settings->current()->returnDays;
        if ($days === null || $order->fulfilledAt === null) {
            return null;
        }

        return ShopTime::kept($order->fulfilledAt)->modify("+{$days} days");
    }

    private function accepting(OrderView $order): bool
    {
        $until = $this->until($order);

        // Paid: an order paid on delivery that never was has no money to give back.
        return $until !== null && $order->paidAt !== null && !\in_array($order->status, self::CLOSED, true) && $this->clock->now() <= $until;
    }

    /**
     * What may still go back of each line that shipped: its items, less those refunded and those a return holds.
     *
     * @return array<int, int> quantities by line position, only those with some
     */
    private function returnable(OrderView $order): array
    {
        $left = [];
        foreach ($order->lines as $position => $line) {
            \assert($line instanceof OrderLineView);
            if ($line->ships) {
                $left[$position] = $line->quantity - $line->refundedQuantity;
            }
        }
        foreach ($this->returns->forOrder($order->number) as $return) {
            if ($return->status()->holdsItems()) {
                foreach ($return->items() as $position => $quantity) {
                    $left[$position] = ($left[$position] ?? 0) - $quantity;
                }
            }
        }

        return array_filter($left, static fn(int $quantity): bool => $quantity > 0);
    }

    private function returnView(OrderView $order, ItemReturn $return): ReturnView
    {
        $items = $return->items();

        return new ReturnView(
            $return->id(),
            $return->status()->value,
            array_map(static fn(int $line, int $quantity): ReturnedItemView => new ReturnedItemView($line, $order->lineAt($line)->name ?? '', $quantity, $order->downloadsAt($line), $order->withdrawalLostAt($line)), array_keys($items), $items),
            $return->reason()->value,
            $return->reason()->label(),
            $return->comment(),
            $return->answer(),
            (string) $this->amounts->amount($order, $items, $return->id()),
            $return->requestedAt()->format(\DATE_ATOM),
            $return->answeredAt()?->format(\DATE_ATOM),
            $return->receivedAt()?->format(\DATE_ATOM),
            $return->refundedAt()?->format(\DATE_ATOM),
            $return->proof()?->value,
        );
    }

    /**
     * "2 × Lamp, 1 × Shade".
     *
     * @param array<int, int> $items quantities by line position
     */
    private static function listed(OrderView $order, array $items): string
    {
        return implode(', ', array_map(static fn(int $line, int $quantity): string => \sprintf('%d × %s', $quantity, $order->lineAt($line)->name ?? (string) ($line + 1)), array_keys($items), $items));
    }

    /** Saves a return whose status changed and announces it, in the change's transaction. */
    private function announced(ItemReturn $return): void
    {
        $this->returns->save($return);
        $this->events->dispatch(new ReturnStatusChanged($return->orderId(), $return->id(), $return->status(), $return->items()));
    }

    private function get(int $id): ItemReturn
    {
        return $this->returns->find($id) ?? throw new ReturnNotFound($id);
    }
}
