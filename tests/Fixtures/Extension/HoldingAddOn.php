<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Privacy\HoldsPersonalData;
use OrillaCart\Extension\Privacy\PersonalRecord;
use OrillaCart\Extension\Registry;
use OrillaCart\Shared\Extension\Registrant;

/** An add-on that keeps something of people, and says what it was asked. It fails when a test says so. */
final class HoldingAddOn implements HoldsPersonalData, Registrant
{
    /** @var list<string> */
    public array $asked = [];
    public bool $fails = false;

    public function __construct(private readonly string $id = 'acme_bookings') {}

    public function register(Registry $registry): void
    {
        $registry->personalData($this);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function export(string $email, ?int $customerId, array $orders): array
    {
        $this->ask("export {$email} " . ($customerId ?? 'guest') . ' ' . implode(',', $orders));

        return [new PersonalRecord('Appointments', ['Date' => '22 December 2026', 'Note' => 'Window seat']), new PersonalRecord('Appointments', ['Date' => '23 December 2026'])];
    }

    public function erasePerson(string $email, ?int $customerId): void
    {
        $this->ask("person {$email} " . ($customerId ?? 'guest'));
    }

    public function eraseOrder(int $order, string $email): void
    {
        $this->ask("order {$order} {$email}");
    }

    private function ask(string $what): void
    {
        if ($this->fails) {
            throw new \RuntimeException('The table is locked.');
        }
        $this->asked[] = $what;
    }
}
