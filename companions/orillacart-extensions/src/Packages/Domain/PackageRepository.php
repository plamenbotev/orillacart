<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

interface PackageRepository
{
    /** @return list<Package> by name */
    public function all(): array;

    public function find(string $slug): ?Package;

    /** To change it, in a transaction: others who change it wait until that ends, so none is refused for coming second. */
    public function locked(string $slug): ?Package;

    public function save(Package $package): void;

    public function remove(Package $package): void;
}
