<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

/** The accounts of a network, one list for all its sites, each with the second its links were last ended; 0 for never. */
final class NetworkAccounts
{
    /** @param array<int, int> $ended by account */
    public function __construct(public array $ended) {}
}
