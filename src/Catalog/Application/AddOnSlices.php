<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

/** What a part of the categories or attribute sets an add-on reads may ask for (API 38, PLAN 1187). */
final class AddOnSlices
{
    /** The most an add-on reads in one part: a part's memory is bounded before it is read. */
    public const int MOST = 500;

    /**
     * @throws \InvalidArgumentException for an offset below 0 or a limit outside 1 to MOST
     */
    public static function refuseOutside(int $offset, int $limit): void
    {
        if ($offset < 0 || $limit < 1 || $limit > self::MOST) {
            throw new \InvalidArgumentException(\sprintf('Ask for 1 to %d at a time, from offset 0 or more: not %d from %d.', self::MOST, $limit, $offset));
        }
    }
}
