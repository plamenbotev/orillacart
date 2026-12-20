<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Cart;

use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Domain\CartLine;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryCartRepository implements CartRepository
{
    /** @var array<int, Cart> */
    public array $carts = [];
    private int $nextCartId = 1;
    private int $nextLineId = 1;

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function find(int $id, bool $lock = false): ?Cart
    {
        return $this->seen($this->carts[$id] ?? null, $lock, $id);
    }

    /**
     * A cart read: locked, as SELECT … FOR UPDATE, or without a lock, as the transactions keep it: locked later in
     * the same one is refused (PLAN 1127).
     */
    private function seen(?Cart $cart, bool $lock, ?int $id = null): ?Cart
    {
        $id ??= $cart?->id();
        if ($lock) {
            $this->transactions?->requireOpen();
            if ($id !== null) {
                $this->transactions?->lockedFirst("cart:{$id}");
            }
        } elseif ($id !== null) {
            $this->transactions?->read("cart:{$id}");
        }

        return $cart;
    }

    public function findByToken(string $token, bool $lock = false): ?Cart
    {
        $hash = IssuedTokens::digest($token);
        foreach ($this->carts as $cart) {
            if (new \ReflectionProperty(Cart::class, 'tokenHash')->getValue($cart) === $hash) {
                return $this->seen($cart, $lock);
            }
        }

        return $lock ? $this->seen(null, true) : null;
    }

    public function findByRecoverToken(string $token, bool $lock = false): ?Cart
    {
        foreach ($this->carts as $cart) {
            if (new \ReflectionProperty(Cart::class, 'recoverHash')->getValue($cart) === IssuedTokens::digest($token)) {
                return $this->seen($cart, $lock);
            }
        }

        return $lock ? $this->seen(null, true) : null;
    }

    public function findByCustomer(int $customerId, bool $lock = false): ?Cart
    {
        // The one changed last, the newer of two changed at once, as the real query orders them.
        $found = null;
        foreach ($this->carts as $cart) {
            if ($cart->customerId() === $customerId && ($found === null || [$cart->updatedAt(), $cart->id()] > [$found->updatedAt(), $found->id()])) {
                $found = $cart;
            }
        }

        return $this->seen($found, $lock);
    }

    public function takeUnowned(int $cartId, int $customerId): bool
    {
        $this->transactions?->written('A cart');
        // An UPDATE: it locks the cart's row.
        $this->transactions?->lockedFirst("cart:{$cartId}");
        $cart = $this->carts[$cartId] ?? null;
        if ($cart === null || $cart->customerId() !== null) {
            return false;
        }
        $cart->belongTo($customerId);

        return true;
    }

    public function save(Cart $cart): void
    {
        $this->transactions?->written('A cart');
        MappedKeys::refuseDuplicate($cart, $this->carts);
        $id = new \ReflectionProperty(Cart::class, 'id');
        if ($id->getValue($cart) === null) {
            $id->setValue($cart, $this->nextCartId++);
        }
        $lineId = new \ReflectionProperty(CartLine::class, 'id');
        foreach ($cart->lines() as $line) {
            if (!$line->isSaved()) {
                $lineId->setValue($line, $this->nextLineId++);
            }
        }
        $this->carts[$cart->id()] = $cart;
    }

    public function remove(Cart $cart): void
    {
        $this->transactions?->written('A cart');
        unset($this->carts[$cart->id()]);
    }

    public function removeOfCustomer(int $customerId): void
    {
        $this->transactions?->written('A cart');
        $this->carts = array_filter($this->carts, static fn(Cart $cart): bool => $cart->customerId() !== $customerId);
    }

    public function removeUnchangedSince(\DateTimeImmutable $before): int
    {
        $this->transactions?->written('A cart');
        $removed = 0;
        foreach ($this->carts as $id => $cart) {
            if (new \ReflectionProperty(Cart::class, 'updatedAt')->getValue($cart) < $before) {
                unset($this->carts[$id]);
                ++$removed;
            }
        }

        return $removed;
    }
}
