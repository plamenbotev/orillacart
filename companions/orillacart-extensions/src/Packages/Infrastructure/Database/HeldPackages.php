<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageFile;

/**
 * One object for each extension in a request: whoever read one earlier sees what is saved of it since. What someone
 * changed and did not save stays theirs alone: the next to ask is given the extension as it is saved, so a change that
 * was refused, or rolled back, is never saved with a later one.
 *
 * @phpstan-import-type PackageValues from Package
 */
final class HeldPackages
{
    /** @var array<string, Package> */
    private array $held = [];

    /**
     * The extension of a row just read.
     *
     * @param PackageValues                   $values
     * @param \Closure(): list<PackageFile> $files
     */
    public function of(string $slug, int $id, int $revision, array $values, \Closure $files): Package
    {
        $held = $this->held[$slug] ?? null;
        if ($held === null || !$held->isSaved()) {
            return $this->held[$slug] = Package::read($slug, $id, $revision, $values, $files);
        }
        if ($held->id() !== $id || $held->revision() !== $revision || $held->values() !== $values) {
            $held->reread($id, $revision, $values, $files);
        }

        return $held;
    }

    public function saved(Package $package): void
    {
        $this->held[$package->slug()] = $package;
    }

    public function removed(Package $package): void
    {
        unset($this->held[$package->slug()]);
    }
}
