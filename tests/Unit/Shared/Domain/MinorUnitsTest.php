<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Domain;

use OrillaCart\Shared\Domain\MinorUnits;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1132: amounts in a currency's smallest unit by ISO 4217, both ways, whatever the shop shows.
 */
final class MinorUnitsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function amounts(): iterable
    {
        yield 'euros in cents' => ['EUR', '12.34', 1234, '12.34'];
        yield 'forints in fillér, though a shop shows them whole' => ['HUF', '1990', 199000, '1990.00'];
        yield 'yen whole' => ['JPY', '1500', 1500, '1500'];
        yield 'dinars in fils' => ['KWD', '12.345', 12345, '12.345'];
        yield 'less than nothing' => ['EUR', '-0.05', -5, '-0.05'];
    }

    #[DataProvider('amounts')]
    public function testAmountsAreCountedInIsoMinorUnitsBothWays(string $currency, string $amount, int $minor, string $major): void
    {
        self::assertSame($minor, MinorUnits::of(Money::of($amount), $currency));
        self::assertSame($major, MinorUnits::major($minor, $currency));
    }

    public function testAnApiThatCountsOtherwiseGivesItsOwnExponent(): void
    {
        // Stripe counts Icelandic krónur, whole by ISO, in hundredths.
        self::assertSame(150000, MinorUnits::at(Money::of('1500'), 2));
        self::assertSame('1500.00', MinorUnits::majorAt(150000, 2));
    }
}
