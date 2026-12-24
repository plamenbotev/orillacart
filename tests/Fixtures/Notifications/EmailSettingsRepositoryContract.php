<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailSettings;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the email settings does, the site's and the tests' alike (PLAN 1160): the defaults until
 * saved, then every choice as it was saved, each save replacing the one before.
 */
abstract class EmailSettingsRepositoryContract extends TestCase
{
    abstract protected function settings(): EmailSettingsRepository;

    public function testTheDefaultsUntilSavedThenEveryChoiceAsSaved(): void
    {
        $settings = $this->settings();
        self::assertEquals(EmailSettings::defaults(), $settings->load());

        $chosen = new EmailSettings('Lamp Shop', 'hello@example.com', 'orders@example.com', [EmailKind::OrderShipped, EmailKind::PaymentReminder], 5, 12, 'COMEBACK', ['product.courier.fragile']);
        $settings->save($chosen);
        self::assertEquals($chosen, $settings->load(), 'every choice, none at its default');

        $settings->save(EmailSettings::defaults());
        self::assertEquals(EmailSettings::defaults(), $settings->load(), 'the later save replaces the earlier');
    }
}
