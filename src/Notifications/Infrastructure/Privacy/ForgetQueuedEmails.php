<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Infrastructure\Privacy;

use OrillaCart\Notifications\Application\SendQueuedEmail;
use OrillaCart\Shared\Privacy\ErasesPersonalData;
use OrillaCart\Shared\Security\LoggedText;
use OrillaCart\Shared\Security\Signatures;

/**
 * An email queued with a transaction (SendQueuedEmail) and not sent yet holds its recipient's address and words
 * about them: a person erased is not written to afterwards. The email waits sealed in its row, found by the
 * recipient's mark (PLAN 1148).
 */
final readonly class ForgetQueuedEmails implements ErasesPersonalData
{
    public function __construct(
        private SendQueuedEmail $queued,
        private Signatures $signatures,
    ) {}

    public function erasedPerson(string $email): void
    {
        $this->forget($email);
    }

    public function erasedFromOrder(int $orderId, string $email): void
    {
        $this->forget($email);
    }

    /** A customer's emails carry their address, which erasedPerson takes. */
    public function erasedCustomer(int $customerId): void {}

    private function forget(string $email): void
    {
        $this->queued->forgetAbout(LoggedText::aboutMark($this->signatures, $email) ?? '');
    }
}
