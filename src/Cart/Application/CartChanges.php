<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Domain\Cart;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Domain\Event\CartChanged;
use OrillaCart\Cart\Domain\Event\CartClaimed;
use OrillaCart\Forms\Application\FormUploads;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Which cart is the owner's, and how a change to carts runs: the browser's cart, or the account's; a visitor's cart
 * a customer logged in with claimed for them (joined with their account's); every change whole, in one transaction,
 * on carts read under their lock, its events told once it is saved. The one owner of the cart's first, locked read.
 */
final readonly class CartChanges
{
    public function __construct(
        private CartRepository $carts,
        private ClockInterface $clock,
        private Transactions $transactions,
        private FormUploads $uploads,
        private EventDispatcherInterface $events,
        private CartAddOnLines $addOns,
    ) {}

    /**
     * Makes the visitor's cart in the browser the logged-in customer's, joined with what their account's cart held,
     * under a new token. The storefront asks once, on the first page after logging in; any change asks too, and so
     * does checkout before it changes the cart's codes or places its order (a customer who logged in without
     * opening a page). A browser left with the old token still reaches the cart, by its customer.
     *
     * @return string|null the token for the browser; null when there was nothing to claim
     */
    public function claim(CartOwner $owner): ?string
    {
        return $this->find($owner)[1];
    }

    /**
     * For work that reads the cart and then changes it by what it read (checkout's codes), inside that work's
     * transaction: the cart is claimed as claim() does and its lock is held from here, so what is read next is what
     * the change starts from, and a second change to the same cart waits for this one.
     *
     * @return string|null the token for the browser, as claim() gives it
     */
    public function hold(CartOwner $owner): ?string
    {
        return $this->locked($owner)[1];
    }

    /**
     * Whether claim() would join the browser's cart with one the customer's account holds: what they read as their
     * cart (the browser's) is then not all an order placed after claiming would hold.
     */
    public function claimJoins(CartOwner $owner): bool
    {
        $cart = $this->held($owner);
        if ($cart === null || $owner->customerId === null || $cart->customerId() !== null) {
            return false;
        }
        $account = $this->carts->findByCustomer($owner->customerId);

        return $account !== null && $account->id() !== $cart->id() && !$account->isEmpty();
    }

    /**
     * One change to carts, whole or not at all (PLAN 732): the work runs in one transaction, changes a cart it read
     * under its lock (locked(), CartRepository::find() with a lock), and names the events to tell of, which are told
     * once the change is saved. Tried once more when the database gave up on it for other work that held the same
     * rows, so the work reads everything it changes itself.
     *
     * @template T
     *
     * @param \Closure(\Closure(object): void): T $work
     *
     * @return T
     */
    public function change(\Closure $work): mixed
    {
        $events = [];
        $result = $this->transactions->runRetrying(static function () use ($work, &$events): mixed {
            $events = [];

            return $work(static function (object $event) use (&$events): void {
                $events[] = $event;
            });
        });
        foreach ($events as $event) {
            $this->events->dispatch($event);
        }

        return $result;
    }

    /**
     * The owner's cart for a change to it, inside change(): claimed for the logged-in customer when it was a
     * visitor's, then read again under its lock, so two changes to one cart happen one after the other and each
     * starts from what the other saved.
     *
     * @return array{?Cart, ?string}
     */
    public function locked(CartOwner $owner): array
    {
        [$cart, $token] = $this->find($owner);

        return [$cart === null ? null : $this->carts->find($cart->id(), true), $token];
    }

    /**
     * The owner's cart, changing nothing: the browser's, unless it is another customer's; else the account's, found
     * by the customer, so a second device needs no token of its own (and does not take it from the first).
     */
    public function held(CartOwner $owner): ?Cart
    {
        // Inside a change, the carts are read locked the first time (PLAN 1127): a cart read first and locked after,
        // the change saw what the transaction fixed before it waited for the lock.
        $lock = $this->transactions->isOpen();
        $cart = $owner->token === null || $owner->token === '' ? null : $this->carts->findByToken($owner->token, $lock);
        if ($cart !== null && $cart->customerId() !== null && $cart->customerId() !== $owner->customerId) {
            // Another customer's cart, left in a shared browser: not this one's to see or order from.
            $cart = null;
        }
        if ($cart !== null && $cart->customerId() === null && $owner->customerId !== null && $cart->isEmpty()) {
            // An empty visitor's cart (the one a guest's order emptied) hides nothing the account's cart holds.
            $cart = $this->carts->findByCustomer($owner->customerId, $lock) ?? $cart;
        }

        return $cart ?? ($owner->customerId === null ? null : $this->carts->findByCustomer($owner->customerId, $lock));
    }

    /** A new token for a cart's browser. */
    public static function newToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * The owner's cart, claimed for the logged-in customer when it was a visitor's, and a new token when the browser
     * has to be given one.
     *
     * @return array{?Cart, ?string}
     */
    private function find(CartOwner $owner): array
    {
        $cart = $this->held($owner);
        if ($cart === null || $owner->customerId === null || $cart->customerId() !== null) {
            return [$cart, null];
        }

        return $this->loggedIn($cart, $owner->customerId);
    }

    /**
     * A visitor with a cart logged in: the cart becomes theirs, joined with what their account's cart held, under
     * a new token, so whoever knew the visitor's cookie does not reach the account's cart.
     *
     * Two requests may ask at once (the pages a browser opens together after logging in): the database lets one take
     * the cart (CartRepository::takeUnowned()), and the other finds it the customer's, so nothing is joined twice.
     *
     * @return array{?Cart, ?string}
     */
    private function loggedIn(Cart $visitors, int $customerId): array
    {
        $now = $this->clock->now();
        $from = $visitors->id();
        // Read before the cart is taken: once it is the customer's, it may be the one found here.
        $accountId = $this->carts->findByCustomer($customerId, $this->transactions->isOpen())?->id();
        // One transaction: a second request that asks meanwhile waits at takeUnowned() for the row this one took,
        // and then finds the cart joined, never half of it.
        $claimed = $this->transactions->run(function () use ($visitors, $from, $accountId, $customerId, $now): ?array {
            if (!$this->carts->takeUnowned($from, $customerId)) {
                return null;
            }
            // The visitor's cart as it is under the lock just taken, not the copy read before it (PLAN 1127).
            $visitors = $this->carts->find($from, true) ?? $visitors;
            // Under its lock, as it is now: another device may have changed it since it was read.
            $cart = $accountId === null || $accountId === $from ? null : $this->carts->find($accountId, true);
            if ($cart !== null) {
                // Within the files a cart holds: a line whose files would pass the limit stays out, as adding it would.
                $cart->takeFrom($visitors, $now, FormUploads::MAX_HELD);
                $this->carts->remove($visitors);
            } else {
                $cart = $visitors;
                $cart->belongTo($customerId);
            }
            $token = self::newToken();
            $cart->rekey($token);
            $this->addOns->keep($cart);
            $this->carts->save($cart);

            return [$cart, $token];
        });
        if ($claimed === null) {
            // Another request took it (or it is gone): the customer's cart as that request left it, read anew, since
            // what this request loaded before is older than the row.
            $id = $this->carts->findByCustomer($customerId)?->id();

            return [$id === null ? null : $this->transactions->run(fn(): ?Cart => $this->carts->find($id, true)), null];
        }
        [$cart, $token] = $claimed;
        // The files it names last as long as the cart does from now.
        $this->uploads->holdNamed($cart->fileHashes());
        $this->events->dispatch(new CartChanged($cart->id(), $cart->customerId()));
        $this->events->dispatch(new CartClaimed($from, $cart->id(), $customerId));

        return [$cart, $token];
    }
}
