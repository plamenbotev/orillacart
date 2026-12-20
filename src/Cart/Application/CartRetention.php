<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;

/**
 * How long a cart is kept: the browser's cookie lasts as long, and carts nobody changed for longer are deleted.
 */
final readonly class CartRetention
{
    /** Carts nobody changed for this long are deleted. */
    public const string KEEP_FOR = 'P30D';

    public function __construct(
        private CartRepository $carts,
        private ClockInterface $clock,
        private Transactions $transactions,
    ) {}

    /** KEEP_FOR in seconds: how long the browser keeps the cart's cookie. */
    public static function keepSeconds(): int
    {
        return new \DateTimeImmutable('@0')->add(new \DateInterval(self::KEEP_FOR))->getTimestamp();
    }

    /**
     * @return int how many carts were deleted
     */
    public function forgetAbandoned(): int
    {
        // A change, in a transaction as every change is (design 79).
        return $this->transactions->run(fn(): int => $this->carts->removeUnchangedSince($this->clock->now()->sub(new \DateInterval(self::KEEP_FOR))));
    }
}
