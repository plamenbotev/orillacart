<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Ordering;

use OrillaCart\Ordering\Domain\OrderSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** PLAN 669: where an order came from is written as a kind and a host name, and as nothing else. */
final class OrderSourceTest extends TestCase
{
    public function testASourceIsAKindAndAHostName(): void
    {
        self::assertSame('agent:assistant.example', OrderSource::of(OrderSource::AGENT, 'Assistant.Example'));
        self::assertSame(1, preg_match(OrderSource::PATTERN, 'agent:assistant.example'));
        self::assertSame(1, preg_match(OrderSource::PATTERN, 'agent'));
        self::assertTrue(OrderSource::isKind('agent'));
        self::assertFalse(OrderSource::isKind('agent:assistant.example'));
    }

    #[DataProvider('notSources')]
    public function testWhatIsNotWrittenAsOneIsRefused(string $kind, string $name): void
    {
        self::assertSame(0, preg_match(OrderSource::PATTERN, $kind . ':' . $name));

        $this->expectException(\InvalidArgumentException::class);
        OrderSource::of($kind, $name);
    }

    /** @return iterable<string, array{string, string}> */
    public static function notSources(): iterable
    {
        yield 'no name' => ['agent', ''];
        yield 'an address in brackets' => ['agent', '[::1]'];
        yield 'a wildcard' => ['agent', '%'];
        yield 'markup' => ['agent', '<b>x</b>.example'];
        yield 'a second colon' => ['agent', 'a:b'];
        yield 'a line after it' => ['agent', "assistant.example\n"];
        yield 'longer than the column' => ['agent', str_repeat('a', 80)];
        yield 'a kind in capitals' => ['Agent', 'assistant.example'];
    }
}
