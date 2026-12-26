<?php

declare(strict_types=1);

namespace OrillaCart\Records\Infrastructure\Privacy;

use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Shared\Privacy\ErasesPersonalData;

/**
 * What the add-ons' records keep about a person (RecordsOfPeople) goes with the customer, with each order the person is
 * erased from, and with their email.
 */
final readonly class ForgetRecordsOfErased implements ErasesPersonalData
{
    public function __construct(private ObjectStore $store) {}

    public function erasedPerson(string $email): void
    {
        if (trim($email) !== '') {
            $this->store->forgetHoldingEmail($email);
        }
    }

    public function erasedCustomer(int $customerId): void
    {
        $this->store->forgetCustomer($customerId);
    }

    public function erasedFromOrder(int $orderId, string $email): void
    {
        $this->store->forgetOrder($orderId);
    }
}
