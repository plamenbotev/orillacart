<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shipping;

use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Shipping\Application\RateCache;

final class MemoryRateCache implements RateCache
{
    /** @var array<string, list<array<string, string|int|bool|null>>> */
    public array $rows = [];
    /** @var array<string, int> how long each was kept for */
    public array $seconds = [];
    /** Whether it keeps nothing, as when every answer expired before it was read again. */
    public bool $forgets = false;

    public function get(string $key): ?array
    {
        return $this->rows[$key] ?? null;
    }

    public function put(string $key, array $rows, int $seconds): void
    {
        Contract::holds($seconds > 0, 'A shipping method\'s answer is kept for a time of at least a second.');
        if ($this->forgets) {
            return;
        }
        $this->rows[$key] = $rows;
        $this->seconds[$key] = $seconds;
    }
}
