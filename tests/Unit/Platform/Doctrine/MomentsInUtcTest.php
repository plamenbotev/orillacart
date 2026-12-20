<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Shared\Persistence\Doctrine\UtcDateTimeType;
use OrillaCart\Shared\Security\Secrets;
use OrillaCart\Shared\Security\Signatures;
use PHPUnit\Framework\TestCase;

/**
 * Every stored moment is in UTC (PLAN 1143): Doctrine's own type wrote a moment's wall-clock time and dropped its
 * zone, so midnight in Sofia was stored, and read back, as midnight UTC: two hours late.
 */
final class MomentsInUtcTest extends TestCase
{
    public function testTheEntityManagerStoresAMomentOfAnyZoneAsItsTimeInUtc(): void
    {
        $connection = new EntityManagerFactory(
            new DatabaseConfig('db', null, null, 'wp', 'secret', 'wordpress', 'utf8mb4', '', 'wp_orillacart_', '8.0.36'),
            new PluginContext(\dirname(__DIR__, 4) . '/orillacart.php', 'test'),
            new Secrets(new Signatures(random_bytes(32))),
        )->create()->getConnection();
        $midnightInSofia = new \DateTimeImmutable('2026-12-24 00:00', new \DateTimeZone('Europe/Sofia'));

        self::assertInstanceOf(UtcDateTimeType::class, Type::getType(Types::DATETIME_IMMUTABLE));
        self::assertSame('2026-12-23 22:00:00', $connection->convertToDatabaseValue($midnightInSofia, Types::DATETIME_IMMUTABLE));
    }

    public function testWhatIsStoredReadsAsUtc(): void
    {
        $read = new UtcDateTimeType()->convertToPHPValue('2026-12-23 22:00:00', new MySQL80Platform());

        self::assertNotNull($read);
        self::assertSame('2026-12-24T00:00:00+02:00', $read->setTimezone(new \DateTimeZone('Europe/Sofia'))->format(\DATE_ATOM));
        self::assertSame('+00:00', $read->format('P'));
    }

    public function testSqlWrittenByHandStoresTheSameText(): void
    {
        $midnightInSofia = new \DateTimeImmutable('2026-12-24 00:00', new \DateTimeZone('Europe/Sofia'));

        self::assertSame('2026-12-23 22:00:00', UtcDateTimeType::text($midnightInSofia));
        self::assertSame(UtcDateTimeType::text($midnightInSofia), new UtcDateTimeType()->convertToDatabaseValue($midnightInSofia, new MySQL80Platform()));
    }
}
