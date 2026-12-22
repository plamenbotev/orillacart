<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use OrillaCartExtensions\Scripting\Domain\Ast\Program;

/**
 * What a package's declarations may say: the kinds there are, the name and words each takes, its options, the
 * functions the shop calls on it and with how many arguments. The language knows none of it; the module that runs
 * the declarations does, and the compiler asks it, so a misspelt kind or an event that does not exist is a finding
 * when the package is checked, not an extension that never runs.
 */
interface DeclarationRules
{
    /**
     * @return list<Finding>
     */
    public function check(Program $program): array;
}
