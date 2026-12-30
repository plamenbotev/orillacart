<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Coupons;

use OrillaCart\Coupons\Domain\Coupon;
use OrillaCart\Coupons\Domain\CouponRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryCouponRepository implements CouponRepository
{
    /** @var array<int, Coupon> */
    public array $coupons = [];
    private int $nextId = 1;

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function find(int $id): ?Coupon
    {
        $coupon = $this->coupons[$id] ?? null;

        return $coupon === null ? null : $this->read($coupon);
    }

    /** A coupon read without a lock, as the transactions keep it: locked later in the same one is refused (PLAN 1127). */
    private function read(Coupon $coupon): Coupon
    {
        $this->transactions?->read("coupon:{$coupon->id()}");

        return $coupon;
    }

    public function findByCodes(array $codes, bool $lock = false): array
    {
        if ($lock && $codes !== []) {
            $this->transactions?->requireOpen();
        }
        $found = [];
        foreach ($this->coupons as $coupon) {
            // As MySQL's _ci collation compares the codes: accents and letter case aside.
            if (array_filter($codes, static fn(string $code): bool => MappedKeys::same($code, $coupon->code())) !== []) {
                $found[$coupon->code()] = $coupon;
            }
        }
        if ($lock) {
            // Locked in the order of their ids, as the real query orders them.
            $ids = array_map(static fn(Coupon $coupon): int => $coupon->id(), $found);
            sort($ids);
            foreach ($ids as $id) {
                $this->transactions?->locked("coupon:{$id}");
            }

            return $found;
        }

        return array_map($this->read(...), $found);
    }

    public function search(?string $search, int $page, int $perPage, bool $automatic = false): array
    {
        // As the database's LIKE finds it, in the code or the description; nothing to search for finds all but those add-ons made.
        $search = $search === null ? '' : trim($search);
        $found = array_values(array_filter(array_reverse($this->coupons), static fn(Coupon $coupon): bool => $coupon->isAutomatic() === $automatic
            && ($search === '' ? $coupon->madeBy() === null : (MappedKeys::contains($coupon->code(), $search) || MappedKeys::contains($coupon->description(), $search)))));

        return [\array_slice($found, ($page - 1) * $perPage, $perPage), \count($found)];
    }

    public function automaticCodes(): array
    {
        return array_values(array_map(static fn(Coupon $coupon): string => $coupon->code(), array_filter($this->coupons, static fn(Coupon $coupon): bool => $coupon->isAutomatic() && $coupon->terms()->active)));
    }

    public function automatic(): array
    {
        return array_map($this->read(...), array_values(array_filter($this->coupons, static fn(Coupon $coupon): bool => $coupon->isAutomatic() && $coupon->terms()->active)));
    }

    public function advertised(): array
    {
        return array_map($this->read(...), array_values(array_filter($this->coupons, static fn(Coupon $coupon): bool => $coupon->isAdvertised() && $coupon->terms()->active)));
    }

    public function codesOf(array $ids): array
    {
        $codes = [];
        foreach ($ids as $id) {
            if (isset($this->coupons[$id])) {
                $codes[$id] = $this->coupons[$id]->code();
            }
        }

        return $codes;
    }

    public function firstOrderOnlyIds(): array
    {
        return array_values(array_map(static fn(Coupon $coupon): int => $coupon->id(), array_filter($this->coupons, static fn(Coupon $coupon): bool => $coupon->terms()->firstOrderOnly)));
    }

    public function save(Coupon $coupon): void
    {
        $this->transactions?->written('A coupon');
        MappedKeys::refuseDuplicate($coupon, $this->coupons);
        $id = new \ReflectionProperty(Coupon::class, 'id');
        if ($id->getValue($coupon) === null) {
            $id->setValue($coupon, $this->nextId++);
        }
        $this->coupons[$coupon->id()] = $coupon;
    }

    public function delete(Coupon $coupon): void
    {
        $this->transactions?->written('A coupon');
        unset($this->coupons[$coupon->id()]);
    }
}
