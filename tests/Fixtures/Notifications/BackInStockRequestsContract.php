<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Notifications\Domain\BackInStockRequest;
use OrillaCart\Notifications\Domain\BackInStockRequests;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the requests to hear when an item is back does, MySQL's and the tests' alike (PLAN 1160):
 * one request of an email for an item, whatever the email's letter case; an item's oldest first; an email's by when
 * they asked; the refusals of its email counted across runs; forgotten by email, by product, and when old, the
 * loaded copies too; and every change in one of the shop's transactions.
 */
abstract class BackInStockRequestsContract extends TestCase
{
    /** Items no catalog has. */
    protected const string ITEM = 'product:99911600';
    protected const string VARIATION = 'variation:99911601';
    protected const int PRODUCT = 99_911_600;
    /** Emails no shopper has. */
    protected const string EMAIL = 'contract-1160-';

    abstract protected function requests(): BackInStockRequests;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testAnItemsRequestsOldestFirstOneToAnEmail(): void
    {
        $requests = $this->requests();
        self::assertFalse($requests->wanted(self::ITEM));
        $ann = $this->saved(self::ITEM, 'ann@example.com', '2030-01-01 10:00:00', 'de_DE');
        $bob = $this->saved(self::ITEM, 'bob@example.com', '2030-01-01 09:00:00');
        $this->saved(self::VARIATION, 'ann@example.com', '2030-01-01 08:00:00');
        $this->forget();

        self::assertTrue($requests->wanted(self::ITEM));
        self::assertTrue($requests->has(self::ITEM, self::EMAIL . 'ann@example.com'));
        self::assertTrue($requests->has(self::ITEM, mb_strtoupper(self::EMAIL . 'bob@example.com')), 'whatever the email\'s letter case');
        self::assertFalse($requests->has(self::ITEM, self::EMAIL . 'cid@example.com'));
        $found = $requests->forItem(self::ITEM, 10);
        self::assertSame([[$ann, self::PRODUCT, 'de_DE'], [$bob, self::PRODUCT, null]], array_map(static fn(BackInStockRequest $request): array => [$request->email(), $request->productId(), $request->locale()], $found), 'in the order they came');
        self::assertCount(1, $requests->forItem(self::ITEM, 1), 'as many as asked');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved(self::ITEM, 'ANN@example.com', '2030-01-02 10:00:00');
    }

    public function testAnEmailsRequestsByWhenTheyAskedAndForgottenTogether(): void
    {
        $requests = $this->requests();
        $this->saved(self::ITEM, 'ann@example.com', '2030-01-02 10:00:00');
        $this->saved(self::VARIATION, 'ann@example.com', '2030-01-01 10:00:00');
        $this->saved(self::ITEM, 'bob@example.com', '2030-01-01 10:00:00');
        $this->forget();
        $loaded = $requests->forItem(self::ITEM, 10);

        self::assertSame([self::VARIATION, self::ITEM], array_map(static fn(BackInStockRequest $request): string => $request->item(), $requests->ofEmail(mb_strtoupper(self::EMAIL . 'ann@example.com'))), 'by when they asked, whatever the email\'s letter case');
        self::assertSame(2, $this->inTransaction(static fn(): int => $requests->forgetEmail(self::EMAIL . 'Ann@Example.com')));
        self::assertSame([], $requests->ofEmail(self::EMAIL . 'ann@example.com'));
        self::assertCount(2, $loaded);
        self::assertSame([self::EMAIL . 'bob@example.com'], array_map(static fn(BackInStockRequest $request): string => $request->email(), $requests->forItem(self::ITEM, 10)), 'the loaded copy is gone too; another email\'s stay');
    }

    public function testTheRefusalsOfItsEmailAreCountedAcrossRuns(): void
    {
        $requests = $this->requests();
        $this->saved(self::ITEM, 'ann@example.com', '2030-01-01 10:00:00');
        $this->forget();

        foreach ([1, 2] as $run) {
            $request = $requests->forItem(self::ITEM, 1)[0];
            self::assertSame($run, $request->refused(), 'the mail system refused it once more');
            $this->inTransaction(static fn() => $requests->save($request));
            $this->forget();
        }
    }

    public function testTheDeletedProductsAndTheOldOnesAreForgotten(): void
    {
        $requests = $this->requests();
        $this->saved(self::ITEM, 'ann@example.com', '2030-01-01 10:00:00');
        $this->saved(self::VARIATION, 'bob@example.com', '2030-01-01 10:00:00');
        $this->saved('product:99911602', 'cid@example.com', '2030-01-01 10:00:00', product: self::PRODUCT + 2);
        $this->saved('product:99911603', 'old@example.com', '1990-01-01 09:59:59', product: self::PRODUCT + 3);
        $this->saved('product:99911604', 'edge@example.com', '1990-01-01 10:00:00', product: self::PRODUCT + 3);
        $this->forget();
        $requests->forItem(self::ITEM, 10);

        $this->inTransaction(static fn() => $requests->forgetProducts([self::PRODUCT, self::PRODUCT + 5]));
        self::assertSame([false, false, true], [$requests->wanted(self::ITEM), $requests->wanted(self::VARIATION), $requests->wanted('product:99911602')], 'the product\'s and its variations\', the loaded ones too');
        $this->inTransaction(static fn() => $requests->forgetProducts([]));
        self::assertTrue($requests->wanted('product:99911602'), 'none named, none forgotten');

        self::assertSame(1, $this->inTransaction(static fn(): int => $requests->forgetBefore(new \DateTimeImmutable('1990-01-01 12:00:00 Europe/Sofia'))), 'before the moment, in whatever zone it is given');
        self::assertSame([false, true], [$requests->wanted('product:99911603'), $requests->wanted('product:99911604')], 'the moment itself is kept');

        $request = $requests->forItem('product:99911602', 1)[0];
        $this->inTransaction(static fn() => $requests->remove($request));
        $this->forget();
        self::assertFalse($requests->wanted('product:99911602'));
    }

    /** A request is saved and forgotten in one of the shop's transactions only, as the real store writes. */
    public function testAWriteNeedsATransaction(): void
    {
        $requests = $this->requests();
        $this->saved(self::ITEM, 'ann@example.com', '2030-01-01 10:00:00');
        $kept = $requests->forItem(self::ITEM, 1)[0];
        $refused = 0;
        foreach ([
            static fn() => $requests->save(new BackInStockRequest(self::VARIATION, self::PRODUCT, self::EMAIL . 'out@example.com', null, new \DateTimeImmutable('2030-01-01 10:00:00 UTC'))),
            static fn() => $requests->remove($kept),
            static fn() => $requests->forgetEmail(self::EMAIL . 'ann@example.com'),
            static fn() => $requests->forgetProducts([self::PRODUCT]),
            static fn() => $requests->forgetBefore(new \DateTimeImmutable('2031-01-01 UTC')),
        ] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(5, $refused, 'every write outside a transaction is refused');
        self::assertSame([true, false], [$requests->has(self::ITEM, self::EMAIL . 'ann@example.com'), $requests->wanted(self::VARIATION)], 'nothing taken away, nothing kept');
    }

    private function saved(string $item, string $email, string $at, ?string $locale = null, int $product = self::PRODUCT): string
    {
        $requests = $this->requests();
        $this->inTransaction(static fn() => $requests->save(new BackInStockRequest($item, $product, self::EMAIL . $email, $locale, new \DateTimeImmutable($at . ' UTC'))));

        return self::EMAIL . $email;
    }
}
