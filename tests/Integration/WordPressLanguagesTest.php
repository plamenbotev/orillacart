<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\WordPressLanguages;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Tests\Fixtures\Shared\LanguagesContract;

/**
 * WordPress's languages, to the same contract as the tests' (FakeLanguagesTest). The test site has no language
 * installed: German and French are made ones WordPress may switch to, as on a site that has them.
 */
final class WordPressLanguagesTest extends LanguagesContract
{
    /** @var list<string>|null */
    private ?array $available = null;

    protected function setUp(): void
    {
        $switcher = $this->switcher();
        $available = new \ReflectionProperty(\WP_Locale_Switcher::class, 'available_languages');
        $before = $available->getValue($switcher);
        self::assertIsArray($before);
        $this->available = array_values(array_filter($before, \is_string(...)));
        $available->setValue($switcher, [...$this->available, 'de_DE', 'fr_FR']);
    }

    protected function tearDown(): void
    {
        if ($this->available !== null) {
            new \ReflectionProperty(\WP_Locale_Switcher::class, 'available_languages')->setValue($this->switcher(), $this->available);
        }
    }

    protected function languages(): Languages
    {
        return new WordPressLanguages();
    }

    private function switcher(): \WP_Locale_Switcher
    {
        $switcher = $GLOBALS['wp_locale_switcher'] ?? null;
        self::assertInstanceOf(\WP_Locale_Switcher::class, $switcher);

        return $switcher;
    }
}
