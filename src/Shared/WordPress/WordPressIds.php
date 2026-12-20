<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/**
 * The ids a list given to WordPress may hold (PLAN 1200): it reads a list of posts or users through absint(), so -5
 * named post 5 and user 5. The one owner of that filter, for every list of ids the plugin hands it.
 */
final class WordPressIds
{
    /**
     * @param array<array-key, int> $ids
     *
     * @return list<int> those above 0, each once, in their order
     */
    public static function only(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
    }
}
