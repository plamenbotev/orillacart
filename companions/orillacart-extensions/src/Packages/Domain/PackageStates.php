<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/**
 * What a package is now, read from the database past whatever this request holds of it: whether a file written
 * for it a moment ago may still be served, when another request may have switched it off since (PLAN 978).
 */
interface PackageStates
{
    /** Package::servedStamp() as the database has it now; null for a package that is gone. */
    public function servedStamp(string $slug): ?string;
}
