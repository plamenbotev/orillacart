<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\I18n;

use OrillaCart\Shared\I18n\Language;
use OrillaCart\Shared\I18n\LanguageTags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1017: the language a shopper's agent asks for (Accept-Language, UCP's context.language) is one of the shop's,
 * or none: a language the shop has not is never chosen.
 */
final class LanguageTagsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function asked(): iterable
    {
        yield 'a language alone' => ['de', 'de'];
        yield 'a tag of a region the shop has' => ['fr-CA', 'fr_CA'];
        yield 'a region the shop has not: its language' => ['fr-BE', 'fr'];
        yield 'written as a locale' => ['fr_CA', 'fr_CA'];
        yield 'any case' => ['DE-de', 'de'];
        yield 'the weights before the order' => ['it, de;q=0.9, fr;q=1', 'fr'];
        yield 'the order where the weights are equal' => ['es, de, fr', 'de'];
        yield 'a whole match before a language alone of the same tag' => ['fr-CA;q=0.5, de;q=0.4', 'fr_CA'];
        yield 'what the shop has not is passed over' => ['ja, it;q=0.8, de;q=0.1', 'de'];
        yield 'none of the shop\'s' => ['ja, it', null];
        yield 'q=0 is "not this one"' => ['de;q=0, it', null];
        yield 'any language is no choice' => ['*', null];
        yield 'what is no tag' => ['de"><script>, ../de', null];
        yield 'a weight that is no weight' => ['de;q=2', null];
        yield 'nothing' => ['', null];
    }

    #[DataProvider('asked')]
    public function testTheShopsLanguageTheTagsAskForFirst(string $tags, ?string $chosen): void
    {
        $languages = [
            new Language('en', 'en_US', 'English'),
            new Language('de', 'de_DE', 'Deutsch'),
            new Language('fr', 'fr_FR', 'Français'),
            new Language('fr_CA', 'fr_CA', 'Français (Canada)'),
        ];

        $language = LanguageTags::best($tags, $languages);

        self::assertSame($chosen, $language === null ? null : ($language->code === 'fr_CA' ? $language->locale : $language->code));
    }

    public function testALongListIsReadOnlyAsFarAsItsBound(): void
    {
        $languages = [new Language('de', 'de_DE', 'Deutsch')];

        self::assertNull(LanguageTags::best(str_repeat('xx;q=0.5, ', 60) . 'de', $languages), 'past the bound, nothing is read');
        self::assertNull(LanguageTags::best(implode(', ', array_fill(0, LanguageTags::MOST_TAGS, 'xx')) . ', de', $languages), 'past the most tags, nothing is read');
        self::assertSame('de', LanguageTags::best(implode(', ', array_fill(0, LanguageTags::MOST_TAGS - 1, 'xx')) . ', de', $languages)?->code);
    }
}
