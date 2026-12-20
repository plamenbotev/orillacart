<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Settings\Application\CurrencyChoice;
use OrillaCart\Tests\Fixtures\Settings\CurrencyChoiceContract;

/** The shopper's currency as the site reads it from the request, to the same contract as the tests' (ChosenCurrencyTest). */
final class ShopperCurrencyTest extends CurrencyChoiceContract
{
    private const string COOKIE = 'orillacart_currency';

    private mixed $before = null;

    protected function tearDown(): void
    {
        unset($_COOKIE[self::COOKIE]);
        if ($this->before !== null) {
            $_COOKIE[self::COOKIE] = $this->before;
        }
    }

    protected function choice(): CurrencyChoice
    {
        $this->before = $_COOKIE[self::COOKIE] ?? null;
        unset($_COOKIE[self::COOKIE]);

        return SiteWiring::get(CurrencyChoice::class);
    }
}
