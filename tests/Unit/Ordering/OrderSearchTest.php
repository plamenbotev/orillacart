<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Ordering;

use OrillaCart\Ordering\Domain\OrderSearch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Which searched texts are an order's number: any its id can be, ten digits included. */
final class OrderSearchTest extends TestCase
{
    /** @return iterable<string, array{string, int|null}> */
    public static function texts(): iterable
    {
        yield 'a number' => ['85', 85];
        yield 'with its hash' => ['#85', 85];
        yield 'ten digits' => ['#1009085930', 1_009_085_930];
        yield 'the highest an id can be' => ['2147483647', 2_147_483_647];
        yield 'one past it' => ['2147483648', null];
        yield 'longer than any number' => [str_repeat('9', 40), null];
        yield 'words' => ['85 Main Street', null];
        yield 'a hash alone' => ['#', null];
    }

    #[DataProvider('texts')]
    public function testANumberIsAnyAnOrdersIdCanBe(string $text, ?int $number): void
    {
        $search = new OrderSearch(text: $text);

        self::assertSame($number, $search->number());
        self::assertSame($number !== null && str_starts_with($text, '#'), $search->onlyNumber());
    }
}
