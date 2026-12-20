<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Notifications\Application\Mailer;
use OrillaCart\Tests\Fixtures\Notifications\MailerContract;

/** The shop's mail as the site wires it (its outbox, its guard, WordPress's mail), to the same contract as the tests' (SentMailTest). */
final class OutboxMailerTest extends MailerContract
{
    use CaughtMail;

    protected function mailer(): Mailer
    {
        return SiteWiring::get(Mailer::class);
    }
}
