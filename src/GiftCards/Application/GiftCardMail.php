<?php

declare(strict_types=1);

namespace OrillaCart\GiftCards\Application;

use OrillaCart\GiftCards\Application\Dto\GiftCardLetter;

/**
 * Sends a gift card's code to whom it is for.
 */
interface GiftCardMail
{
    /**
     * @return bool whether it went out; false when the shop turned the email off or the mail system refused it
     */
    public function send(GiftCardLetter $letter): bool;
}
