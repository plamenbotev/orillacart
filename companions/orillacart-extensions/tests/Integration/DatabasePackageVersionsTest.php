<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageVersions;
use OrillaCart\Packages\Infrastructure\Database\DatabasePackageRepository;
use OrillaCart\Packages\Infrastructure\Database\DatabasePackageVersions;
use OrillaCart\Tests\Fixtures\Packages\PackageVersionsContract;
use Psr\Log\NullLogger;

/** The versions in MySQL, to the same contract as the tests' (InMemoryPackageVersionsTest). */
final class DatabasePackageVersionsTest extends PackageVersionsContract
{
    use ExtensionTablesInMySql;

    protected function versions(): PackageVersions
    {
        return new DatabasePackageVersions($this->tables());
    }

    protected function package(): Package
    {
        $package = new Package(self::SLUG, 'Contract', new \DateTimeImmutable('2026-12-22 10:00', new \DateTimeZone('UTC')));
        new DatabasePackageRepository($this->tables(), new NullLogger())->save($package);

        return $package;
    }

    public function testTheVersionsGoWithTheirExtension(): void
    {
        $package = $this->package();
        $this->inTransaction(fn() => $this->versions()->keep($package, 'Installed', new \DateTimeImmutable()));

        new DatabasePackageRepository($this->tables(), new NullLogger())->remove($package);

        self::assertSame([], $this->versions()->of($package));
    }
}
