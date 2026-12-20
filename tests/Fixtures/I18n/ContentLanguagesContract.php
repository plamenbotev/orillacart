<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\I18n;

use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Shared\I18n\Language;
use PHPUnit\Framework\TestCase;

/**
 * What every source of the languages of the site's content does, Polylang's, WPML's, a site's of one language and
 * the tests' alike (PLAN 1160): its languages hang together (the default and the current among them, each found by
 * its locale), a post given a language and a translation is found in that group from each of its posts, and each
 * language's front page is the site's. A site of one language has none, and every post is only itself.
 */
abstract class ContentLanguagesContract extends TestCase
{
    abstract protected function contentLanguages(): ContentLanguages;

    /** A new post of the site, without a language yet. */
    abstract protected function post(): int;

    /** The site's front page. */
    abstract protected function home(): string;

    public function testItsLanguagesHangTogether(): void
    {
        $languages = $this->contentLanguages();
        $all = $languages->languages();

        self::assertSame($all !== [], $languages->multilingual(), 'multilingual when it has languages');
        if ($all === []) {
            self::assertNull($languages->default());
            self::assertNull($languages->current());
        } else {
            self::assertContainsEquals($languages->default(), $all, 'the default is one of them');
            $current = $languages->current();
            if ($current !== null) {
                self::assertContainsEquals($current, $all, 'the current is one of them');
            }
        }
        foreach ($all as $language) {
            self::assertEquals($language, $languages->forLocale($language->locale), "found by its locale {$language->locale}");
        }
        self::assertNull($languages->forLocale('xx_XX'), 'none for a locale it does not have');
    }

    public function testAPostAndItsTranslationAreFoundFromEach(): void
    {
        $languages = $this->contentLanguages();
        $all = $languages->languages();
        $first = $all[0] ?? new Language('en', 'en_US', 'English');
        $second = $all[1] ?? new Language('de', 'de_DE', 'Deutsch');
        $post = $this->post();
        $translation = $this->post();

        $languages->setPostLanguage($post, $first);
        $languages->addPostTranslation($post, $translation, $second);

        if (!$languages->multilingual()) {
            foreach ([$post, $translation] as $id) {
                self::assertNull($languages->ofPost($id), 'a site of one language: no language of its own');
                self::assertSame([], $languages->postTranslations($id), 'only itself');
            }

            return;
        }
        self::assertSame($first->code, $languages->ofPost($post));
        if (\count($all) < 2) {
            return;
        }
        $group = [$first->code => $post, $second->code => $translation];
        self::assertSame($second->code, $languages->ofPost($translation));
        self::assertEquals($group, $languages->postTranslations($post), 'from the post');
        self::assertEquals($group, $languages->postTranslations($translation), 'from its translation');
    }

    public function testEachLanguagesFrontPageIsTheSites(): void
    {
        $languages = $this->contentLanguages();
        $home = rtrim($this->home(), '/');
        foreach ($languages->languages() === [] ? [new Language('en', 'en_US', 'English')] : $languages->languages() as $language) {
            self::assertTrue(str_starts_with($languages->homeUrl($language), $home), "{$language->code}: {$languages->homeUrl($language)} is on {$home}");
        }
    }
}
