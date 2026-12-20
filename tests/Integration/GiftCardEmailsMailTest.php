<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\GiftCards\Application\GiftCardMail;
use OrillaCart\Tests\Fixtures\GiftCards\GiftCardMailContract;

/** The site's side, as config/services.php wires it (on its outbox and WordPress's mail, caught), to the same contract as the tests' (SentGiftCardsTest). */
final class GiftCardEmailsMailTest extends GiftCardMailContract
{
    use CaughtMail;

    protected function mail(): GiftCardMail
    {
        return SiteWiring::get(GiftCardMail::class);
    }
}
