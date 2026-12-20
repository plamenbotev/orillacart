<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\EmailSettings;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Tests\Fixtures\RolledBackWithTransactions;

final class InMemoryEmailSettingsRepository implements EmailSettingsRepository
{
    use RolledBackWithTransactions;

    public function __construct(public EmailSettings $saved = new EmailSettings()) {}

    public function load(): EmailSettings
    {
        return $this->saved;
    }

    public function save(EmailSettings $settings): void
    {
        $this->saved = $settings;
    }
}
