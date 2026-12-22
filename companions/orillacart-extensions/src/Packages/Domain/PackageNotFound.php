<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

use OrillaCartExtensions\Scripting\Domain\Refusal;

final class PackageNotFound extends Refusal
{
    public function __construct(public readonly string $slug)
    {
        parent::__construct('There is no extension "%s".', 'orillacart_extension_not_found', values: [$slug], status: 404);
    }
}
