<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\Doctrine\MeasureSql;
use OrillaCart\Extension\Shipping\Units;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Shared\Domain\MeasureConversion;
use PHPUnit\Framework\TestCase;

/**
 * The catalog converts its measures in SQL when the shop's units change, and the tests' catalog (and one product)
 * in PHP: one rule, MeasureConversion, the SQL written from it (PLAN 1167). Same measures and factors, same
 * answers, for every pair of the shop's units: before, a factor bound as a number made MySQL multiply DOUBLEs and
 * round 1.2345 mm to 0.1234 cm where PHP gave 0.1235.
 */
final class MeasureConversionInSqlTest extends TestCase
{
    public function testTheSqlConvertsEveryMeasureAsThePhpDoes(): void
    {
        $entities = new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create();
        mt_srand(1167);
        $measures = ['0.0000', '0.0005', '0.0004', '1.2345', '12.3455', '0.9999', '2.5000', '1.0005', '-1.2345', '99999.9999'];
        for ($i = 0; $i < 150; ++$i) {
            $measures[] = number_format(mt_rand(0, 999_999_999) / 10_000, 4, '.', '');
        }
        $factors = [];
        foreach ([[Units::WEIGHT, Units::weightFactor(...)], [Units::LENGTH, Units::lengthFactor(...)]] as [$units, $of]) {
            foreach (array_keys($units) as $from) {
                foreach (array_keys($units) as $to) {
                    $factors["{$from} to {$to}"] = $of($from, $to);
                }
            }
        }

        $differ = [];
        foreach ($factors as $name => $factor) {
            $rows = implode(' UNION ALL ', array_map(static fn(int $index, string $measure): string => \sprintf("SELECT %d AS n, CAST('%s' AS DECIMAL(12, 4)) AS v", $index, $measure), array_keys($measures), $measures));
            $converted = $entities->getConnection()->fetchFirstColumn('SELECT ' . MeasureSql::scaled('v', 'factor') . " FROM ({$rows}) measures ORDER BY n", ['factor' => MeasureConversion::factor($factor)]);
            foreach ($measures as $index => $measure) {
                $php = MeasureConversion::scaled($measure, $factor);
                $sql = \is_scalar($converted[$index] ?? null) ? (string) $converted[$index] : null;
                if ($sql !== $php) {
                    $differ[] = "{$measure} {$name}: PHP {$php}, SQL {$sql}";
                }
            }
        }

        self::assertSame([], $differ, 'one rule for a measure in other units, in PHP and in SQL');
        self::assertGreaterThan(30, \count($factors), 'every pair of the shop\'s units');
    }
}
