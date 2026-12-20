<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Exchange;

use OrillaCart\Exchange\Domain\ExportChoices;
use OrillaCart\Tests\Fixtures\Exchange\ExportChoicesContract;
use OrillaCart\Tests\Fixtures\Exchange\InMemoryExportChoices;

/** The tests' chosen export columns, to the same contract as the site's (OptionExportChoicesTest). */
final class InMemoryExportChoicesTest extends ExportChoicesContract
{
    protected function choices(): ExportChoices
    {
        return new InMemoryExportChoices();
    }
}
