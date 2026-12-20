<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Exchange\Domain\ExportChoices;
use OrillaCart\Exchange\Infrastructure\WordPress\OptionExportChoices;
use OrillaCart\Tests\Fixtures\Exchange\ExportChoicesContract;

/** The chosen export columns as the site keeps them, to the same contract as the tests' (InMemoryExportChoicesTest). */
final class OptionExportChoicesTest extends ExportChoicesContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionExportChoices::OPTION, null);
        delete_option(OptionExportChoices::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionExportChoices::OPTION) : update_option(OptionExportChoices::OPTION, $this->before, false);
    }

    protected function choices(): ExportChoices
    {
        return new OptionExportChoices();
    }
}
