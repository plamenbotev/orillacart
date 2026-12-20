<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Invoicing;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Invoicing\Domain\Invoice;
use OrillaCart\Invoicing\Domain\InvoiceKind;
use OrillaCart\Invoicing\Domain\InvoiceRepository;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of invoices does, MySQL's and the tests' alike (PLAN 1160): an invoice found by its number as
 * the database compares it, an order's invoices oldest first, the orders found by a part of a number, one invoice a
 * number, a series' counter made at 1 and locked, and the writes that need a transaction. The real side shares its
 * tables with the site's: the run's numbers and series hold its own tag, and its invoices name real orders.
 */
abstract class InvoiceRepositoryContract extends TestCase
{
    /** The first of the tests' orders: the fakes need none to be there. */
    private const int ORDER = 990_116_031;

    private string $tag = '';

    abstract protected function invoices(): InvoiceRepository;

    /**
     * Runs the work as the shop does: in a transaction.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** As a new request would: what the side holds in memory is read again from where it keeps it. */
    abstract protected function forget(): void;

    protected function setUp(): void
    {
        $this->tag = 'ZI' . strtoupper(bin2hex(random_bytes(3)));
    }

    /** The test's n-th order, which its rows name: the real side makes a real one, as the order's key asks. */
    protected function order(int $which = 0): int
    {
        return self::ORDER + $which;
    }

    /** What the run's numbers and series start with, for the real side to take away what it made. */
    protected function tag(): string
    {
        return $this->tag;
    }

    public function testWhatIsNotThereIsNullOrNone(): void
    {
        $invoices = $this->invoices();

        self::assertNull($invoices->findByNumber("{$this->tag}-1"));
        self::assertSame([], $invoices->ofOrder($this->order()));
        self::assertSame([], $invoices->orderIdsNumbered($this->tag, 10));
    }

    public function testAnInvoiceIsFoundByItsNumberAsTheDatabaseComparesIt(): void
    {
        $invoices = $this->invoices();
        $invoice = $this->saved($this->invoice($this->order(), 'INV-É1'));
        $this->forget();

        self::assertSame($invoice->id(), $invoices->findByNumber("{$this->tag}-INV-É1")?->id());
        self::assertSame($invoice->id(), $invoices->findByNumber(strtolower($this->tag) . '-inv-e1')?->id(), 'letter case and accents aside');
        $found = $invoices->findByNumber("{$this->tag}-INV-É1");
        self::assertSame([$this->order(), InvoiceKind::Invoice, '12.5000', 'EUR', ['name' => 'Orilla Ltd']], [$found?->orderId(), $found?->kind(), $found?->amount()->toFixed(), $found?->currency(), $found?->seller()]);
    }

    public function testAnOrdersInvoicesComeOldestFirst(): void
    {
        $invoices = $this->invoices();
        $first = $this->saved($this->invoice($this->order(), '3'));
        $this->saved($this->invoice($this->order(1), '1'));
        $credit = $this->saved($this->invoice($this->order(), '2', InvoiceKind::CreditNote));
        $this->forget();

        self::assertSame([$first->id(), $credit->id()], array_map(static fn(Invoice $invoice): int => $invoice->id(), $invoices->ofOrder($this->order())), 'as they were saved');
    }

    public function testOrdersAreFoundByAPartOfANumber(): void
    {
        $invoices = $this->invoices();
        $this->saved($this->invoice($this->order(), 'A-10'));
        $this->saved($this->invoice($this->order(), 'A-11', InvoiceKind::CreditNote));
        $this->saved($this->invoice($this->order(1), 'B_10'));
        $this->forget();

        self::assertSame([$this->order(), $this->order(1)], self::sorted($invoices->orderIdsNumbered(strtolower($this->tag), 10)), 'each order once, letter case aside');
        self::assertSame([$this->order(1)], $invoices->orderIdsNumbered("{$this->tag}-B_", 10), 'an underscore is a character searched for');
        self::assertSame([], $invoices->orderIdsNumbered("{$this->tag}-A_", 10));
        self::assertCount(1, $invoices->orderIdsNumbered($this->tag, 1), 'up to the limit');
    }

    public function testANumberIsOneInvoices(): void
    {
        $this->saved($this->invoice($this->order(), 'TWICE'));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved($this->invoice($this->order(1), 'twice'));
    }

    public function testASeriesCounterStartsAtOneAndMovesOnWhenSaved(): void
    {
        $invoices = $this->invoices();
        $series = "{$this->tag}-S";

        $first = $this->inTransaction(static function () use ($invoices, $series): int {
            $counter = $invoices->lockedCounter($series);
            $number = $counter->take();
            $invoices->saveCounter($counter);

            return $number;
        });
        $this->forget();
        $second = $this->inTransaction(static fn(): int => $invoices->lockedCounter(strtolower($series))->take());

        self::assertSame([1, 2], [$first, $second], 'one series, letter case aside');
    }

    public function testALockedCounterAndAWriteNeedATransaction(): void
    {
        $invoices = $this->invoices();
        $refused = 0;
        foreach ([
            fn() => $invoices->lockedCounter("{$this->tag}-L"),
            fn() => $invoices->save($this->invoice($this->order(), 'REFUSED')),
        ] as $work) {
            try {
                $work();
            } catch (\LogicException) {
                ++$refused;
            }
            $this->forget();
        }

        self::assertSame(2, $refused, 'a counter locked and an invoice saved outside a transaction are refused');
        self::assertNull($invoices->findByNumber("{$this->tag}-REFUSED"), 'the refused save kept nothing');
    }

    private function invoice(int $order, string $number, InvoiceKind $kind = InvoiceKind::Invoice): Invoice
    {
        return new Invoice($order, $kind, "{$this->tag}-{$number}", Money::of('12.5'), 'EUR', ['name' => 'Orilla Ltd'], new \DateTimeImmutable('2026-12-20 10:00:00 UTC'));
    }

    private function saved(Invoice $invoice): Invoice
    {
        $invoices = $this->invoices();
        $this->inTransaction(static fn() => $invoices->save($invoice));

        return $invoice;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private static function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }
}
