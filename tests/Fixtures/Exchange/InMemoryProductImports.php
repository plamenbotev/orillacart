<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Exchange;

use OrillaCart\Exchange\Domain\ProductImport;
use OrillaCart\Exchange\Domain\ProductImportRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

final class InMemoryProductImports implements ProductImportRepository
{
    use WrittenInTransactions;

    /** @var array<int, ProductImport> */
    public array $imports = [];
    private int $nextId = 1;

    public function find(int $id): ?ProductImport
    {
        // A copy, as the database gives: what is changed on it is kept only once saved.
        return isset($this->imports[$id]) ? clone $this->imports[$id] : null;
    }

    public function latest(): ?ProductImport
    {
        return $this->imports === [] ? null : clone $this->imports[max(array_keys($this->imports))];
    }

    public function save(ProductImport $import): void
    {
        MappedKeys::refuseTooLong($import);
        $this->written('A product import');
        $id = new \ReflectionProperty(ProductImport::class, 'id');
        if ($id->getValue($import) === null) {
            $id->setValue($import, $this->nextId++);
        }
        $this->imports[$import->id()] = clone $import;
    }

    /** @var int how many times progress was written */
    public int $progressed = 0;

    /**
     * Thrown by a progress written once this many more were, as a database gone away would. The test's failure, not
     * what the database holds: a rollback does not put it back (hooked, so ImmediateTransactions leaves it be), as
     * the work's progress is written in a transaction (PLAN 1159).
     */
    public ?\Throwable $breaks = null {
        set => $value;
    }
    public int $breaksAfter = 0 {
        set => $value;
    }

    public function progress(ProductImport $import): void
    {
        if ($this->breaks !== null && $this->breaksAfter-- <= 0) {
            [$breaks, $this->breaks] = [$this->breaks, null];

            throw $breaks;
        }
        $this->written('A product import\'s progress');
        ++$this->progressed;
        // As the database: the record by id, never a second one; nothing for one discarded meanwhile.
        if (isset($this->imports[$import->id()])) {
            $this->imports[$import->id()] = clone $import;
        }
    }

    public function remove(ProductImport $import): void
    {
        $this->written('A product import');
        unset($this->imports[$import->id()]);
    }
}
