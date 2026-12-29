<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\ProviderId;
use OrillaCart\Shared\Domain\References;

/**
 * Money given back for an order: how, how much, for which items, and what the provider called it. A refund
 * through a provider is saved as pending before the provider is asked, so a refund it took while the shop
 * crashed or timed out is never lost, nor sent twice.
 */
#[ORM\Entity]
#[ORM\Table(name: 'refunds')]
#[ORM\Index(name: 'refund_order', columns: ['order_id'])]
#[ORM\Index(name: 'refund_open', columns: ['status', 'checked_at'])]
#[ORM\UniqueConstraint(name: 'refund_reference', columns: ['gateway', 'provider_reference'])]
class Refund
{
    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'decimal', precision: Money::PRECISION, scale: Money::DECIMALS)]
    private string $amount;

    #[ORM\Column(length: 20, enumType: RefundStatus::class)]
    private RefundStatus $status;

    #[ORM\Column(length: ProviderId::LENGTH, nullable: true)]
    private ?string $providerReference = null;

    /** The provider's answer when it refused, or could not be reached. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $error = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $settledAt = null;

    /** When the shop last asked the provider how it stands, for one still waiting or on its way (PLAN 1081). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $checkedAt = null;

    /**
     * The id the provider gets each time, kept as it was first sent; none for a refund sent before ids carried the
     * site's mark, which keeps the id it was sent with (idempotencyKey()).
     */
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $requestKey = null;

    /** The tax inside the amount, once the order recorded the refund. */
    #[ORM\Column(type: 'decimal', precision: Money::PRECISION, scale: Money::DECIMALS, options: ['default' => '0.0000'])]
    private string $tax = '0';

    /** @var list<array{name: string, percent: string, amount: string, code?: string}> the tax by the order's rates */
    #[ORM\Column(type: 'json')]
    private array $taxes = [];

    /**
     * What a refund of items the shop made outside a return kept back of the coupons whose least order what was
     * kept no longer met; less than nothing when it gave back what earlier refunds kept. The returns' to count
     * (ReturnAmounts), as a return keeps its own (PLAN 1157).
     */
    #[ORM\Column(type: 'decimal', precision: Money::PRECISION, scale: Money::DECIMALS, options: ['default' => '0.0000'])]
    private string $couponsTaken = '0';

    /** The customer was erased while the refund was open: its reason goes once it settles (forgetWords()). */
    #[ORM\Column(options: ['default' => false])]
    private bool $reasonGoes = false;

    /**
     * @param array<int, int> $quantities items it covers, by order line position
     */
    public function __construct(
        #[ORM\Column]
        #[References('orders')]
        private int $orderId,
        #[ORM\Column(nullable: true)]
        private ?int $paymentId,
        #[ORM\Column(length: 40, nullable: true)]
        private ?string $gateway,
        #[ORM\Column(length: 20, enumType: RefundMethod::class)]
        private RefundMethod $method,
        Money $amount,
        #[ORM\Column(length: 3)]
        private string $currency,
        #[ORM\Column(type: 'json')]
        private array $quantities,
        #[ORM\Column]
        private bool $shipping,
        #[ORM\Column]
        private bool $restock,
        #[ORM\Column(type: 'text')]
        private string $reason,
        #[ORM\Column(nullable: true)]
        private ?int $userId,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        if ($amount->isNegative() || $amount->isZero()) {
            throw new PaymentRuleViolation('A refund is for more than nothing.', 'orillacart_invalid_refund_amount');
        }
        $this->amount = $amount->toFixed();
        $this->status = $method === RefundMethod::Provider ? RefundStatus::Pending : RefundStatus::Done;
        if ($this->status === RefundStatus::Done) {
            $this->settledAt = $createdAt;
        }
    }

    /** Money of a payment given back, for no items, shipping or stock in particular. */
    public static function ofPayment(Payment $payment, Money $amount, RefundMethod $method, string $reason, ?int $userId, \DateTimeImmutable $at): self
    {
        return new self($payment->orderId(), $payment->id(), $payment->gateway(), $method, $amount, $payment->currency(), [], false, false, $reason, $userId, $at);
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('The refund has no id until it is saved.');
    }

    public function orderId(): int
    {
        return $this->orderId;
    }

    public function paymentId(): ?int
    {
        return $this->paymentId;
    }

    public function gateway(): ?string
    {
        return $this->gateway;
    }

    public function method(): RefundMethod
    {
        return $this->method;
    }

    public function amount(): Money
    {
        return Money::of($this->amount);
    }

    public function tax(): Money
    {
        return Money::of($this->tax);
    }

    /** @return list<array{name: string, percent: string, amount: string, code?: string}> */
    public function taxes(): array
    {
        return $this->taxes;
    }

    /**
     * The order recorded the refund and says what tax it gave back.
     *
     * @param list<array{name: string, percent: string, amount: string, code?: string}> $taxes
     */
    public function taxed(Money $tax, array $taxes): void
    {
        $this->tax = $tax->toFixed();
        $this->taxes = $taxes;
    }

    public function couponsTaken(): Money
    {
        return Money::of($this->couponsTaken);
    }

    /** What of the items' worth it kept back for the coupons they no longer earn: set as it is made, before it is saved. */
    public function keptForCoupons(Money $taken): void
    {
        $this->couponsTaken = $taken->toFixed();
    }

    public function currency(): string
    {
        return $this->currency;
    }

    /** @return array<int, int> */
    public function quantities(): array
    {
        $quantities = [];
        foreach ($this->quantities as $position => $quantity) {
            $quantities[(int) $position] = (int) $quantity;
        }

        return $quantities;
    }

    public function coversShipping(): bool
    {
        return $this->shipping;
    }

    public function restocks(): bool
    {
        return $this->restock;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    /**
     * The customer was erased: what staff wrote as the reason, and what the provider answered, may name them. The
     * provider must be asked for an open refund in the same words each time, so that one keeps its reason until it
     * settles.
     */
    public function forgetWords(): void
    {
        $this->error = null;
        $this->reasonGoes = $this->isOpen();
        if (!$this->reasonGoes) {
            $this->reason = '';
        }
    }

    public function status(): RefundStatus
    {
        return $this->status;
    }

    public function providerReference(): ?string
    {
        return $this->providerReference;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function settledAt(): ?\DateTimeImmutable
    {
        return $this->settledAt;
    }

    /** The id the provider gets each time, so it refunds once however often it is asked. */
    public function idempotencyKey(): string
    {
        return $this->requestKey ?? 'orillacart-refund-' . $this->id();
    }

    /**
     * Names the id it is sent under with the site's mark, before it is first sent: a copy of the shop on the same
     * provider account, whose refund of this number is another, never gets this one's answer. Once only: a refund
     * is never sent under a second id.
     */
    public function sentFrom(string $site): void
    {
        $this->requestKey ??= mb_substr("orillacart-{$site}-refund-{$this->id()}", 0, 100);
    }

    /**
     * @return bool false when it was settled before
     */
    public function complete(string $providerReference, \DateTimeImmutable $at): bool
    {
        $reference = self::reference($providerReference);
        if (!$this->isOpen()) {
            return false;
        }
        $this->status = RefundStatus::Done;
        $this->providerReference = $reference ?? $this->providerReference;
        $this->error = null;
        $this->settledOn($at);

        return true;
    }

    /**
     * The provider took it, to finish later.
     *
     * @return bool false when it was accepted or settled before
     */
    public function accept(string $providerReference): bool
    {
        $reference = self::reference($providerReference);
        if ($this->status !== RefundStatus::Pending) {
            return false;
        }
        $this->status = RefundStatus::Accepted;
        $this->providerReference = $reference;
        $this->error = null;

        return true;
    }

    /** Sent and not finished: waiting for the provider's answer, or for the money it accepted to send. */
    public function isOpen(): bool
    {
        return \in_array($this->status, [RefundStatus::Pending, RefundStatus::Accepted], true);
    }

    /** The shop asked the provider about it: it goes behind the others the hourly check takes. */
    public function checked(\DateTimeImmutable $at): void
    {
        $this->checkedAt = $at;
    }

    /** The provider could not be reached: it stays pending, to try again. */
    public function unanswered(string $error): void
    {
        if ($this->status === RefundStatus::Pending) {
            $this->error = $error;
        }
    }

    public function fail(string $error, \DateTimeImmutable $at): bool
    {
        if (!$this->isOpen()) {
            return false;
        }
        $this->status = RefundStatus::Failed;
        $this->error = $error;
        $this->settledOn($at);

        return true;
    }

    private function settledOn(\DateTimeImmutable $at): void
    {
        $this->settledAt = $at;
        if ($this->reasonGoes) {
            $this->reason = '';
            $this->reasonGoes = false;
        }
    }

    /** For a refund made at the provider: its id there. */
    public function refer(string $providerReference): void
    {
        $this->providerReference = self::reference($providerReference);
    }

    /**
     * A gateway that names no reference gives none: stored as none, as (gateway, reference) is unique and
     * RefundsPayments promises no reference, let alone a unique one.
     */
    private static function reference(string $providerReference): ?string
    {
        $providerReference = trim($providerReference);

        return $providerReference === '' ? null : ProviderId::kept($providerReference);
    }
}
