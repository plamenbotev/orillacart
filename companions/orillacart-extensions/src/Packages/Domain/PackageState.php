<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/**
 * Where an extension stands: written but not yet running, running, switched off by a manager, or kept as
 * enabled with something else than a manager enabled (its files or permissions were changed past the shop, or the site's
 * keys changed): that one does not run until it is enabled again.
 */
enum PackageState: string
{
    case Draft = 'draft';
    case Enabled = 'enabled';
    case Disabled = 'disabled';
    /** Told as it is read, and never kept. */
    case Unapproved = 'unapproved';

    public function runs(): bool
    {
        return $this === self::Enabled;
    }
}
