<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Languages\WordPressContentLanguages;
use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Tests\Fixtures\I18n\ContentLanguagesContract;

/**
 * The site's content languages, to the same contract as the tests' (FakeContentLanguagesTest): whichever plugin the
 * site has. The test site has neither Polylang nor WPML, so this holds the site of one language (OneLanguage);
 * PolylangLanguages and WpmlLanguages are held where those plugins run.
 */
final class WordPressContentLanguagesTest extends ContentLanguagesContract
{
    /** @var list<int> */
    private array $posts = [];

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
