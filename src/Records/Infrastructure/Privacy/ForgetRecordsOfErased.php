<?php

declare(strict_types=1);

namespace OrillaCart\Records\Infrastructure\Privacy;

use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Shared\Privacy\ErasesPersonalData;

/**
 * What the add-ons' records keep about a person (RecordsOfPeople) goes with the customer, with each order the person is
 * erased from, and with their email.
 */
final class ForgetRecordsOfErased implements ErasesPersonalData
{
    /** @var array<string, true> The emails forgotten in this request: an erasure names the same one for every order of the person. */
    private array $forgotten = [];

    public function __construct(private readonly ObjectStore $store) {}

    public function erasedPerson(string $email): void
    {
        $key = mb_strtolower(trim($email));
        if ($key === '' || isset($this->forgotten[$key])) {
            return;
        }
        $this->forgotten[$key] = true;
        $this->store->forgetHoldingEmail($email);
    }

    public function erasedCustomer(int $customerId): void
    {
        $this->store->forgetCustomer($customerId);
    }

    public function erasedFromOrder(int $orderId, string $email): void
    {
        $this->store->forgetOrder($orderId);
        $this->erasedPerson($email);
    }
}
