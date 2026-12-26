<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageVersions;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabasePackageRepository;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabasePackageVersions;
use OrillaCartExtensions\Packages\Infrastructure\SiteKeys;
use OrillaCartExtensions\Tests\Fixtures\Packages\PackageVersionsContract;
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
        new DatabasePackageRepository($this->tables(), new NullLogger(), new SiteKeys())->save($package);

        return $package;
    }

    public function testTheVersionsGoWithTheirExtension(): void
    {
        $package = $this->package();
        $this->inTransaction(fn() => $this->versions()->keep($package, 'Installed', new \DateTimeImmutable()));

        new DatabasePackageRepository($this->tables(), new NullLogger(), new SiteKeys())->remove($package);

        self::assertSame([], $this->versions()->of($package));
    }
}
