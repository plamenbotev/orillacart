<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Domain\AlertedStock;
use OrillaCart\Tests\Fixtures\Notifications\AlertedStockContract;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryAlertedStock;

/** The tests' items told low, to the same contract as the site's (OptionAlertedStockTest). */
final class InMemoryAlertedStockTest extends AlertedStockContract
{
    protected function alerted(): AlertedStock
    {
        return new InMemoryAlertedStock();
    }
}
