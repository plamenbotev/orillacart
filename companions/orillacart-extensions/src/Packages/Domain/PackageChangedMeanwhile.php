<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

use OrillaCartExtensions\Scripting\Domain\Refusal;

/** An extension was saved or uninstalled since it was read: this save would undo that, so nothing of it is saved. */
final class PackageChangedMeanwhile extends Refusal
{
    public function __construct()
    {
        parent::__construct('It was changed meanwhile: look again, then make your change once more.', 'orillacart_changed_meanwhile', status: 409);
    }
}
