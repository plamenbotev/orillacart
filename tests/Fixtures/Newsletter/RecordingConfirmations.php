<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Newsletter;

use OrillaCart\Newsletter\Application\ConfirmLinks;
use OrillaCart\Newsletter\Domain\Subscriber;

/** The links that confirm newsletter sign-ups, signed with a stand-in made on a day of its own (2025-12-20). */
final class RecordingConfirmations implements ConfirmLinks
{
    public function for(string $email): string
    {
        return 'https://shop.test/?orillacart_confirm_newsletter=' . rawurlencode(Subscriber::normalize($email)) . '&day=20442&sig=test';
    }
}
