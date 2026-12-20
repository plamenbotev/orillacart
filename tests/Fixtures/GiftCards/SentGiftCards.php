<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\GiftCards;

use OrillaCart\GiftCards\Application\Dto\GiftCardLetter;
use OrillaCart\GiftCards\Application\GiftCardMail;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Tests\Fixtures\SentWithTransactions;

final class SentGiftCards implements GiftCardMail
{
    use SentWithTransactions;

    /** @var list<array{to: string, code: string, amount: string}> */
    public array $sent = [];

    /** As when the mail fails. */
    public bool $refuse = false;

    /** @var list<?string> the language each card was sent in */
    public array $locales = [];

    /** @var list<?string> the last day of each card sent */
    public array $expiries = [];

    public function send(GiftCardLetter $letter): bool
    {
        if ($this->refuse || !$this->sends(EmailKind::GiftCard)) {
            return false;
        }
        $this->whenSent(function () use ($letter): void {
            $this->sent[] = ['to' => $letter->to, 'code' => $letter->code, 'amount' => $letter->amount];
            $this->expiries[] = $letter->expiresOn;
            $this->locales[] = $letter->locale;
        });

        return true;
    }
}
