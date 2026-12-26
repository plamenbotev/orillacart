<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageFile;
use OrillaCartExtensions\Packages\Domain\PackageVersion;
use OrillaCartExtensions\Packages\Domain\PackageVersions;

/** Held to PackageVersionsContract with the database's. */
final class InMemoryPackageVersions implements PackageVersions
{
    /** @var array<int, list<PackageVersion>> by the extension's id, newest first */
    private array $versions = [];

    public function keep(Package $package, string $note, \DateTimeImmutable $at, bool $byKey = false): PackageVersion
    {
        $files = array_column(array_map(static fn(PackageFile $file): array => [$file->path(), $file->content()], $package->files()), 1, 0);
        $version = new PackageVersion((($this->of($package)[0] ?? null)?->number() ?? 0) + 1, mb_substr($note, 0, PackageVersion::MAX_NOTE_LENGTH), $files, $package->checksum(), $at, $byKey);
        $all = [$version, ...$this->of($package)];
        $past = PackageVersion::past($all);
        $this->versions[$package->id()] = array_values(array_filter($all, static fn(PackageVersion $kept): bool => !\in_array($kept->number(), $past, true)));

        return $version;
    }

    public function enabled(Package $package): void
    {
        $latest = $this->of($package)[0] ?? null;
        if ($latest !== null) {
            $this->versions[$package->id()][0] = new PackageVersion($latest->number(), $latest->note(), $latest->files(), $latest->checksum(), $latest->createdAt(), $latest->byKey(), true);
        }
    }

    public function of(Package $package): array
    {
        return $this->versions[$package->id()] ?? [];
    }

    public function find(Package $package, int $number): ?PackageVersion
    {
        return array_find($this->of($package), static fn(PackageVersion $version): bool => $version->number() === $number);
    }

    public function forget(Package $package): void
    {
        unset($this->versions[$package->id()]);
    }
}
