<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Domain;

use OrillaCart\Shared\Domain\RuleViolation;

/** The tables extensions are kept in are not there, or not at their last step: no extension is read, run or changed. */
final class ExtensionsNotReady extends RuleViolation
{
    public function __construct()
    {
        parent::__construct('The extensions\' tables in the database are not up to date, so no extension runs. Tools → Site Health says what failed.', 'orillacart_extensions_not_ready');
    }
}
