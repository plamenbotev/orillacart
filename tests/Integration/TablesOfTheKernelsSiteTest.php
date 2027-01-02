<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\KernelSite;
use PHPUnit\Framework\TestCase;

/**
 * Runs inside wp-env. A container's tables are those of the site its kernel made it for, worked out from that
 * site's id: not those of the site the process is on when its database is first asked for, which another plugin's
 * switch_to_blog() may have changed meanwhile. wp-env is one site, so the switch is WordPress's own change of the
 * prefix (wpdb::set_prefix()), which is all of a switch the tables' names depend on.
 */
final class TablesOfTheKernelsSiteTest extends TestCase
{
    public function testAContainersTablesAreItsSitesWhereverTheProcessIsWhenTheyAreFirstAskedFor(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $own = $wpdb->prefix;
        $site = get_current_blog_id();
        $kernel = new Kernel(SiteContext::now());
        $container = $kernel->container();
        self::assertSame($site, $kernel->siteId());
        $told = $container->get(KernelSite::class);
        self::assertInstanceOf(KernelSite::class, $told);
        self::assertSame($site, $told->id, 'the container is told the site it was made for');

        $wpdb->prefix = $own . '9_';
        try {
            self::assertSame($own . '9_' . DatabaseConfig::TABLE_PREFIX_SUFFIX, DatabaseConfig::fromWordPress()->tablePrefix, 'without a container: where the process is');
            self::assertSame($own . DatabaseConfig::TABLE_PREFIX_SUFFIX, DatabaseConfig::fromWordPress($told)->tablePrefix, 'the container\'s: its own site\'s');
        } finally {
            $wpdb->prefix = $own;
        }
        self::assertSame(DatabaseConfig::fromWordPress()->tablePrefix, DatabaseConfig::fromWordPress($told)->tablePrefix);
    }
}
