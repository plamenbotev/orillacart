<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

use OrillaCartExtensions\Scripting\Domain\Refusal;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

final class PackageRuleViolation extends Refusal
{
    /** An example that cannot be read; the error names the file, what is wrong with it and where. */
    public static function example(ScriptError $e): self
    {
        return new self('An example cannot be read: %s', 'orillacart_invalid_extension_example', $e, values: [$e->getMessage()]);
    }
}
