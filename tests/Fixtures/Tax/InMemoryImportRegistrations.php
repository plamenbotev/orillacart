<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Domain\ImportRegistration;
use OrillaCart\Tax\Domain\ImportRegistrationsRepository;
use OrillaCart\Tests\Fixtures\RolledBackWithTransactions;

final class InMemoryImportRegistrations implements ImportRegistrationsRepository
{
    use RolledBackWithTransactions;

    /** @var array<string, ImportRegistration> */
    private array $registrations = [];

    public function load(): array
    {
        return $this->registrations;
    }

    public function save(array $registrations): void
    {
        // Keyed by the scheme, whatever key each came with, as the option is read back (PLAN 1160).
        $this->registrations = [];
        foreach ($registrations as $registration) {
            $this->registrations[$registration->scheme->value] = $registration;
        }
    }
}
