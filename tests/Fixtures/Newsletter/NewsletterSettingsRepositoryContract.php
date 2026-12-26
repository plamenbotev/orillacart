<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Newsletter;

use OrillaCart\Newsletter\Domain\NewsletterSettings;
use OrillaCart\Newsletter\Domain\NewsletterSettingsRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the newsletter settings does, the site's and the tests' alike (PLAN 1160): the defaults
 * until saved, then every choice as it was saved, each save replacing the one before.
 */
abstract class NewsletterSettingsRepositoryContract extends TestCase
{
    abstract protected function settings(): NewsletterSettingsRepository;

    public function testTheDefaultsUntilSavedThenEveryChoiceAsSaved(): void
    {
        $settings = $this->settings();
        self::assertEquals(new NewsletterSettings(), $settings->load());

        $chosen = new NewsletterSettings(true, 'Send me the monthly letter.', ['list_a' => '', 'list_b' => 'acme:b'], false, ['list_c' => 'acme:c']);
        $settings->save($chosen);
        self::assertEquals($chosen, $settings->load(), 'every choice, none at its default');

        $settings->save(new NewsletterSettings(true));
        self::assertEquals(new NewsletterSettings(true), $settings->load(), 'the later save replaces the earlier');
    }
}
