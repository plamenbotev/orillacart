<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageVersion;
use OrillaCartExtensions\Packages\Domain\PackageVersions;
use PHPUnit\Framework\TestCase;

/** What every keeper of an extension's versions does, the site's and the tests' alike (PLAN 1314). */
abstract class PackageVersionsContract extends TestCase
{
    protected const string SLUG = 'contract_1314_v';

    abstract protected function versions(): PackageVersions;

    /** An extension saved for the test, without a file. */
    abstract protected function package(): Package;

    abstract protected function inTransaction(\Closure $work): mixed;

    public function testAVersionHoldsTheFilesAsTheyWereByPath(): void
    {
        $package = $this->package();
        $at = new \DateTimeImmutable('2026-12-22 10:00', new \DateTimeZone('UTC'));
        $package->write('main.ocs', 'fn one() { return 1 }', $at);
        $package->write('a.md', 'Бележки', $at);
        $this->inTransaction(fn() => $this->versions()->keep($package, str_repeat('д', 130), $at));
        $package->write('a.md', 'Later', $at);
        $this->inTransaction(fn() => $this->versions()->keep($package, 'Saved a.md', $at));

        self::assertSame([2, 1], array_map(static fn(PackageVersion $version): int => $version->number(), $this->versions()->of($package)), 'newest first');
        $first = $this->versions()->find($package, 1);
        self::assertNotNull($first);
        self::assertSame(['a.md' => 'Бележки', 'main.ocs' => 'fn one() { return 1 }'], $first->files());
        self::assertSame([str_repeat('д', PackageVersion::MAX_NOTE_LENGTH), $package->checksum(), $at->getTimestamp()], [$first->note(), $first->checksum(), $first->createdAt()->getTimestamp()]);
        self::assertNull($this->versions()->find($package, 3));
    }

    /** An assistant writes without asking: what it writes does not push out what a person saved, nor what was enabled. */
    public function testWhatAKeySavesPushesOutNeitherAPersonsLatestNorTheOneEnabled(): void
    {
        $package = $this->package();
        $at = new \DateTimeImmutable('2026-12-22 10:00', new \DateTimeZone('UTC'));
        $this->inTransaction(function () use ($package, $at): void {
            $this->versions()->keep($package, 'Saved', $at);
            $this->versions()->enabled($package);
            $this->versions()->keep($package, 'Saved', $at);
            $this->versions()->keep($package, 'Saved', $at);
            for ($version = 1; $version <= PackageVersion::KEPT + 5; ++$version) {
                $this->versions()->keep($package, 'Saved', $at, true);
            }
        });

        $versions = $this->versions()->of($package);
        self::assertCount(PackageVersion::KEPT + 2, $versions);
        self::assertSame([3, 1], array_map(static fn(PackageVersion $version): int => $version->number(), \array_slice($versions, -2)));
        self::assertSame([[true, false], [false, false], [false, true]], array_map(static fn(PackageVersion $version): array => [$version->byKey(), $version->enabled()], \array_slice($versions, -3)));
    }

    public function testTheOldestGoPastTheLatestFew(): void
    {
        $package = $this->package();
        $at = new \DateTimeImmutable('2026-12-22 10:00', new \DateTimeZone('UTC'));
        $this->inTransaction(function () use ($package, $at): void {
            for ($version = 1; $version <= PackageVersion::KEPT + 2; ++$version) {
                $this->versions()->keep($package, 'Saved', $at);
            }
        });

        $numbers = array_map(static fn(PackageVersion $version): int => $version->number(), $this->versions()->of($package));
        self::assertSame(range(PackageVersion::KEPT + 2, 3), $numbers);

        $this->inTransaction(fn() => $this->versions()->forget($package));
        self::assertSame([], $this->versions()->of($package));
    }
}
