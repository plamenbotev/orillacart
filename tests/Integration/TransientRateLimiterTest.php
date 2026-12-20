<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Security\TransientRateLimiter;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Tests\Fixtures\Shared\RateLimiterContract;
use Symfony\Component\Clock\MockClock;

/** The count of tries as the site keeps it in MySQL, to the same contract as the tests' (CountingRateLimiterTest). */
final class TransientRateLimiterTest extends RateLimiterContract
{
    use ContractInMySql;

    /** @var \ArrayObject<int, array{string, string, array{int, int}|null}> what the test counted: guard, caller, limit */
    private \ArrayObject $counted;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock();
        $this->counted = new \ArrayObject();
    }

    protected function tearDown(): void
    {
        // Only the test's own windows: each a row named by its guard, network and window.
        $now = $this->clock->now()->getTimestamp();
        foreach ($this->counted as [$guard, $caller, $limit]) {
            $seconds = TransientRateLimiter::limitOf(TransientRateLimiter::limits(), $guard, $limit)[1] ?? null;
            if ($seconds === null) {
                continue;
            }
            $network = TransientRateLimiter::network($caller);
            foreach ([intdiv($now, $seconds), intdiv($now, $seconds) - 1] as $window) {
                $this->deleteOwn('rate_limits', 'bucket = %s', md5("{$guard}|{$network}|{$window}"));
            }
        }
    }

    protected function limiter(): RateLimiter
    {
        $limiter = new TransientRateLimiter($this->entities(...), $this->transactions(...), $this->clock);

        return new class ($limiter, $this->counted) implements RateLimiter {
            /** @param \ArrayObject<int, array{string, string, array{int, int}|null}> $counted */
            public function __construct(private readonly RateLimiter $limiter, private readonly \ArrayObject $counted) {}

            public function hit(string $guard, string $caller, ?array $limit = null): ?int
            {
                $this->counted[] = [$guard, $caller, $limit];

                return $this->limiter->hit($guard, $caller, $limit);
            }
        };
    }
}
