<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageVersions;
use OrillaCart\Tests\Fixtures\Packages\InMemoryPackageVersions;
use OrillaCart\Tests\Fixtures\Packages\PackageVersionsContract;

/** The tests' versions, to the same contract as the database's (DatabasePackageVersionsTest). */
final class InMemoryPackageVersionsTest extends PackageVersionsContract
{
    private ?InMemoryPackageVersions $versions = null;

    protected function versions(): PackageVersions
    {
        return $this->versions ??= new InMemoryPackageVersions();
    }

    protected function package(): Package
    {
        $package = new Package(self::SLUG, 'Contract', new \DateTimeImmutable('2026-12-22 10:00', new \DateTimeZone('UTC')));
        $package->saved(1, 1);

        return $package;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $work();
    }
}
