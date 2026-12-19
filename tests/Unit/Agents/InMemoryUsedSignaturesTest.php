<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Application\UsedSignatures;
use OrillaCart\Tests\Fixtures\Agents\InMemoryUsedSignatures;
use OrillaCart\Tests\Fixtures\Agents\UsedSignaturesContract;
use Symfony\Component\Clock\MockClock;

final class InMemoryUsedSignaturesTest extends UsedSignaturesContract
{
    protected function signatures(): UsedSignatures
    {
        return new InMemoryUsedSignatures($this->clock = new MockClock('2026-12-15 10:00:00'));
    }
}
