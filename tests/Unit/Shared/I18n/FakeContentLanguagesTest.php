<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\I18n;

use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\I18n\ContentLanguagesContract;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;

/** The tests' Polylang or WPML, to the same contract as the site's languages (WordPressContentLanguagesTest). */
final class FakeContentLanguagesTest extends ContentLanguagesContract
{
    private int $posts = 100;

    protected function contentLanguages(): ContentLanguages
    {
        $languages = new FakeContentLanguages();
        $languages->follows = new FakeLanguages('de_DE');

        return $languages;
    }

    protected function post(): int
    {
        return ++$this->posts;
    }

    protected function home(): string
    {
        return 'https://shop.test/';
    }
}
