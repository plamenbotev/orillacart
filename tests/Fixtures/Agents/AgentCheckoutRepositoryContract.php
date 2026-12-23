<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of shoppers' agents' checkout sessions does, MySQL's and the tests' alike (PLAN 1160): a
 * session found by its id, a cart's newest session, every session oldest first, an order's; a cart made a checkout
 * once; the sessions ended without an order forgotten, whatever they last said of themselves; those that became an
 * order and still hold what they showed found, the first to end first; an order's forgotten with it; and every
 * change in one of the shop's transactions.
 */
abstract class AgentCheckoutRepositoryContract extends TestCase
{
    /** The agent no platform is. */
    protected const string AGENT = 'https://contract-1160.example/agent';
    /** Carts and orders no shop has. */
    protected const int CART = 999_116_500;
    protected const int ORDER = 999_116_600;

    abstract protected function checkouts(): AgentCheckoutRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testASessionIsFoundByItsIdWithWhatItHolds(): void
    {
        $session = new AgentCheckout(AgentCheckout::newId(), self::CART, 'cart-token', self::AGENT, new \DateTimeImmutable('2030-01-01 10:00:00 UTC'));
        $session->set(['email' => 'ann@example.com', 'first_name' => 'Ann'], ['street_address' => '1 Main St'], 'standard', new \DateTimeImmutable('2030-01-01 10:05:00 UTC'));
        $session->show(['lines' => [['id' => 'l1']]]);
        $this->saved($session);
        $this->forget();
        $checkouts = $this->checkouts();

        $found = self::kept($checkouts->find($session->id()));
        self::assertSame([self::CART, 'cart-token', self::AGENT, ['email' => 'ann@example.com', 'first_name' => 'Ann'], ['street_address' => '1 Main St'], 'standard', ['lines' => [['id' => 'l1']]], '2030-01-01 16:00:00'], [$found->shopCartId(), $found->cartToken(), $found->agent(), $found->buyer(), $found->address(), $found->shippingOption(), $found->shown(), $found->expiresAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
        self::assertNull($checkouts->find(AgentCheckout::newId()));
        self::assertNull($checkouts->find('not-a-session'), 'what cannot be an id is none');
    }

    /** PLAN 1331: the buyer's link names a session by its handover id, and never by its own. */
    public function testASessionIsFoundByWhatTheBuyersLinkNames(): void
    {
        $session = $this->session(self::CART, '2030-01-01 10:00:00');
        $session->provenBySignature();
        $session->show(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 2], ['item' => ['id' => 'prod_10'], 'quantity' => 1]]]);
        $this->saved($session);
        $this->forget();
        $checkouts = $this->checkouts();

        $found = self::kept($checkouts->forHandover($session->handoverId()));
        self::assertSame([$session->id(), true, ['prod_10' => 3]], [$found->id(), $found->isProven(), $found->items()]);
        self::assertNull($checkouts->forHandover($session->id()));
        self::assertNull($checkouts->forHandover($this->session(self::CART, '2030-01-01 10:00:00')->handoverId()));
        self::assertNull($checkouts->forHandover(''));
    }

    public function testACartsNewestSessionEverySessionOldestFirstAndAnOrdersSessions(): void
    {
        $newest = $this->session(self::CART, '2030-01-01 12:00:00');
        $newest->cancel(new \DateTimeImmutable('2030-01-01 12:10:00 UTC'));
        $this->saved($newest);
        $older = $this->saved($this->session(self::CART, '2030-01-01 10:00:00'));
        $other = $this->session(self::CART + 1, '2030-01-01 11:00:00');
        $other->ordered(self::ORDER, new \DateTimeImmutable('2030-01-01 11:30:00 UTC'));
        $this->saved($other);
        $this->forget();
        $checkouts = $this->checkouts();

        self::assertSame($newest->id(), $checkouts->forCart(self::CART)?->id(), 'the newest, whatever it became: whoever asks looks at its state');
        self::assertNull($checkouts->forCart(self::CART + 2));
        $all = array_values(array_filter(iterator_to_array($checkouts->all(), false), static fn(AgentCheckout $session): bool => $session->agent() === self::AGENT));
        self::assertSame([$older, $other->id(), $newest->id()], array_map(static fn(AgentCheckout $session): string => $session->id(), $all), 'oldest first');
        self::assertSame([$other->id()], array_map(static fn(AgentCheckout $session): string => $session->id(), $checkouts->ofOrder(self::ORDER)));
        self::assertSame([], $checkouts->ofOrder(self::ORDER + 1));
    }

    public function testACartIsMadeACheckoutOnce(): void
    {
        $session = AgentCheckout::cart(self::CART, 'cart-token', self::AGENT, new \DateTimeImmutable('2030-01-01 10:00:00 UTC'));
        $this->saved($session);
        $this->forget();
        $checkouts = $this->checkouts();
        $found = self::kept($checkouts->find($session->id()));

        self::assertTrue($this->inTransaction(static fn(): bool => $checkouts->leaveCartStage($found, new \DateTimeImmutable('2030-01-01 11:00:00 UTC'))));
        self::assertFalse($found->isCart());
        self::assertFalse($this->inTransaction(static fn(): bool => $checkouts->leaveCartStage($found, new \DateTimeImmutable('2030-01-01 11:30:00 UTC'))), 'a checkout already');
        $this->forget();
        $found = self::kept($checkouts->find($session->id()));
        self::assertSame([false, '2030-01-01 17:00:00'], [$found->isCart(), $found->expiresAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')], 'its time started anew when it became one');
    }

    public function testTheEndedWithoutAnOrderAreForgottenAndTheOrderedFoundToBeEmptied(): void
    {
        // Ended by its time, though it never said so; ended by the agent; still open; ordered and shown; ordered,
        // shown, and ending later; ordered and emptied already.
        $expired = $this->saved($this->session(self::CART, '1990-01-01 00:00:00'));
        $canceled = $this->session(self::CART + 1, '1990-01-01 00:00:00');
        $canceled->cancel(new \DateTimeImmutable('1990-01-01 01:00:00 UTC'));
        $this->saved($canceled);
        $open = $this->saved($this->session(self::CART + 2, '1990-01-01 10:00:00'));
        $later = $this->ordered(self::CART + 3, '1990-01-01 03:00:00', self::ORDER + 1);
        $first = $this->ordered(self::CART + 4, '1990-01-01 01:00:00', self::ORDER + 2);
        $emptied = $this->ordered(self::CART + 5, '1990-01-01 00:00:00', self::ORDER + 3);
        $checkouts = $this->checkouts();
        $session = self::kept($checkouts->find($emptied));
        $session->keepForItsOrder(new \DateTimeImmutable('1990-01-02 00:00:00 UTC'));
        $this->saved($session);
        $this->forget();
        self::kept($checkouts->find($expired));

        $before = new \DateTimeImmutable('1990-01-01 13:00:00 UTC');
        self::assertSame([$first, $later], self::ids($this->own($checkouts->orderedBefore($before, 50))), 'ordered, still holding what they showed, the first to end first');
        self::assertSame([$first], self::ids($this->own($checkouts->orderedBefore($before, 1))));
        self::assertSame(2, $this->inTransaction(static fn(): int => $checkouts->forgetOlderThan($before)), 'those ended before, without an order');
        self::assertSame([null, null], [$checkouts->find($expired), $checkouts->find($canceled->id())], 'the loaded copy too');
        self::assertNotNull($checkouts->find($open), 'not one that ends later');
        self::assertNotNull($checkouts->find($first), 'not one that became an order');
    }

    public function testAnOrdersSessionsGoWithIt(): void
    {
        $gone = $this->ordered(self::CART, '2030-01-01 10:00:00', self::ORDER);
        $kept = $this->ordered(self::CART + 1, '2030-01-01 10:00:00', self::ORDER + 1);
        $this->forget();
        $checkouts = $this->checkouts();
        self::kept($checkouts->find($gone));

        $this->inTransaction(static fn() => $checkouts->forgetOfOrder(self::ORDER));

        self::assertNull($checkouts->find($gone), 'the loaded copy too');
        self::assertNotNull($checkouts->find($kept));
    }

    /** A session is changed in one of the shop's transactions only, as the real store writes. */
    public function testAWriteNeedsATransaction(): void
    {
        $checkouts = $this->checkouts();
        $cart = AgentCheckout::cart(self::CART, 'cart-token', self::AGENT, new \DateTimeImmutable('1990-01-01 10:00:00 UTC'));
        $this->saved($cart);
        $ordered = $this->ordered(self::CART + 1, '2030-01-01 10:00:00', self::ORDER);
        $outside = $this->session(self::CART + 2, '2030-01-01 10:00:00');
        $refused = 0;
        foreach ([
            static fn() => $checkouts->save($outside),
            static fn() => $checkouts->forgetOlderThan(new \DateTimeImmutable('1991-01-01 UTC')),
            static fn() => $checkouts->forgetOfOrder(self::ORDER),
            static fn() => $checkouts->leaveCartStage($cart, new \DateTimeImmutable('1990-01-01 11:00:00 UTC')),
        ] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(4, $refused, 'every write outside a transaction is refused');
        self::assertNull($checkouts->find($outside->id()), 'nothing kept');
        self::assertSame([true, true], [self::kept($checkouts->find($cart->id()))->isCart(), $checkouts->find($ordered) !== null], 'nothing changed or taken away');
    }

    private function session(int $cart, string $at): AgentCheckout
    {
        return new AgentCheckout(AgentCheckout::newId(), $cart, 'cart-token', self::AGENT, new \DateTimeImmutable($at . ' UTC'));
    }

    /** A session that became an order, as it was shown last. */
    private function ordered(int $cart, string $at, int $order): string
    {
        $session = $this->session($cart, $at);
        $session->set(['email' => 'ann@example.com'], null, null, new \DateTimeImmutable($at . ' UTC'));
        $session->show(['status' => 'ready_for_complete']);
        $session->ordered($order, new \DateTimeImmutable($at . ' UTC'));

        return $this->saved($session);
    }

    private function saved(AgentCheckout $session): string
    {
        $checkouts = $this->checkouts();
        $this->inTransaction(static fn() => $checkouts->save($session));

        return $session->id();
    }

    /**
     * @param list<AgentCheckout> $sessions
     *
     * @return list<AgentCheckout> the test's own
     */
    private function own(array $sessions): array
    {
        return array_values(array_filter($sessions, static fn(AgentCheckout $session): bool => $session->agent() === self::AGENT));
    }

    /**
     * @param list<AgentCheckout> $sessions
     *
     * @return list<string>
     */
    private static function ids(array $sessions): array
    {
        return array_map(static fn(AgentCheckout $session): string => $session->id(), $sessions);
    }

    private static function kept(?AgentCheckout $found): AgentCheckout
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}
