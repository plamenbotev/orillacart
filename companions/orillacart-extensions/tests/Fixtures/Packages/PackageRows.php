<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageFile;

/**
 * What InMemoryPackageRepository keeps, for the repositories of several requests to share.
 *
 * @phpstan-import-type PackageValues from Package
 */
final class PackageRows
{
    public int $last = 0;
    /** @var array<string, array{id: int, revision: int, values: PackageValues, files: array<string, PackageFile>}> by slug */
    public array $rows = [];
}
