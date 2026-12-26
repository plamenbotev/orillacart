<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Extension\Privacy\ErasesFirst;
use OrillaCart\Extension\Privacy\HoldsPersonalData;
use OrillaCart\Shared\Privacy\AskedBeforeErasing;
use OrillaCart\Shared\Privacy\ErasesPersonalData;

/**
 * What add-ons keep of a person, erased with the shop's own (design 84, PLAN 1303). It runs in the shop's transaction,
 * so one that fails undoes all of that page and it starts again from the same orders. Were the shop's part kept, its
 * orders would no longer be found by the person, and the add-on's never erased.
 */
final readonly class AddOnErasures implements ErasesPersonalData, AskedBeforeErasing
{
    public function __construct(private AddOnHolders $holders, private Accounts $accounts) {}

    public function eraseFirst(string $email): void
    {
        $customerId = $this->accounts->idOf($email);
        $failed = null;
        // Each has its turn, so that one that fails keeps no other from forgetting.
        foreach ($this->holders->all(AddOnPrivacyFailed::erasing(...)) as $holder) {
            if (!$holder instanceof ErasesFirst) {
                continue;
            }
            try {
                $this->holders->ask($holder->id(), static fn() => $holder->eraseFirst($email, $customerId), AddOnPrivacyFailed::erasing(...));
            } catch (AddOnPrivacyFailed $e) {
                $failed ??= $e;
            }
        }
        if ($failed !== null) {
            throw $failed;
        }
    }

    public function erasedPerson(string $email): void
    {
        $customerId = $this->accounts->idOf($email);
        $this->erase(static fn(HoldsPersonalData $holder) => $holder->erasePerson($email, $customerId));
    }

    /** They are told of the person, by their email and account at once. */
    public function erasedCustomer(int $customerId): void {}

    public function erasedFromOrder(int $orderId, string $email): void
    {
        $this->erase(static fn(HoldsPersonalData $holder) => $holder->eraseOrder($orderId, $email));
    }

    /** @param \Closure(HoldsPersonalData): void $erase */
    private function erase(\Closure $erase): void
    {
        foreach ($this->holders->all(AddOnPrivacyFailed::erasing(...)) as $holder) {
            $this->holders->ask($holder->id(), static fn() => $erase($holder), AddOnPrivacyFailed::erasing(...));
        }
    }
}
