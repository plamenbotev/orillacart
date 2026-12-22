<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Shared\Domain\RuleViolation;

/** An import or a zip names the id of an installed extension, and the request did not ask to replace it (PLAN 965). */
final class PackageAlreadyInstalled extends RuleViolation
{
    public function __construct(public readonly string $id, public readonly string $name)
    {
        parent::__construct('An extension with the id "%1$s" is installed: %2$s. Its files are replaced only when you ask for that: import the file again and choose to replace it.', 'orillacart_extension_installed', values: [$id, $name]);
    }
}
