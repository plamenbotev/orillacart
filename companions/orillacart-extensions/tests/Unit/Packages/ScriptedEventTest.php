<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedEvent;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An event an extension announces, as the shop's add-ons know it (PLAN 1526). */
final class ScriptedEventTest extends TestCase
{
    public function testTheShopKnowsItByTheExtensionsNameAndItsKinds(): void
    {
        self::assertEquals(new EventDeclaration('x_loyalty_reached', 'Има 100 точки', [
            'who' => '?int', 'bought' => '?int', 'points' => '?float', 'level' => '?string', 'first' => '?bool',
        ], order: 'bought', customer: 'who'), self::event()->declared(static fn(string $text): string => ['A customer has 100 points' => 'Има 100 точки'][$text] ?? ''));
    }

    public function testEachValueIsGivenAsDeclaredAndOneLeftOutIsNull(): void
    {
        self::assertSame(['who' => 12, 'bought' => null, 'points' => 100.0, 'level' => 'gold', 'first' => false], self::event()->given(['points' => 100, 'who' => 12, 'level' => 'gold', 'first' => false]));
        self::assertSame(['who' => null, 'bought' => null, 'points' => null, 'level' => null, 'first' => null], self::event()->given(null));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function refused(): iterable
    {
        yield 'no map' => [[12], 'takes its values as a map'];
        yield 'a value it does not declare' => [['email' => 'ada@example.com'], 'declares no value "email"'];
        yield 'a text for a number' => [['points' => 'many'], '"points" is a number'];
        yield 'a number for yes or no' => [['first' => 1], '"first" is true or false'];
        yield 'a text too long' => [['level' => str_repeat('a', ScriptedEvent::LONGEST_TEXT + 1)], 'at most 1000 characters'];
    }

    #[DataProvider('refused')]
    public function testWhatItDoesNotDeclareIsRefused(mixed $values, string $message): void
    {
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage($message);
        self::event()->given($values);
    }

    private static function event(): ScriptedEvent
    {
        return new ScriptedEvent('loyalty', ['name' => 'reached', 'props' => ['says' => 'A customer has 100 points', 'values' => [
            'who' => ['$spec' => 'customer'], 'bought' => ['$spec' => 'order'], 'points' => ['$spec' => 'number'], 'level' => ['$spec' => 'text'], 'first' => ['$spec' => 'boolean'],
        ]]]);
    }
}
