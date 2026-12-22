<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Packages;

use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/** The extensions of a test, which refuses a write outside a transaction as the database's contract does. */
final class PackagesInMemory implements PackageRepository
{
    use WrittenInTransactions;

    /** @var array<string, Package> */
    private array $packages = [];

    public function __construct(ImmediateTransactions $transactions)
    {
        $this->transactions = $transactions;
    }

    public function all(): array
    {
        return array_values($this->packages);
    }

    public function find(string $slug): ?Package
    {
        return $this->packages[$slug] ?? null;
    }

    public function save(Package $package): void
    {
        $this->written('An extension');
        $this->packages[$package->slug()] = $package;
    }

    public function remove(Package $package): void
    {
        $this->written('An extension');
        unset($this->packages[$package->slug()]);
    }
}
