<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Ordering\Application\Dto\OrderQuery;
use OrillaCart\Ordering\Application\Dto\OrderSummaryView;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Returns\Application\Dto\AnswerWithdrawal;
use OrillaCart\Returns\Application\Dto\ConfirmWithdrawal;
use OrillaCart\Returns\Application\Dto\CustomerOrderView;
use OrillaCart\Returns\Application\Dto\DeclareWithdrawal;
use OrillaCart\Returns\Application\Dto\FindWithdrawableOrder;
use OrillaCart\Returns\Application\Dto\OpenWithdrawal;
use OrillaCart\Returns\Application\Dto\ReturnedItemView;
use OrillaCart\Returns\Application\Dto\SendWithdrawal;
use OrillaCart\Returns\Application\Dto\SentWithdrawalView;
use OrillaCart\Returns\Application\Dto\WithdrawableOrderView;
use OrillaCart\Returns\Application\Dto\WithdrawalView;
use OrillaCart\Returns\Domain\ReturnRuleViolation;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Shared\Security\Signatures;
use Psr\Clock\ClockInterface;

/**
 * The withdrawal function as anyone reaches it. Declared by an order's number and email, a withdrawal is taken at
 * once, and answered the same whatever they are (an order or none, open or closed): a job files it
 * (FileDeclaredWithdrawal), and the email that confirms it says what became of it.
 *
 * The number and the email prove nobody, so the acknowledgement, which goes to the order's own address, brings a link
 * to say whether the withdrawal is theirs, and for a part of an order to name the items: only the order's logged-in
 * customer and whoever has its mail see them. The withdrawal counts without the link too. It keeps the moment of the declaration, so
 * the time until it is followed does not count against the withdrawal period, and works for VALID_DAYS, as often as
 * needed while items are left.
 */
final readonly class WithdrawalRequests
{
    /** The job that acknowledges a withdrawal from part of an order, with the link (SendWithdrawalLink). */
    public const string LINK_JOB = 'mail.withdrawal_link';
    /** The job that tells of a declaration no order was found for (SendUnmatchedWithdrawal). */
    public const string UNMATCHED_JOB = 'mail.withdrawal_unmatched';
    public const int VALID_DAYS = 7;
    /** How many of their latest orders a customer is offered. */
    private const int OFFERED = 20;
    private const string SIGNATURE = 'withdrawal-link';

    public function __construct(
        private Returns $returns,
        private OrderService $orders,
        private Signatures $signatures,
        private Jobs $jobs,
        private ClockInterface $clock,
        private Languages $languages,
    ) {}

    /**
     * Takes a consumer's declaration, to be filed and confirmed by email.
     *
     * @param bool $mayMail whether the address may have one more of these emails today, so declaring is no way to
     *                      flood it; the declaration is filed either way
     */
    public function declare(SendWithdrawal $command, bool $mayMail = true): SentWithdrawalView
    {
        $now = $this->clock->now();
        $name = trim($command->name);
        $email = trim($command->email);
        $part = $command->part === null ? null : trim($command->part);
        $this->jobs->push(FileDeclaredWithdrawal::TYPE, ['order' => $command->number, 'email' => $email, 'name' => $name, 'part' => $part, 'declared_at' => $now->getTimestamp(), 'mail' => $mayMail, 'locale' => $this->languages->current()]);

        return new SentWithdrawalView($command->number, $name, $email, $part, $now->format(\DATE_ATOM));
    }

    /**
     * The logged-in customer's latest orders that are not closed, for them to choose the one they withdraw from.
     *
     * @return list<CustomerOrderView>
     */
    public function ordersOf(int $customerId): array
    {
        $open = implode(',', array_column(array_filter(OrderStatus::cases(), static fn(OrderStatus $status): bool => !$status->isClosed()), 'value'));
        $orders = $this->orders->orders(new OrderQuery(status: $open, customerId: $customerId, perPage: self::OFFERED))->orders;

        return array_map(static fn(OrderSummaryView $order): CustomerOrderView => new CustomerOrderView($order->number, $order->placedAt), $orders);
    }

    /** A token for the logged-in customer's own order, declared now; null for an order that is not theirs. */
    public function tokenFor(int $customerId, int $number): ?string
    {
        try {
            $order = $this->orders->customerOrder($customerId, $number);
        } catch (OrderNotFound) {
            return null;
        }

        return $this->token($order->number, $order->email, $this->clock->now()->getTimestamp());
    }

    /**
     * What of the order the link opens is left to withdraw from.
     *
     * @throws NotFound            for a link that does not work (any more)
     * @throws ReturnRuleViolation     for an order closed since
     */
    public function withdrawable(OpenWithdrawal $command): WithdrawableOrderView
    {
        [$number, $email, $declaredAt] = $this->open($command->token);
        $order = $this->returns->withdrawable(new FindWithdrawableOrder($number, $email));
        $filed = $this->returns->withdrawalOf($number, $declaredAt);

        return $filed === null ? $order : new WithdrawableOrderView(
            $order->number,
            $order->placedAt,
            $order->lines,
            array_map(static fn(ReturnedItemView $item): array => ['name' => $item->name, 'quantity' => $item->quantity], $filed->items),
            $filed->proof,
        );
    }

    /**
     * Records the withdrawal from the order the link opens, as declared when the link says.
     *
     * @throws NotFound            for a link that does not work (any more)
     * @throws ReturnRuleViolation     for an order closed since, or items it does not have left
     */
    public function withdraw(ConfirmWithdrawal $command): WithdrawalView
    {
        [$number, $email, $askedAt] = $this->open($command->token);

        return $this->returns->withdraw(new DeclareWithdrawal($number, $email, $command->name, $command->confirmationEmail, $command->items, $askedAt, $this->clock->now()));
    }

    /**
     * Whether the withdrawal the link acknowledged is theirs, as whoever reads the order's mail says.
     *
     * @throws NotFound for a link that does not work (any more)
     */
    public function answer(AnswerWithdrawal $command): void
    {
        [$number, , $declaredAt] = $this->open($command->token);
        $this->returns->withdrawalIsTheirs($number, $declaredAt, $command->mine);
    }

    /** The token of an order's link, signed for its number, its email and when it was declared. */
    public function token(int $number, string $email, int $askedAt): string
    {
        return "{$number}.{$askedAt}." . $this->signatures->sign(self::SIGNATURE, self::signed($number, $email, $askedAt));
    }

    /**
     * @return array{int, string, \DateTimeImmutable} the order's number and email, and when the withdrawal was declared
     *
     * @throws NotFound for a link that is not one the shop made, or is too old
     */
    private function open(#[\SensitiveParameter] string $token): array
    {
        $parts = explode('.', $token, 3);
        if (\count($parts) !== 3 || preg_match('/^\d{1,18}$/D', $parts[0]) !== 1 || preg_match('/^\d{1,12}$/D', $parts[1]) !== 1) {
            throw self::badLink();
        }
        [$number, $askedAt] = [(int) $parts[0], (int) $parts[1]];
        $age = $this->clock->now()->getTimestamp() - $askedAt;
        if ($age < 0 || $age > self::VALID_DAYS * 86400) {
            throw self::badLink();
        }
        try {
            $email = $this->orders->order($number)->email;
        } catch (OrderNotFound) {
            throw self::badLink();
        }
        if (!$this->signatures->verify(self::SIGNATURE, self::signed($number, $email, $askedAt), $parts[2])) {
            throw self::badLink();
        }

        return [$number, $email, new \DateTimeImmutable('@' . $askedAt)];
    }

    private static function badLink(): NotFound
    {
        return new NotFound('This link does not work any more: ask for a new one on the withdrawal page.', 'orillacart_withdrawal_link_invalid');
    }

    private static function signed(int $number, string $email, int $askedAt): string
    {
        return $number . ':' . mb_strtolower(trim($email)) . ':' . $askedAt;
    }
}
