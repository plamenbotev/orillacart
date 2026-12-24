<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Tests\Fixtures\RolledBackWithTransactions;

final class InMemoryEmailLook implements EmailLookRepository
{
    use RolledBackWithTransactions;

    public function __construct(public EmailLook $saved = new EmailLook()) {}

    public function load(): EmailLook
    {
        return $this->saved;
    }

    public function save(EmailLook $look): void
    {
        $this->saved = $look;
    }
}
