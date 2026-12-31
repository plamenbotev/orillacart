<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Settings\Application\Dto\ShopLocation;
use OrillaCart\Settings\Application\Dto\UpdateSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** A change of one part of the shop's settings keeps every other: none is copied by hand. */
final class SettingsChangesTest extends TestCase
{
    public function testEachPartialChangeKeepsTheRest(): void
    {
        $settings = new TestShop()->settingsService;
        // Every field other than its default, so one that is not kept shows.
        $all = new UpdateSettings('USD', 1, 'lb', 'in', 'US', 'NY', '10001', '$', 'before', true, true, ['US', 'BG'], true, true, 5, 9, 20, '15.5', 'placed', 'charged', 400, 7, 'refuse', true, 'JP');
        $defaults = new UpdateSettings('EUR', null, 'kg', 'cm', null, null);
        foreach (get_object_vars($all) as $field => $value) {
            self::assertNotSame(get_object_vars($defaults)[$field], $value, "{$field} is set to other than its default");
        }
        $before = $settings->update($all);
        self::assertEquals($all, UpdateSettings::keeping($before));

        $ruled = $settings->consumerRules(30, false);
        self::assertEquals(['returnDays' => 30, 'showLowestPrice' => false] + get_object_vars($before), get_object_vars($ruled));

        $sold = $settings->sellTo(null);
        self::assertEquals(['sellTo' => null] + get_object_vars($ruled), get_object_vars($sold));

        $moved = $settings->locate(new ShopLocation('BG', null, '1000', 'USD', 'US$', 'after', 'kg', 'cm'));
        self::assertEquals(['shopCountry' => 'BG', 'shopState' => null, 'shopPostcode' => '1000', 'currencySign' => 'US$', 'currencyPosition' => 'after', 'weightUnit' => 'kg', 'dimensionUnit' => 'cm'] + get_object_vars($sold), get_object_vars($moved));

        self::assertNull($settings->locate(new ShopLocation('BG', null, '1000', 'EUR', '', 'after', 'kg', 'cm'))->fewerDecimals, 'a new currency starts with its own decimals');
    }
}
