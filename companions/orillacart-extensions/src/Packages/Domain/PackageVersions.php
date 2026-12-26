<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/** Where an extension's versions are kept: the last PackageVersion::KEPT of each, newest first. */
interface PackageVersions
{
    /**
     * Keeps the package's files as they are now as its next version, and lets those go that are past (PackageVersion::past()).
     *
     * @param bool $byKey whether a request with a key saved them, and not a person logged in
     */
    public function keep(Package $package, string $note, \DateTimeImmutable $at, bool $byKey = false): PackageVersion;

    /** The extension was enabled with the files of its latest version. */
    public function enabled(Package $package): void;

    /** @return list<PackageVersion> newest first */
    public function of(Package $package): array;

    public function find(Package $package, int $number): ?PackageVersion;

    /** Lets every version of the package go: on uninstalling, before the package itself. */
    public function forget(Package $package): void;
}
