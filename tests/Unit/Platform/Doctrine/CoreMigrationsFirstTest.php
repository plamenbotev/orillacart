<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use Doctrine\Migrations\Version\Version;
use OrillaCart\Platform\Doctrine\CoreMigrationsFirst;
use PHPUnit\Framework\TestCase;

final class CoreMigrationsFirstTest extends TestCase
{
    public function testTheCoresMigrationsRunFirstThenEachCompanionsEachByDate(): void
    {
        $versions = array_map(static fn(string $version): Version => new Version($version), [
            'Zeta\Migrations\Version20260101000000',
            'Alpha\Migrations\Version20261201000000',
            'OrillaCart\Migrations\Version20261222000000',
            'Alpha\Migrations\Version20260601000000',
            'OrillaCart\Migrations\Version20260101000000',
        ]);
        usort($versions, new CoreMigrationsFirst(['OrillaCart\Migrations', 'Zeta\Migrations', 'Alpha\Migrations'])->compare(...));

        self::assertSame([
            'OrillaCart\Migrations\Version20260101000000',
            'OrillaCart\Migrations\Version20261222000000',
            'Zeta\Migrations\Version20260101000000',
            'Alpha\Migrations\Version20260601000000',
            'Alpha\Migrations\Version20261201000000',
        ], array_map(strval(...), $versions), 'Doctrine\'s own order, by class name, ran Alpha\'s before the core\'s');
    }
}
