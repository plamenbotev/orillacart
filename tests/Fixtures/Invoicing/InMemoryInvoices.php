<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Invoicing;

use OrillaCart\Invoicing\Domain\Invoice;
use OrillaCart\Invoicing\Domain\InvoiceCounter;
use OrillaCart\Invoicing\Domain\InvoiceRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryInvoices implements InvoiceRepository
{
    /** @var array<int, Invoice> */
    public array $invoices = [];
    /** @var array<string, InvoiceCounter> */
    public array $counters = [];
    private int $nextId = 1;

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function findByNumber(string $number): ?Invoice
    {
        foreach ($this->invoices as $invoice) {
            // As the column compares: letter case and accents aside.
            if (MappedKeys::same($invoice->number(), $number)) {
                return $invoice;
            }
        }

        return null;
    }

    public function ofOrder(int $orderId): array
    {
        return array_values(array_filter($this->invoices, static fn(Invoice $invoice): bool => $invoice->orderId() === $orderId));
    }

    public function orderIdsNumbered(string $text, int $limit): array
    {
        $ids = [];
        foreach ($this->invoices as $invoice) {
            if (MappedKeys::contains($invoice->number(), $text)) {
                $ids[$invoice->orderId()] = true;
            }
        }

        return \array_slice(array_keys($ids), 0, $limit);
    }

    public function lockedCounter(string $series): InvoiceCounter
    {
        $this->transactions?->requireOpen();
        // One row a series, as its key compares: letter case and accents aside.
        foreach ($this->counters as $counter) {
            if (MappedKeys::same($counter->series(), $series)) {
                return $counter;
            }
        }

        return $this->counters[$series] = new InvoiceCounter($series);
    }

    public function save(Invoice $invoice): void
    {
        $this->transactions?->written('An invoice');
        MappedKeys::refuseDuplicate($invoice, $this->invoices);
        $id = new \ReflectionProperty(Invoice::class, 'id');
        if ($id->getValue($invoice) === null) {
            $id->setValue($invoice, $this->nextId++);
        }
        $this->invoices[$invoice->id()] = $invoice;
    }

    public function saveCounter(InvoiceCounter $counter): void
    {
        $this->transactions?->written('An invoice counter');
        $this->counters[$counter->series()] = $counter;
    }
}
