<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Domain\DisplayOrder;
use OrillaCart\Catalog\Domain\Positioned;
use PHPUnit\Framework\TestCase;

/** Attributes and options in the order they were dragged to, the older first, the unsaved last (PLAN 1214). */
final class DisplayOrderTest extends TestCase
{
    public function testByPositionThenTheOlderFirstThenTheUnsaved(): void
    {
        $item = static fn(string $name, int $position, ?int $id): Positioned => new class ($name, $position, $id) implements Positioned {
            public function __construct(public string $name, private int $position, private ?int $id) {}

            public function position(): int
            {
                return $this->position;
            }

            public function isSaved(): bool
            {
                return $this->id !== null;
            }

            public function id(): int
            {
                return $this->id ?? throw new \LogicException('not saved');
            }
        };
        $sorted = DisplayOrder::sorted(['x' => $item('new', 1, null), 'y' => $item('later', 1, 9), 'z' => $item('first', 0, 20), 'w' => $item('older', 1, 3)]);

        self::assertSame(['first', 'older', 'later', 'new'], array_map(static fn(Positioned $p): string => property_exists($p, 'name') ? $p->name : '', $sorted));
    }
}
