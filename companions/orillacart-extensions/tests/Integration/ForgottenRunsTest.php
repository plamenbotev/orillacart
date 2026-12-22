<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Extension\Background\Interval;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\ForgetExtensionRuns;

/** The extensions' run log goes once a day after as many days as the shop keeps history (design 55), as a schedule of an add-on's does. */
final class ForgottenRunsTest extends RestTestCase
{
    public function testRunsOlderThanTheShopsHistoryGoEachDay(): void
    {
        $wpdb = $GLOBALS['wpdb'];
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $runs = $wpdb->prefix . 'orillacart_addon_extensions_extension_runs';
        $at = static fn(string $ago): string => new \DateTimeImmutable($ago)->format('Y-m-d H:i:s');
        try {
            foreach ([['retention-old', $at('-400 days')], ['retention-new', $at('-10 days')]] as [$extension, $ranAt]) {
                $wpdb->insert($runs, ['extension' => $extension, 'what' => 'test', 'outcome' => 'ok', 'used' => '{}', 'ran_at' => $ranAt]);
            }
            $extensions = self::kernel()->container()->get(WordPressExtensions::class);
            self::assertInstanceOf(WordPressExtensions::class, $extensions);
            $call = 'every:daily:' . ForgetExtensionRuns::class . '::forget';
            self::assertSame(Interval::Daily, $extensions->schedules()[$call] ?? null);

            $extensions->call($call)?->call([]);

            self::assertSame(['retention-new'], $wpdb->get_col("SELECT extension FROM {$runs} WHERE extension LIKE 'retention-%'"));
        } finally {
            $wpdb->query("DELETE FROM {$runs} WHERE extension LIKE 'retention-%'");
        }
    }
}
