<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Settings\Domain\OpeningRepository;
use OrillaCart\Tests\Fixtures\Settings\InMemoryOpening;
use OrillaCart\Tests\Fixtures\Settings\OpeningRepositoryContract;

/** The tests' shop's opening, to the same contract as the site's (OptionOpeningRepositoryTest). */
final class InMemoryOpeningTest extends OpeningRepositoryContract
{
    protected function opening(): OpeningRepository
    {
        return new InMemoryOpening();
    }
}
