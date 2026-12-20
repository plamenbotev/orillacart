<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Customers;

use OrillaCart\Customers\Domain\CustomerNote;
use OrillaCart\Customers\Domain\CustomerNoteRepository;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

final class InMemoryCustomerNotes implements CustomerNoteRepository
{
    use WrittenInTransactions;

    /** @var array<int, CustomerNote> */
    public array $notes = [];
    private int $nextId = 1;

    public function ofCustomer(int $customerId): array
    {
        $notes = array_values(array_filter($this->notes, static fn(CustomerNote $note): bool => $note->customerId() === $customerId));
        // Newest first by when written, as the database orders them, not as saved (PLAN 1160).
        usort($notes, static fn(CustomerNote $a, CustomerNote $b): int => [$b->createdAt(), $b->id()] <=> [$a->createdAt(), $a->id()]);

        return $notes;
    }

    public function find(int $id): ?CustomerNote
    {
        return $this->notes[$id] ?? null;
    }

    public function save(CustomerNote $note): void
    {
        $this->written('A customer note');
        $id = new \ReflectionProperty(CustomerNote::class, 'id');
        if ($id->getValue($note) === null) {
            $id->setValue($note, $this->nextId++);
        }
        $this->notes[$note->id()] = $note;
    }

    public function remove(CustomerNote $note): void
    {
        $this->written('A customer note');
        unset($this->notes[$note->id()]);
    }

    public function removeOfCustomer(int $customerId): void
    {
        $this->written('A customer note');
        $this->notes = array_filter($this->notes, static fn(CustomerNote $note): bool => $note->customerId() !== $customerId);
    }
}
