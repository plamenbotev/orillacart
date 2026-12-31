<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Ordering;

use OrillaCart\Ordering\Domain\DownloadGrant;
use OrillaCart\Ordering\Domain\DownloadGrantRepository;
use OrillaCart\Ordering\Domain\LineDownload;
use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Tests\Fixtures\WritesNeedATransaction;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of download grants does, MySQL's and the tests' alike (PLAN 1160): a grant found by its token,
 * a download counted only while any are left, a resume only by who downloaded and only so far back, the customer's
 * grants newest order first, and a stored file kept while an order still needs it.
 */
abstract class DownloadGrantRepositoryContract extends TestCase
{
    use WritesNeedATransaction;

    protected string $tag = '';
    /** @var list<Order> what the test saved, for the real side to take away */
    protected array $made = [];

    abstract protected function grants(): DownloadGrantRepository;

    abstract protected function orders(): OrderRepository;

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** As a new request would: the grants are read again from where they are kept. */
    abstract protected function forget(): void;

    protected function setUp(): void
    {
        $this->tag = bin2hex(random_bytes(5));
    }

    public function testAGrantIsFoundByItsTokenAndAMissingOneIsNone(): void
    {
        $grants = $this->grants();
        $grant = $this->granted('ann', 2)[0];
        $this->forget();

        $found = $grants->findByToken($grant->token());
        self::assertNotNull($found);
        self::assertSame($grant->id(), $found->id());
        self::assertSame("Manual {$this->tag}.pdf", $found->name());
        self::assertSame(2, $found->remaining());
        self::assertNull($grants->findByToken(str_repeat('0', 64)));
    }

    public function testADownloadIsCountedOnlyWhileAnyAreLeft(): void
    {
        $grants = $this->grants();
        [$limited] = $this->granted('bea', 2);
        [$unlimited] = $this->granted('bea', null);
        $at = new \DateTimeImmutable('2030-01-05 10:00', new \DateTimeZone('UTC'));

        self::assertTrue($this->inTransaction(static fn(): bool => $grants->consume($limited, $at, 'browser-a', 100)));
        self::assertTrue($this->inTransaction(static fn(): bool => $grants->consume($limited, $at, 'browser-a', 200)));
        self::assertFalse($this->inTransaction(static fn(): bool => $grants->consume($limited, $at, 'browser-b', 300)), 'none left');
        self::assertSame([0, 2, 'browser-a', 200], [$limited->remaining(), $limited->downloads(), $limited->lastDownloadedBy(), $limited->sentUntil()], 'the grant as kept');

        for ($i = 0; $i < 3; ++$i) {
            self::assertTrue($this->inTransaction(static fn(): bool => $grants->consume($unlimited, $at, 'browser-a')));
        }
        self::assertSame([null, 3], [$unlimited->remaining(), $unlimited->downloads()], 'no limit stays none');

        $this->forget();
        $kept = $grants->findByToken($limited->token());
        self::assertSame([0, 2, 'browser-a', 200, DownloadGrant::RESUMES], [$kept?->remaining(), $kept?->downloads(), $kept?->lastDownloadedBy(), $kept?->sentUntil(), $kept?->resumesLeft()]);
    }

    public function testTheEarliestCountedStartSurvivesAnotherRequest(): void
    {
        $grants = $this->grants();
        [$grant] = $this->granted('early', 3);
        $first = new \DateTimeImmutable('2030-01-03 14:00:00+02:00');
        self::assertNull($grant->firstDownloadedAt());
        foreach ([1, 0, 2] as $minutes) {
            $at = $first->modify("+{$minutes} minutes");
            self::assertTrue($this->inTransaction(static fn(): bool => $grants->consume($grant, $at)));
        }
        self::assertFalse($this->inTransaction(static fn(): bool => $grants->consume($grant, $first->modify('-1 minute'))));
        $this->forget();
        $kept = $grants->findByToken($grant->token());
        self::assertSame($first->getTimestamp(), $kept?->firstDownloadedAt()?->getTimestamp());
    }

    public function testAResumeIsTakenByWhoDownloadedFromAboutWhereItStopped(): void
    {
        $grants = $this->grants();
        [$grant] = $this->granted('cleo', 1);
        $at = new \DateTimeImmutable('2030-01-05 10:00', new \DateTimeZone('UTC'));
        $this->inTransaction(static fn(): bool => $grants->consume($grant, $at, 'browser-a', 500));

        self::assertFalse($this->inTransaction(static fn(): bool => $grants->resume($grant, 'browser-b', 1000, 900)), 'someone else');
        self::assertFalse($this->inTransaction(static fn(): bool => $grants->resume($grant, 'browser-a', 499, 900)), 'from further back than it was sent to');
        self::assertTrue($this->inTransaction(static fn(): bool => $grants->resume($grant, 'browser-a', 500, 900)));
        self::assertSame([DownloadGrant::RESUMES - 1, 900], [$grant->resumesLeft(), $grant->sentUntil()]);
        self::assertTrue($this->inTransaction(static fn(): bool => $grants->resume($grant, 'browser-a', 2000, 100)));
        self::assertSame(900, $grant->sentUntil(), 'a short range never moves it back');

        $this->inTransaction(static fn() => $grants->sentOnly($grant, 300));
        self::assertSame(300, $grant->sentUntil(), 'broke off: only this far went out');
        $this->inTransaction(static fn() => $grants->sentOnly($grant, 800));
        self::assertSame(300, $grant->sentUntil(), 'never further than it was');

        for ($left = $grant->resumesLeft(); $left > 0; --$left) {
            self::assertTrue($this->inTransaction(static fn(): bool => $grants->resume($grant, 'browser-a', 2000, 300)));
        }
        self::assertFalse($this->inTransaction(static fn(): bool => $grants->resume($grant, 'browser-a', 2000, 300)), 'none left');
    }

    public function testACustomersGrantsAreThoseOfTheirPaidOrdersNewestFirst(): void
    {
        $grants = $this->grants();
        $customer = random_int(1_500_000_000, 2_000_000_000);
        $older = $this->granted('dan', 1, $customer, files: 2);
        $newer = $this->granted('dan', 1, $customer);
        $this->place('dan', $customer, paid: false);
        $this->granted('dan-other', 1, $customer + 1);
        $this->forget();

        $found = array_map(static fn(DownloadGrant $grant): string => $grant->token(), $grants->ofCustomer($customer));
        self::assertSame([$newer[0]->token(), $older[0]->token(), $older[1]->token()], $found, 'newest order first, then each in its order');
        self::assertSame([], $grants->ofCustomer($customer + 2));
    }

    public function testAStoredFileIsUsedWhileAGrantOrAnUnpaidOrderNeedsIt(): void
    {
        $grants = $this->grants();
        [$grant] = $this->granted('eve', 1);
        $this->place('eve', null, paid: false);

        self::assertTrue($grants->isStorageKeyUsed($grant->storageKey()), 'a grant');
        self::assertTrue($grants->isStorageKeyUsed(self::key($this->tag, 9)), 'a line that will grant it once paid');
        self::assertFalse($grants->isStorageKeyUsed(self::key($this->tag, 8)));
    }

    /** PLAN 1194: a download is counted, resumed and sent in one of the shop's transactions only. */
    public function testAWriteNeedsATransaction(): void
    {
        $grants = $this->grants();
        [$grant] = $this->granted('outside', 2);
        $at = new \DateTimeImmutable('2030-01-05 10:00', new \DateTimeZone('UTC'));

        self::assertRefusedOutsideATransaction([
            'consume' => static fn(): bool => $grants->consume($grant, $at, 'browser-a', 100),
            'resume' => static fn(): bool => $grants->resume($grant, 'browser-a'),
            'sent only' => static fn() => $grants->sentOnly($grant, 100),
        ]);
        $this->forget();
        self::assertSame(2, $grants->findByToken($grant->token())?->remaining(), 'nothing counted');
    }

    /**
     * A paid order whose item grants its files, saved with its grants.
     *
     * @return list<DownloadGrant>
     */
    protected function granted(string $who, ?int $limit, ?int $customer = null, int $files = 1): array
    {
        return $this->place($who, $customer, $limit, files: $files)->grants();
    }

    protected function place(string $who, ?int $customer, ?int $limit = null, bool $paid = true, int $files = 1): Order
    {
        $downloads = [];
        for ($file = 1; $file <= $files; ++$file) {
            $downloads[] = new LineDownload(2_100_000_000 + $file, "Manual {$this->tag}.pdf", self::key($this->tag, $paid ? \count($this->made) * 10 + $file : 9), 'application/pdf');
        }
        $order = ContractOrders::one($this->tag, $who, '5.0000', $customer, downloads: $downloads, downloadLimit: $limit);
        if ($paid) {
            $order->markPaid('p-' . bin2hex(random_bytes(4)), new \DateTimeImmutable('2030-01-02 10:00', new \DateTimeZone('UTC')));
            $order->grantDownloads(static fn(): string => bin2hex(random_bytes(32)), new \DateTimeImmutable('2030-01-02 10:00', new \DateTimeZone('UTC')));
        }
        $orders = $this->orders();
        $this->inTransaction(static fn() => $orders->save($order));
        $this->made[] = $order;

        return $order;
    }

    /** A stored file's key: 32 hexadecimal characters, the run's tag first. */
    private static function key(string $tag, int $file): string
    {
        return $tag . str_pad(dechex($file), 32 - \strlen($tag), '0', \STR_PAD_LEFT);
    }
}
