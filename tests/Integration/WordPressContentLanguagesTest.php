<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Languages\WordPressContentLanguages;
use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Tests\Fixtures\I18n\ContentLanguagesContract;

/**
 * The ordinary suite runs on the site as it is. A run for a named plugin (PLAN 1204) must reach the part of
 * ContentLanguagesContract that links two pages and finds the group from each of them.
 */
final class WordPressContentLanguagesTest extends ContentLanguagesContract
{
    /** @var list<int> */
    private array $posts = [];

    public static function setUpBeforeClass(): void
    {
        $plugin = getenv('ORILLACART_LANGUAGE_PLUGIN');
        if ($plugin === false) {
            return;
        }

        self::assertContains($plugin, ['polylang', 'wpml']);
        $active = [];
        if (\defined('POLYLANG_VERSION')) {
            $active[] = 'polylang';
        }
        if (class_exists('SitePress', false)) {
            $active[] = 'wpml';
        }
        self::assertSame([$plugin], $active, "Activate only {$plugin} among the language plugins on the test site.");
        $languages = new WordPressContentLanguages()->languages();
        self::assertGreaterThanOrEqual(2, \count($languages), "Set up at least two languages in {$plugin}.");
    }

    protected function tearDown(): void
    {
        foreach ($this->posts as $id) {
            wp_delete_post($id, true);
        }
    }

    protected function contentLanguages(): ContentLanguages
    {
        return new WordPressContentLanguages();
    }

    protected function post(): int
    {
        $id = wp_insert_post(['post_title' => 'Contract 1160 page', 'post_type' => 'page', 'post_status' => 'draft']);
        self::assertIsInt($id);
        self::assertGreaterThan(0, $id);

        return $this->posts[] = $id;
    }

    protected function home(): string
    {
        return home_url('/');
    }
}
