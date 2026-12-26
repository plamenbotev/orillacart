<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Extension\Limit\Limits;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\WordPressWhoAsks;

/** Whose hour of an extension's calls a request spends: a visitor's and a customer's share, or the shop's own. */
final class WhoAsksTest extends RestTestCase
{
    public function testVisitorsAndCustomersAreCountedAndTheShopsOwnWorkIsNot(): void
    {
        $limits = self::createStub(Limits::class);
        $limits->method('visitor')->willReturn('ip:1');
        $web = new WordPressWhoAsks($limits, 'fpm-fcgi');

        wp_set_current_user(0);
        self::assertSame('ip:1', $web->visitor());
        self::assertNull(new WordPressWhoAsks($limits)->visitor(), 'the command line');
        $this->actAs('customer');
        self::assertSame('ip:1', $web->visitor(), 'anyone may make an account');
        $this->actAs('administrator');
        self::assertNull($web->visitor());
        wp_set_current_user(0);
        add_filter('wp_doing_cron', '__return_true');
        try {
            self::assertNull($web->visitor());
        } finally {
            remove_filter('wp_doing_cron', '__return_true');
        }
    }
}
