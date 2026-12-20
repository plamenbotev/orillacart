<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Lifecycle;

use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\Shared\LanguagesContract;

/** The tests' languages, to the same contract as WordPress's (WordPressLanguagesTest). */
final class FakeLanguagesTest extends LanguagesContract
{
    protected function languages(): Languages
    {
        return new FakeLanguages('bg_BG');
    }
}
