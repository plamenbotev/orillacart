<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Exchange;

use OrillaCart\Exchange\Application\ColumnNames;
use OrillaCart\Tests\Fixtures\Exchange\ColumnNamesContract;
use OrillaCart\Tests\Fixtures\Exchange\EnglishColumnNames;

/** The tests' names of the export columns, to the same contract as the site's (TranslatedColumnNamesTest). */
final class EnglishColumnNamesTest extends ColumnNamesContract
{
    protected function names(): ColumnNames
    {
        return new EnglishColumnNames();
    }
}
