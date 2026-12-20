<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\I18n;

use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Tests\Fixtures\I18n\ContentLanguagesContract;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;

/** The tests' site of one language, to the same contract as the site's (WordPressContentLanguagesTest). */
final class FakeContentLanguagesOfOneLanguageTest extends ContentLanguagesContract
{
    private int $posts = 100;

    protected function contentLanguages(): ContentLanguages
    {
        return new FakeContentLanguages([]);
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
