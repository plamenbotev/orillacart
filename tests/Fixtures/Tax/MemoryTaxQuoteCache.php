<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Tax\Application\TaxQuoteCache;
use Psr\Clock\ClockInterface;

/** Tax services' answers in memory, each gone after its time on the test's clock, as a transient is. */
final class MemoryTaxQuoteCache implements TaxQuoteCache
{
    /** @var array<string, list<array<string, string|int|bool|null>>> */
    public array $rows = [];
    /** @var array<string, int> when each answer is gone, by key */
    private array $until = [];

    public function __construct(private readonly ClockInterface $clock) {}

    public function get(string $key): ?array
    {
        if (isset($this->until[$key]) && $this->clock->now()->getTimestamp() > $this->until[$key]) {
            unset($this->rows[$key], $this->until[$key]);
        }

        return $this->rows[$key] ?? null;
    }

    public function put(string $key, array $rows, int $seconds): void
    {
        // As the site's: WordPress would keep an answer of no seconds for ever (PLAN 1193).
        Contract::holds($seconds > 0, 'A transient is kept for a time of at least a second.');
        $this->rows[$key] = $rows;
        $this->until[$key] = $this->clock->now()->getTimestamp() + $seconds;
    }
}
