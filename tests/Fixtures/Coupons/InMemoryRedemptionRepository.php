<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Coupons;

use OrillaCart\Coupons\Domain\CouponRedemption;
use OrillaCart\Coupons\Domain\RedemptionRepository;
use OrillaCart\Shared\Domain\EmailAddress;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryRedemptionRepository implements RedemptionRepository
{
    /** @var list<CouponRedemption> */
    public array $redemptions = [];

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function countByCustomer(int|array $couponIds, ?int $customerId, string $email, bool $current = false): int
    {
        $email = EmailAddress::key($email);
        if ($current) {
            // A locking read, as the real one's: in a transaction only.
            $this->transactions?->requireOpen();
        }

        return \count(array_filter($this->redemptions, static function (CouponRedemption $redemption) use ($couponIds, $customerId, $email): bool {
            $customer = new \ReflectionProperty(CouponRedemption::class, 'customerId');
            $stored = new \ReflectionProperty(CouponRedemption::class, 'email');

            return \in_array($redemption->couponId(), (array) $couponIds, true) && (($email !== '' && $stored->getValue($redemption) === $email) || ($customerId !== null && $customer->getValue($redemption) === $customerId));
        }));
    }

    /** @var list<array{?int, string}> the turns at first orders taken */
    public array $turns = [];

    public function takeFirstOrderTurn(?int $customerId, string $email): void
    {
        $email = EmailAddress::key($email);
        // The turn is a row's lock, held until the transaction ends, taken in the same order as the real one's.
        $who = array_values(array_filter([$customerId === null ? '' : "customer:{$customerId}", $email === '' ? '' : "email:{$email}"], static fn(string $key): bool => $key !== ''));
        sort($who);
        foreach ($who as $key) {
            $this->transactions?->locked("turn:{$key}");
        }
        $this->turns[] = [$customerId, $email];
    }

    public function ofOrder(int $orderId): array
    {
        return array_values(array_filter($this->redemptions, static fn(CouponRedemption $redemption): bool => $redemption->orderId() === $orderId));
    }

    public function orderIds(?array $couponIds = null): array
    {
        $ids = [];
        foreach ($this->redemptions as $redemption) {
            if ($couponIds === null || \in_array($redemption->couponId(), $couponIds, true)) {
                $ids[$redemption->orderId()] = true;
            }
        }

        return array_keys($ids);
    }

    public function save(CouponRedemption $redemption): void
    {
        MappedKeys::refuseDuplicate($redemption, $this->redemptions);
        if (!\in_array($redemption, $this->redemptions, true)) {
            $this->redemptions[] = $redemption;
        }
    }

    public function delete(CouponRedemption $redemption): void
    {
        $this->redemptions = array_values(array_filter($this->redemptions, static fn(CouponRedemption $kept): bool => $kept !== $redemption));
    }

    public function forgetCustomer(int $customerId): void
    {
        $customer = new \ReflectionProperty(CouponRedemption::class, 'customerId');
        foreach ($this->redemptions as $record) {
            if ($customer->getValue($record) === $customerId) {
                $customer->setValue($record, null);
            }
        }
    }
}
