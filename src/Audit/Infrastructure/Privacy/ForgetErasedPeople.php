<?php

declare(strict_types=1);

namespace OrillaCart\Audit\Infrastructure\Privacy;

use OrillaCart\Audit\Application\ShopProblems;
use OrillaCart\Shared\Privacy\ErasesPersonalData;

/**
 * The problems the shop logged about a person (an email that did not go, a VAT number the registry would not check)
 * go once a privacy request erases them. The change log has nothing of them to erase (KeptValues).
 */
final readonly class ForgetErasedPeople implements ErasesPersonalData
{
    public function __construct(private ShopProblems $problems) {}

    public function erasedFromOrder(int $orderId, string $email): void {}

    public function erasedCustomer(int $customerId): void {}

    public function erasedPerson(string $email): void
    {
        $this->problems->forgetPerson($email);
    }
}
