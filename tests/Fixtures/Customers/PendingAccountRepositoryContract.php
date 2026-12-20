<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Customers;

use OrillaCart\Customers\Domain\PendingAccount;
use OrillaCart\Customers\Domain\PendingAccountRepository;
use OrillaCart\Tests\Fixtures\WritesNeedATransaction;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of accounts waiting for their link does, MySQL's and the tests' alike (PLAN 1160): found by the
 * link's token (only the newest), by email whatever its letter case, the invitations newest first, and the expired
 * forgotten: a sign-up once its link stops working, an invitation a month after.
 */
abstract class PendingAccountRepositoryContract extends TestCase
{
    use WritesNeedATransaction;

    /** Addresses no shopper has. */
    protected const string EMAIL = 'contract-1160-';

    abstract protected function pendingAccounts(): PendingAccountRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testAnAccountIsFoundByItsNewestTokenAndByEmail(): void
    {
        $accounts = $this->pendingAccounts();
        [$account, $token] = $this->started('ann', '2030-01-01 10:00:00');
        $id = $account->id();
        $this->forget();

        self::assertSame($id, $accounts->findByToken($token)?->id());
        self::assertSame($id, $accounts->findByEmail('  ' . mb_strtoupper(self::EMAIL . 'ann@example.com') . ' ')?->id(), 'trimmed, whatever the letter case');
        self::assertSame($id, $accounts->find($id)?->id());
        self::assertNull($accounts->findByToken(bin2hex(random_bytes(32))));
        self::assertNull($accounts->findByEmail(self::EMAIL . 'bob@example.com'));

        $found = self::kept($accounts->find($id));
        $renewed = $found->renew(new \DateTimeImmutable('2030-01-02 10:00:00'));
        $this->inTransaction(static fn() => $accounts->save($found));
        $this->forget();
        self::assertNull($accounts->findByToken($token), 'the old link no longer works');
        self::assertSame($id, $accounts->findByToken($renewed)?->id());

        $this->inTransaction(static fn() => $accounts->remove(self::kept($accounts->find($id))));
        $this->forget();
        self::assertNull($accounts->find($id));
        self::assertNull($accounts->findByToken($renewed));
    }

    public function testTheInvitationsAreNewestFirst(): void
    {
        $accounts = $this->pendingAccounts();
        $older = $this->invited('older', '2030-01-01 10:00:00');
        $this->started('signup', '2030-01-03 10:00:00');
        $newer = $this->invited('newer', '2030-01-02 10:00:00');
        $this->forget();

        self::assertSame([$newer, $older], $this->own($accounts->invitations()), 'invitations only, by when sent');
    }

    public function testTheExpiredAreForgottenAnInvitationAMonthLater(): void
    {
        $accounts = $this->pendingAccounts();
        [$signup] = $this->started('signup', '2030-01-01 10:00:00');
        [$fresh] = $this->started('fresh', '2030-01-02 09:00:00');
        $invitation = $this->invited('invited', '2030-01-01 10:00:00');
        $signupId = $signup->id();
        $freshId = $fresh->id();
        $now = new \DateTimeImmutable('2030-01-01 10:00:00')->modify(PendingAccount::VALID_FOR);

        $this->inTransaction(static fn() => $accounts->removeExpired($now));
        $this->forget();
        self::assertNull($accounts->find($signupId), 'a sign-up whose link stopped working this moment');
        self::assertNotNull($accounts->find($freshId));
        self::assertNotNull($accounts->find($invitation), 'an invitation, a month after its link stopped working');

        $this->inTransaction(static fn() => $accounts->removeExpired(new \DateTimeImmutable('2030-01-01 10:00:00')->modify(PendingAccount::INVITATION_VALID_FOR)->modify('+30 days')));
        $this->forget();
        self::assertNull($accounts->find($invitation));
    }

    /** PLAN 1194: accounts waiting for their link are written in one of the shop's transactions only. */
    public function testAWriteNeedsATransaction(): void
    {
        $accounts = $this->pendingAccounts();
        [$account] = $this->started('outside', '2030-01-01 10:00:00');
        [$never] = PendingAccount::start(self::EMAIL . 'never@example.com', 'Ann', 'Example', [], new \DateTimeImmutable('2030-01-01 10:00:00', new \DateTimeZone('UTC')));

        self::assertRefusedOutsideATransaction([
            'save' => static fn() => $accounts->save($never),
            'remove' => static fn() => $accounts->remove($account),
            'remove the expired' => static fn() => $accounts->removeExpired(new \DateTimeImmutable('2031-01-01 10:00:00', new \DateTimeZone('UTC'))),
        ]);
        $this->forget();
        self::assertNotNull($accounts->find($account->id()), 'nothing taken away');
        self::assertNull($accounts->findByEmail(self::EMAIL . 'never@example.com'), 'nothing kept');
    }

    /** @return array{PendingAccount, string} the saved account and its link's token */
    private function started(string $name, string $at): array
    {
        $accounts = $this->pendingAccounts();
        [$account, $token] = PendingAccount::start(self::EMAIL . $name . '@example.com', 'Ann', 'Example', [], new \DateTimeImmutable($at, new \DateTimeZone('UTC')));
        $this->inTransaction(static fn() => $accounts->save($account));

        return [$account, $token];
    }

    /** @return int the invitation's id */
    private function invited(string $name, string $at): int
    {
        $accounts = $this->pendingAccounts();
        [$account] = PendingAccount::start(self::EMAIL . $name . '@example.com', 'Ann', 'Example', [], new \DateTimeImmutable($at, new \DateTimeZone('UTC')));
        $account->invitedBy(1, []);
        $this->inTransaction(static fn() => $accounts->save($account));

        return $account->id();
    }

    /**
     * @param list<PendingAccount> $accounts
     *
     * @return list<int> the ids of the test's own, in the order given
     */
    private function own(array $accounts): array
    {
        return array_values(array_map(static fn(PendingAccount $account): int => $account->id(), array_filter($accounts, static fn(PendingAccount $account): bool => str_starts_with($account->email(), self::EMAIL))));
    }

    /**
     * What a find gave, which the test saved: there.
     *
     * @template T of object
     *
     * @param T|null $found
     *
     * @return T
     */
    private static function kept(?object $found): object
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}
