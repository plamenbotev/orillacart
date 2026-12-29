<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Extension;

use OrillaCart\Shared\Extension\FoundIds;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use PHPUnit\Framework\TestCase;

/** What an add-on's search answered is ids, or nothing and a line in the log that names the search. */
final class FoundIdsTest extends TestCase
{
    public function testIdsComeOnceAndInOrder(): void
    {
        $logger = new MemoryLogger();

        self::assertSame([3, 12], new FoundIds($logger)->of('The search', 'product ids', static fn(): array => [12, 3, 12]));
        self::assertSame([], $logger->records);
    }

    public function testAnythingElseFindsNothingAndIsLogged(): void
    {
        $answers = [static fn(): mixed => null, static fn(): array => ['7'], static fn(): array => [5, 0], static fn(): mixed => throw new \LogicException('Broken.')];
        foreach ($answers as $answer) {
            $logger = new MemoryLogger();

            self::assertSame([], new FoundIds($logger)->of('The search', 'order numbers', $answer));
            self::assertSame(['The search'], array_map(static fn(array $record): mixed => $record['context']['what'] ?? null, $logger->records));
        }
    }
}
