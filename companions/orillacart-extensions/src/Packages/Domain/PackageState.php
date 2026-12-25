<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/** Where an extension stands: written but not yet running, running, or switched off by a manager. */
enum PackageState: string
{
    case Draft = 'draft';
    case Enabled = 'enabled';
    case Disabled = 'disabled';

    public function runs(): bool
    {
        return $this === self::Enabled;
    }
}
