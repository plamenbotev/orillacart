<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Settings\Application\CurrencyChoice;
use OrillaCart\Tests\Fixtures\Settings\ChosenCurrency;
use OrillaCart\Tests\Fixtures\Settings\CurrencyChoiceContract;

/** The tests' currency choice, to the same contract as the site's (ShopperCurrencyTest). */
final class ChosenCurrencyTest extends CurrencyChoiceContract
{
    protected function choice(): CurrencyChoice
    {
        return new ChosenCurrency();
    }
}
