<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Tax\Domain\CustomsBorder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CustomsBorderTest extends TestCase
{
    #[DataProvider('places')]
    public function testGoodsCrossACustomsBorderBothWaysOrNeither(bool $crosses, string $one, bool $oneInEu, string $other, bool $otherInEu): void
    {
        self::assertSame($crosses, CustomsBorder::between($one, $oneInEu, $other, $otherInEu));
        self::assertSame($crosses, CustomsBorder::between($other, $otherInEu, $one, $oneInEu), 'the other way');
    }

    /** @return iterable<string, array{bool, string, bool, string, bool}> */
    public static function places(): iterable
    {
        yield 'at home' => [false, 'US', false, 'US', false];
        yield 'inside the EU' => [false, 'BG', true, 'DE', true];
        yield 'the EU and the US' => [true, 'BG', true, 'US', false];
        yield 'the EU and Great Britain' => [true, 'DE', true, 'GB', false];
        yield 'the EU and Northern Ireland' => [false, 'DE', true, 'GB', true];
        yield 'Great Britain and Northern Ireland, one country' => [false, 'GB', false, 'GB', true];
        yield 'the US and Northern Ireland' => [true, 'US', false, 'GB', true];
        yield 'Switzerland and Liechtenstein' => [false, 'CH', false, 'LI', false];
        yield 'Monaco and Germany' => [false, 'MC', false, 'DE', true];
        yield 'Monaco and the US' => [true, 'MC', false, 'US', false];
    }
}
