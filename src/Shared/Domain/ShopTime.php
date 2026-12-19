<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/**
 * The one rule for reading time from text (design 79, "Time"): text without a zone is the shop's zone; a moment is
 * kept and compared in UTC.
 *
 * PHP reads text without a zone in its default zone, which WordPress sets to UTC, so a moment an owner typed in
 * the shop's own time was off by the shop's offset (F23). Text that names its zone or offset keeps it.
 */
final class ShopTime
{
    /** A moment, from text in the shop's zone unless it names its own, in UTC. */
    public static function moment(string $text, \DateTimeZone $shop): \DateTimeImmutable
    {
        return new \DateTimeImmutable($text, $shop)->setTimezone(new \DateTimeZone('UTC'));
    }

    /** A day of the shop's calendar ("2026-12-24"), as its midnight in the shop's zone. */
    public static function day(string $text, \DateTimeZone $shop): \DateTimeImmutable
    {
        return new \DateTimeImmutable($text, $shop)->setTimezone($shop)->setTime(0, 0);
    }

    /** A moment the shop wrote itself (a view's or a record's), which names its offset or is in UTC. */
    public static function kept(string $text): \DateTimeImmutable
    {
        return new \DateTimeImmutable($text, new \DateTimeZone('UTC'));
    }
}
