<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Records\Domain\AddOnField;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCartExtensions\Packages\Application\ObjectDefinitions;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use PHPUnit\Framework\TestCase;

/**
 * One rule for time in an extension's records (design 79, decision 6; PLAN 1087): a date or a moment written
 * without a zone is the shop's, a moment is kept and compared in UTC, and "tomorrow" is the shop's clock's. Before,
 * a record's dates were read in PHP's zone (UTC under WordPress), so a filter against time.now() was off by the
 * shop's offset.
 */
final class ExtensionDatesTest extends TestCase
{
    private const array DECLARED = ['due' => ['datetime', []], 'day' => ['date', []]];

    public function testAMomentWithoutAZoneIsTheShopsAndKeptWithItsOffset(): void
    {
        $checked = ObjectDefinitions::check(self::DECLARED, ['due' => '2026-12-19 10:00', 'day' => '2026-12-19T23:30:00+00:00'], false, self::now());

        self::assertSame('2026-12-19T10:00:00+02:00', $checked['due'], 'ten in the shop, as time.now() writes it');
        self::assertSame('2026-12-20', $checked['day'], 'half past eleven in London is the next day in Sofia');
        self::assertSame('2026-12-20', ObjectDefinitions::check(self::DECLARED, ['day' => 'tomorrow'], false, self::now())['day'], 'from the shop\'s clock');
    }

    public function testAQueryComparesMomentsInUtcAndDaysAsTheShopsDays(): void
    {
        $query = ObjectDefinitions::query(['where' => ['due <' => '2026-12-19 10:00', 'day' => '2026-12-19T01:00:00+02:00', 'created_at >=' => '2026-12-19T10:00:00+02:00', 'due in' => ['2026-12-19 12:00', null]]], self::DECLARED, ['due', 'day'], self::now());

        self::assertEquals([
            'due <' => new \DateTimeImmutable('2026-12-19 08:00', new \DateTimeZone('UTC')),
            'day' => '2026-12-19',
            'created_at >=' => new \DateTimeImmutable('2026-12-19 08:00', new \DateTimeZone('UTC')),
            'due in' => [new \DateTimeImmutable('2026-12-19 10:00', new \DateTimeZone('UTC')), null],
        ], $query->where);
    }

    public function testAQueryWithNoDateIsRefusedBeforeItIsMade(): void
    {
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('The field "due" is compared with a date, not "soon".');
        ObjectDefinitions::query(['where' => ['due <' => 'soon']], self::DECLARED, ['due'], self::now());
    }

    public function testAMomentIsIndexedInUtc(): void
    {
        $indexed = static function (AddOnField $value): ?\DateTimeImmutable {
            $date = new \ReflectionProperty(AddOnField::class, 'valueDate')->getValue($value);

            return $date instanceof \DateTimeImmutable ? $date : null;
        };

        $moment = $indexed(new AddOnField(RecordOwner::plugin('extensions', 'x'), AddOnField::OBJECT, 1, 'due', '2026-12-19T10:00:00+02:00'));
        self::assertNotNull($moment);
        // Doctrine writes the wall clock: it must be UTC's.
        self::assertSame('2026-12-19 08:00:00', $moment->format('Y-m-d H:i:s'));
        $day = $indexed(new AddOnField(RecordOwner::plugin('extensions', 'x'), AddOnField::OBJECT, 1, 'day', '2026-12-19'));
        self::assertSame('2026-12-19 00:00:00 UTC', $day?->format('Y-m-d H:i:s T'));
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-19 12:00:00', new \DateTimeZone('Europe/Sofia'));
    }
}
