<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Translation\HoldsWords;
use OrillaCart\Extension\Translation\Word;
use OrillaCart\Extension\Translation\WordList;

/** Two services of a bookings plugin, whose words the owner translates (design 84, PLAN 1313). */
final readonly class WordyAddOn implements HoldsWords
{
    private const array SERVICES = [1 => 'Haircut', 2 => 'Shave'];

    public function name(): string
    {
        return 'test_service';
    }

    public function label(): string
    {
        return 'Test service';
    }

    public function words(int $id): ?WordList
    {
        return isset(self::SERVICES[$id]) ? new WordList(self::SERVICES[$id], new Word('name', self::SERVICES[$id], 'Name')) : null;
    }

    public function ids(int $after, int $limit): array
    {
        return \array_slice(array_values(array_filter(array_keys(self::SERVICES), static fn(int $id): bool => $id > $after)), 0, $limit);
    }
}
