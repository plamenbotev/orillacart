<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\AddOnLimits;
use OrillaCart\Shared\Extension\Registrant;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Shared\Security\Signatures;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use OrillaCart\Tests\Fixtures\Shared\CountingRateLimiter;
use Psr\Log\NullLogger;

/** The limits add-ons are given (Registry::limits()), counted in memory. */
final class LimitsInMemory
{
    /** @param \Closure(Registry): void $registered gives the registry the limits a test needs */
    public static function with(\Closure $registered, RateLimiter $limiter = new CountingRateLimiter(), FakeAuthorization $who = new FakeAuthorization()): AddOnLimits
    {
        $registrant = new class ($registered) implements Registrant {
            /** @param \Closure(Registry): void $registered */
            public function __construct(private \Closure $registered) {}

            public function register(Registry $registry): void
            {
                ($this->registered)($registry);
            }
        };

        return new AddOnLimits(LoneRegistry::with(new NullLogger(), [$registrant]), $limiter, new CallerKeys(new Signatures('a test\'s salt')), $who);
    }
}
