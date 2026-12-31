<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Exchange;

use OrillaCart\Exchange\Application\ColumnNames;
use OrillaCart\Exchange\Application\Dto\Column;
use OrillaCart\Exchange\Application\NamedGroups;
use OrillaCart\Exchange\Application\OrderColumns;
use OrillaCart\Exchange\Application\ProductColumns;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * What every namer of the shop's export columns does, the site's and the tests' alike (PLAN 1160): on a site in
 * English, every column of the shop's own is named as the column itself names it, a stockroom's column by its
 * stockroom, and a column the namer does not know (an add-on's) as it is given.
 */
abstract class ColumnNamesContract extends TestCase
{
    abstract protected function names(): ColumnNames;

    public function testTheShopsOwnColumnsAreNamedAsTheyNameThemselves(): void
    {
        $names = $this->names();
        foreach (self::own() as $column) {
            self::assertSame($column->label, $names->of($column->id, $column->label), "the column {$column->id}");
        }
    }

    public function testAStockroomsColumnAndAnAddOnsAreNamedAsGiven(): void
    {
        $names = $this->names();
        self::assertSame('Stock: Back room', $names->of(ProductColumns::STOCK . '7', 'Stock: Back room'));
        self::assertSame('Gift wrap', $names->of('gift_wrap', 'Gift wrap'));
    }

    /** @return list<Column<covariant mixed>> the shop's own columns, of the orders and the products */
    protected static function own(): array
    {
        $shop = new TestShop();

        return [...new OrderColumns($shop->extensions, $shop->logger)->own(), ...new ProductColumns($shop->extensions, $shop->stockrooms, $shop->logger, new NamedGroups($shop->taxGroups, $shop->shippingClasses, $shop->makers))->own()];
    }
}
