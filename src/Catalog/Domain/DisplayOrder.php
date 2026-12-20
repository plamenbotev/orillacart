<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

/**
 * The order attributes and their options are shown in (PLAN 1214): by the position they were dragged to, and among
 * the same position the older first; one not saved yet comes after those that are.
 */
final class DisplayOrder
{
    /**
     * @template T of Positioned
     *
     * @param array<array-key, T> $items
     *
     * @return list<T>
     */
    public static function sorted(array $items): array
    {
        $items = array_values($items);
        usort($items, static fn(Positioned $a, Positioned $b): int => self::key($a) <=> self::key($b));

        return $items;
    }

    /** @return array{int, int} */
    private static function key(Positioned $item): array
    {
        return [$item->position(), $item->isSaved() ? $item->id() : PHP_INT_MAX];
    }
}
