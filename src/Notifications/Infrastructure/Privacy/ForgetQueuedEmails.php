<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Infrastructure\Privacy;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Notifications\Application\SendQueuedEmail;
use OrillaCart\Shared\Privacy\ErasesPersonalData;

/**
 * An email queued with a transaction (SendQueuedEmail) and not sent yet holds its recipient's address and words
 * about them: a person erased is not written to afterwards, and the job that would have goes.
 */
final readonly class ForgetQueuedEmails implements ErasesPersonalData
{
    public function __construct(private Jobs $jobs) {}

    public function erasedPerson(string $email): void
    {
        $this->jobs->forgetMentioning(SendQueuedEmail::TYPE, $email);
    }

    public function erasedFromOrder(int $orderId, string $email): void
    {
        $this->jobs->forgetMentioning(SendQueuedEmail::TYPE, $email);
    }

    /** A customer's emails carry their address, which erasedPerson takes. */
    public function erasedCustomer(int $customerId): void {}
}
