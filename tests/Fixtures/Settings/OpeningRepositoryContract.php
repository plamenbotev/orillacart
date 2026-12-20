<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Settings;

use OrillaCart\Settings\Domain\OpeningRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of whether the shop is open does, the site's and the tests' alike (PLAN 1160): open until
 * told otherwise, then as last saved.
 */
abstract class OpeningRepositoryContract extends TestCase
{
    abstract protected function opening(): OpeningRepository;

    public function testOpenUntilToldOtherwiseThenAsLastSaved(): void
    {
        $opening = $this->opening();
        self::assertFalse($opening->opensSoon(), 'open until told otherwise');

        $opening->save(true);
        self::assertTrue($opening->opensSoon(), '"Opening soon" while it is set up');

        $opening->save(false);
        self::assertFalse($opening->opensSoon(), 'open again');
    }
}
