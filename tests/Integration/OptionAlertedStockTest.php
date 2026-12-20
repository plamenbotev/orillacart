<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Domain\AlertedStock;
use OrillaCart\Notifications\Infrastructure\WordPress\OptionAlertedStock;
use OrillaCart\Tests\Fixtures\Notifications\AlertedStockContract;

/** The items told low as the site keeps them, to the same contract as the tests' (InMemoryAlertedStockTest). */
final class OptionAlertedStockTest extends AlertedStockContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionAlertedStock::OPTION, null);
        delete_option(OptionAlertedStock::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionAlertedStock::OPTION) : update_option(OptionAlertedStock::OPTION, $this->before, false);
    }

    protected function alerted(): AlertedStock
    {
        return new OptionAlertedStock();
    }
}
