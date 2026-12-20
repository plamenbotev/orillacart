<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Persistence\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateTimeImmutableType;
use Doctrine\DBAL\Types\Exception\InvalidFormat;
use Doctrine\DBAL\Types\Exception\InvalidType;

/**
 * The one owner of how a moment is stored (design 79, "Time": store and compare in UTC): Doctrine's own
 * datetime_immutable writes the wall-clock time and drops the zone, so a sale starting at midnight in Sofia was
 * stored as midnight UTC, two hours late (PLAN 1143). This type turns every moment to UTC before writing it and
 * reads what is stored as UTC, whatever PHP's default zone is. The entity manager puts it in place of
 * datetime_immutable; SQL written by hand passes its moments through text().
 */
final class UtcDateTimeType extends DateTimeImmutableType
{
    private const string FORMAT = 'Y-m-d H:i:s';

    /** A moment as the database keeps it: its time in UTC, "2026-12-23 22:00:00". */
    public static function text(\DateTimeInterface $at): string
    {
        return \DateTimeImmutable::createFromInterface($at)->setTimezone(new \DateTimeZone('UTC'))->format(self::FORMAT);
    }

    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \DateTimeImmutable) {
            return $value->setTimezone(new \DateTimeZone('UTC'))->format($platform->getDateTimeFormatString());
        }

        throw InvalidType::new($value, self::class, ['null', \DateTimeImmutable::class]);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?\DateTimeImmutable
    {
        if ($value === null || $value instanceof \DateTimeImmutable) {
            return $value;
        }
        $utc = new \DateTimeZone('UTC');
        $text = \is_scalar($value) ? (string) $value : '';
        $read = \DateTimeImmutable::createFromFormat('!' . $platform->getDateTimeFormatString(), $text, $utc);
        if ($read !== false) {
            return $read;
        }
        try {
            return new \DateTimeImmutable($text, $utc);
        } catch (\Exception $e) {
            throw InvalidFormat::new($text, self::class, $platform->getDateTimeFormatString(), $e);
        }
    }
}
