<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Customers;

use OrillaCart\Customers\Domain\CustomerNote;
use OrillaCart\Customers\Domain\CustomerNoteRepository;
use OrillaCart\Tests\Fixtures\WritesNeedATransaction;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of notes about customers does, MySQL's and the tests' alike (PLAN 1160): a customer's notes
 * newest first by when they were written, whatever order they were saved in; a note whole at its longest; the
 * notes about one customer gone with their account, the others' kept.
 */
abstract class CustomerNoteRepositoryContract extends TestCase
{
    use WritesNeedATransaction;

    /** Customers no shop has. */
    protected const int CUSTOMER = 999_999_160;

    abstract protected function notes(): CustomerNoteRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testACustomersNotesAreNewestFirst(): void
    {
        $tuesday = $this->saved(self::CUSTOMER, 'Called on Tuesday', '2030-01-08 10:00:00');
        $monday = $this->saved(self::CUSTOMER, 'Called on Monday', '2030-01-07 10:00:00');
        $againTuesday = $this->saved(self::CUSTOMER, 'Called again', '2030-01-08 10:00:00');
        $this->saved(self::CUSTOMER + 1, 'Someone else', '2030-01-09 10:00:00');
        $this->forget();

        self::assertSame([$againTuesday, $tuesday, $monday], array_map(static fn(CustomerNote $note): int => $note->id(), $this->notes()->ofCustomer(self::CUSTOMER)), 'by when written, the later saved first among those of one moment');
        self::assertSame([], $this->notes()->ofCustomer(self::CUSTOMER + 2));
    }

    public function testANoteIsKeptWholeAndFoundUntilItIsRemoved(): void
    {
        $text = str_repeat('é', CustomerNote::MAX_LENGTH);
        $id = $this->saved(self::CUSTOMER, $text, '2030-01-07 10:00:00');
        $this->forget();
        $notes = $this->notes();

        $note = $notes->find($id) ?? self::fail('saved');
        self::assertSame([self::CUSTOMER, $text, '2030-01-07 10:00:00'], [$note->customerId(), $note->text(), $note->createdAt()->format('Y-m-d H:i:s')], 'whole, at its longest');
        $this->inTransaction(static fn() => $notes->remove($note));
        $this->forget();
        self::assertNull($notes->find($id));
    }

    public function testTheNotesAboutACustomerGoWithTheirAccount(): void
    {
        $gone = $this->saved(self::CUSTOMER, 'One', '2030-01-07 10:00:00');
        $this->saved(self::CUSTOMER, 'Two', '2030-01-07 11:00:00');
        $kept = $this->saved(self::CUSTOMER + 1, 'Kept', '2030-01-07 12:00:00');
        $notes = $this->notes();
        self::assertNotNull($notes->find($gone), 'loaded by the request before they go');

        $this->inTransaction(static fn() => $notes->removeOfCustomer(self::CUSTOMER));
        self::assertNull($notes->find($gone), 'not found again by the request that removed it (PLAN 1184)');
        $this->forget();

        self::assertSame([], $notes->ofCustomer(self::CUSTOMER));
        self::assertSame([$kept], array_map(static fn(CustomerNote $note): int => $note->id(), $notes->ofCustomer(self::CUSTOMER + 1)));
    }

    /** PLAN 1194: notes are written in one of the shop's transactions only. */
    public function testAWriteNeedsATransaction(): void
    {
        $notes = $this->notes();
        $id = $this->saved(self::CUSTOMER, 'Kept', '2030-01-07 10:00:00');
        $note = $notes->find($id) ?? self::fail('saved');

        self::assertRefusedOutsideATransaction([
            'save' => static fn() => $notes->save(new CustomerNote(self::CUSTOMER, 'Never', null, new \DateTimeImmutable('2030-01-07 11:00:00', new \DateTimeZone('UTC')))),
            'remove' => static fn() => $notes->remove($note),
            'remove a customer\'s' => static fn() => $notes->removeOfCustomer(self::CUSTOMER),
        ]);
        $this->forget();
        self::assertSame([$id], array_map(static fn(CustomerNote $note): int => $note->id(), $notes->ofCustomer(self::CUSTOMER)), 'nothing changed');
    }

    /** @return int the note's id */
    private function saved(int $customer, string $text, string $at): int
    {
        $notes = $this->notes();
        $note = new CustomerNote($customer, $text, null, new \DateTimeImmutable($at, new \DateTimeZone('UTC')));
        $this->inTransaction(static fn() => $notes->save($note));

        return $note->id();
    }
}
