<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Scripting\Domain\Refusal;

/**
 * An import or a zip names the id of an installed extension, and the request did not ask to replace it (PLAN 965). The
 * answer names the installed one, for the screen that asks whether to.
 */
final class PackageAlreadyInstalled extends Refusal
{
    public function __construct(public readonly string $id, public readonly string $name)
    {
        parent::__construct('An extension with the id "%1$s" is installed: %2$s. Its files are replaced only when you ask for that: import the file again and choose to replace it.', 'orillacart_extension_installed', values: [$id, $name], status: 409, details: ['extension' => ['id' => $id, 'name' => $name]]);
    }
}
