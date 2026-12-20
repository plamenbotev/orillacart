<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Settings\Domain\OpeningRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionOpeningRepository;
use OrillaCart\Tests\Fixtures\Settings\OpeningRepositoryContract;

/** The shop's opening as the site keeps them, to the same contract as the tests' (InMemoryOpeningTest). */
final class OptionOpeningRepositoryTest extends OpeningRepositoryContract
{
    private mixed $before;

    protected function setUp(): void
    {
        $this->before = get_option(OptionOpeningRepository::OPTION, null);
        delete_option(OptionOpeningRepository::OPTION);
    }

    protected function tearDown(): void
    {
        $this->before === null ? delete_option(OptionOpeningRepository::OPTION) : update_option(OptionOpeningRepository::OPTION, $this->before, true);
    }

    protected function opening(): OpeningRepository
    {
        return new OptionOpeningRepository();
    }
}
