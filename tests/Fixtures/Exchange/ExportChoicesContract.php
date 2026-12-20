<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Exchange;

use OrillaCart\Exchange\Domain\ExportChoices;
use OrillaCart\Exchange\Domain\ExportKind;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the export columns the shop chose does, the site's and the tests' alike (PLAN 1160): none
 * chosen (all of them) until the shop chooses, then what it chose last, in its order, for each kind on its own; and
 * none at all chosen is a choice, not "all".
 */
abstract class ExportChoicesContract extends TestCase
{
    abstract protected function choices(): ExportChoices;

    public function testEachKindKeepsWhatWasChosenLastInItsOrder(): void
    {
        $choices = $this->choices();
        self::assertNull($choices->chosen(ExportKind::Orders), 'never chosen');
        self::assertNull($choices->chosen(ExportKind::Products));

        $choices->choose(ExportKind::Orders, ['total', 'number', 'email']);
        self::assertSame(['total', 'number', 'email'], $choices->chosen(ExportKind::Orders));
        self::assertNull($choices->chosen(ExportKind::Products), 'each kind on its own');

        $choices->choose(ExportKind::Products, ['sku', 'stock_3']);
        $choices->choose(ExportKind::Orders, ['email']);
        self::assertSame(['email'], $choices->chosen(ExportKind::Orders), 'the later replaces the earlier');
        self::assertSame(['sku', 'stock_3'], $choices->chosen(ExportKind::Products));

        $choices->choose(ExportKind::Orders, []);
        self::assertSame([], $choices->chosen(ExportKind::Orders), 'none is a choice, not all');
    }
}
