<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Shared\Privacy\ErasesPersonalData;

/** The add-ons' waiting jobs that were given the email of a person erased go; the failed ones do with the shop's own. */
final readonly class ForgetErasedInAddOnWork implements ErasesPersonalData
{
    public function __construct(private Jobs $jobs) {}

    public function erasedPerson(string $email): void
    {
        $this->jobs->forgetMentioning(RunAddOnWork::TYPE, $email);
    }

    /** Their jobs hold their email, which erasedPerson takes. */
    public function erasedCustomer(int $customerId): void {}

    public function erasedFromOrder(int $orderId, string $email): void
    {
        $this->jobs->forgetMentioning(RunAddOnWork::TYPE, $email);
    }
}
