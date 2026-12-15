<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\Privacy;

use OrillaCart\Agents\Application\AgentCheckoutPersonalData;
use OrillaCart\Shared\Privacy\ErasesPersonalData;

/**
 * A person erased on a privacy request is forgotten in the checkouts shoppers' agents prepared for them (PLAN 671):
 * the sessions with their email, and the one an order they were erased from completed.
 */
final readonly class ForgetErasedBuyers implements ErasesPersonalData
{
    public function __construct(private AgentCheckoutPersonalData $sessions) {}

    public function erasedPerson(string $email): void
    {
        $this->sessions->forgetPerson($email);
    }

    public function erasedFromOrder(int $orderId, string $email): void
    {
        $this->sessions->forgetOfOrder($orderId);
    }

    /** A customer's sessions carry their email, which erasedPerson takes. */
    public function erasedCustomer(int $customerId): void {}
}
