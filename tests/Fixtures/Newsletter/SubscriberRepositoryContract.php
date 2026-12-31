<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Newsletter;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Newsletter\Domain\SignUp;
use OrillaCart\Newsletter\Domain\SignUpSource;
use OrillaCart\Newsletter\Domain\Subscriber;
use OrillaCart\Newsletter\Domain\SubscriberRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the newsletter's sign-ups does, MySQL's and the tests' alike (PLAN 1160): one sign-up to an
 * email, found whatever its letter case; those subscribed now (confirmed, not left) and those who left, oldest
 * first a page at a time; a deleted customer's sign-ups no longer naming them, the loaded ones too; and every change
 * in one of the shop's transactions.
 */
abstract class SubscriberRepositoryContract extends TestCase
{
    /** Emails no shopper has. */
    protected const string EMAIL = 'contract-1160-';
    /** Accounts no shop has. */
    protected const int CUSTOMER = 999_116_300;

    abstract protected function subscribers(): SubscriberRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testASignUpIsFoundByItsEmailWhateverItsLetterCaseAndAnEmailIsOnesOnly(): void
    {
        $this->saved('Ann@Example.com', customer: self::CUSTOMER);
        $this->forget();
        $subscribers = $this->subscribers();

        $found = self::kept($subscribers->findByEmail('  ' . mb_strtoupper(self::EMAIL . 'ann@example.com') . ' '));
        self::assertSame([self::EMAIL . 'ann@example.com', 'Ann', 'Lee', 'Yes, send me news.', SignUpSource::Checkout, '2030-01-01 10:00:00'], [$found->email(), $found->firstName(), $found->lastName(), $found->consent(), $found->source(), $found->subscribedAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
        self::assertNull($subscribers->findByEmail(self::EMAIL . 'bob@example.com'));
        self::assertSame([$found->email(), self::CUSTOMER], [$subscribers->find($found->id())?->email(), $subscribers->find($found->id())?->customerId()]);
        self::assertNull($subscribers->find(2_000_000_000));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved('ANN@example.com');
    }

    public function testThoseSubscribedAndThoseWhoLeftOldestFirstAPageAtATime(): void
    {
        $subscribers = $this->subscribers();
        $before = $subscribers->countSubscribed();
        $ann = $this->saved('ann@example.com');
        $pending = $this->saved('pat@example.com', confirm: true);
        $bob = $this->saved('bob@example.com');
        $left = $this->saved('lee@example.com');
        $cid = $this->saved('cid@example.com');
        $gone = $this->saved('gus@example.com', confirm: true);
        $this->inTransaction(function () use ($subscribers, $left, $gone): void {
            foreach ([$left, $gone] as $email) {
                self::kept($subscribers->findByEmail(self::EMAIL . $email))->unsubscribe(new \DateTimeImmutable('2030-02-01 10:00:00 UTC'));
                $subscribers->save(self::kept($subscribers->findByEmail(self::EMAIL . $email)));
            }
        });
        $this->forget();
        $first = self::kept($subscribers->findByEmail(self::EMAIL . 'ann@example.com'))->id() - 1;

        self::assertTrue($subscribers->isSubscribed(' ' . self::EMAIL . 'ANN@example.com '));
        foreach ([$pending, $left, $gone, 'missing@example.com'] as $email) {
            self::assertFalse($subscribers->isSubscribed(self::EMAIL . $email));
        }
        self::assertSame($before + 3, $subscribers->countSubscribed(), 'neither the one waiting to confirm nor those who left');
        self::assertSame([$ann, $bob], self::emails($subscribers->subscribed($first, 2)), 'oldest first, as many as asked');
        $after = self::kept($subscribers->findByEmail(self::EMAIL . $bob))->id();
        self::assertSame([$cid], self::emails($subscribers->subscribed($after, 100)), 'the next page');
        self::assertSame([$left, $gone], self::emails($subscribers->unsubscribed($first, 100)), 'those who left, the unconfirmed one too');
        self::assertSame([], array_intersect([$pending], [...self::emails($subscribers->subscribed($first, 100)), ...self::emails($subscribers->unsubscribed($first, 100))]));
    }

    public function testADeletedCustomersSignUpsNoLongerNameThemTheLoadedOnesToo(): void
    {
        $subscribers = $this->subscribers();
        $this->saved('ann@example.com', customer: self::CUSTOMER);
        $this->saved('bob@example.com', customer: self::CUSTOMER + 1);
        $this->forget();
        $loaded = self::kept($subscribers->findByEmail(self::EMAIL . 'ann@example.com'));

        $this->inTransaction(static fn() => $subscribers->forgetCustomer(self::CUSTOMER));

        self::assertNull(self::customerOf(self::kept($subscribers->findByEmail(self::EMAIL . 'ann@example.com'))), 'the copy loaded before too');
        self::assertSame($loaded->email(), self::kept($subscribers->findByEmail(self::EMAIL . 'ann@example.com'))->email(), 'the email is kept');
        $this->forget();
        self::assertNull(self::customerOf(self::kept($subscribers->findByEmail(self::EMAIL . 'ann@example.com'))));
        self::assertSame(self::CUSTOMER + 1, self::customerOf(self::kept($subscribers->findByEmail(self::EMAIL . 'bob@example.com'))), 'another customer\'s stay');

        $this->inTransaction(static fn() => $subscribers->remove(self::kept($subscribers->findByEmail(self::EMAIL . 'bob@example.com'))));
        $this->forget();
        self::assertNull($subscribers->findByEmail(self::EMAIL . 'bob@example.com'));
    }

    /** A sign-up is saved and removed in one of the shop's transactions only, as the real store flushes. */
    public function testAWriteNeedsATransaction(): void
    {
        $subscribers = $this->subscribers();
        $this->saved('kept@example.com');
        $kept = self::kept($subscribers->findByEmail(self::EMAIL . 'kept@example.com'));
        $refused = 0;
        foreach ([static fn() => $subscribers->save(new Subscriber(self::EMAIL . 'outside@example.com', self::signUp())), static fn() => $subscribers->remove($kept)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(2, $refused, 'a save and a remove outside a transaction are refused');
        self::assertNull($this->subscribers()->findByEmail(self::EMAIL . 'outside@example.com'), 'the refused save kept nothing');
        self::assertNotNull($this->subscribers()->findByEmail(self::EMAIL . 'kept@example.com'), 'the refused remove took nothing away');
    }

    /** @return string the email, without the test's prefix */
    private function saved(string $email, bool $confirm = false, ?int $customer = null): string
    {
        $subscribers = $this->subscribers();
        $subscriber = new Subscriber(self::EMAIL . $email, self::signUp($confirm, $customer));
        $this->inTransaction(static fn() => $subscribers->save($subscriber));

        return mb_strtolower($email);
    }

    private static function signUp(bool $confirm = false, ?int $customer = null): SignUp
    {
        return new SignUp('Ann', 'Lee', 'Yes, send me news.', SignUpSource::Checkout, new \DateTimeImmutable('2030-01-01 10:00:00 UTC'), $customer, $confirm);
    }

    /**
     * @param list<Subscriber> $subscribers
     *
     * @return list<string> the emails of the test's own, without its prefix, in the order given
     */
    private static function emails(array $subscribers): array
    {
        $own = array_filter(array_map(static fn(Subscriber $subscriber): string => $subscriber->email(), $subscribers), static fn(string $email): bool => str_starts_with($email, self::EMAIL));

        return array_values(array_map(static fn(string $email): string => substr($email, \strlen(self::EMAIL)), $own));
    }

    /** The account the sign-up names: kept for the shop's own use, so read as it is stored. */
    private static function customerOf(Subscriber $subscriber): ?int
    {
        $customer = new \ReflectionProperty(Subscriber::class, 'customerId')->getValue($subscriber);
        self::assertTrue($customer === null || \is_int($customer));

        return $customer;
    }

    private static function kept(?Subscriber $found): Subscriber
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}
