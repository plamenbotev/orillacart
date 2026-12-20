<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Domain\ImportRegistration;
use OrillaCart\Tax\Domain\ImportRegistrationsRepository;
use OrillaCart\Tax\Domain\ImportScheme;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the import schemes the shop sells under does, the site's and the tests' alike (PLAN 1160):
 * none until saved, each kept by its scheme in the order saved, and a save replacing what was saved before.
 */
abstract class ImportRegistrationsRepositoryContract extends TestCase
{
    abstract protected function registrations(): ImportRegistrationsRepository;

    public function testNoneUntilSaved(): void
    {
        self::assertSame([], $this->registrations()->load());
    }

    public function testEachIsKeptByItsSchemeAndASaveReplacesThemAll(): void
    {
        $registrations = $this->registrations();
        $registrations->save([
            'uk' => new ImportRegistration(ImportScheme::Uk, 'GB123456789', '135'),
            'ioss' => new ImportRegistration(ImportScheme::Ioss, null, '150.50'),
        ]);

        self::assertEquals(['uk' => new ImportRegistration(ImportScheme::Uk, 'GB123456789', '135'), 'ioss' => new ImportRegistration(ImportScheme::Ioss, null, '150.50')], $registrations->load(), 'by scheme, in the order saved, the number left out where none was given');

        $registrations->save(['norway' => new ImportRegistration(ImportScheme::Voec, '2024123', '3000')]);
        self::assertEquals(['voec' => new ImportRegistration(ImportScheme::Voec, '2024123', '3000')], $registrations->load(), 'keyed by its scheme whatever key it came with; those saved before gone');

        $registrations->save([]);
        self::assertSame([], $registrations->load());
    }
}
