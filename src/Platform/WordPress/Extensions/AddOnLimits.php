<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Limit\Limits;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Http\Security\ClientAddress;
use OrillaCart\Shared\Http\Security\RateLimiter;

/** The add-ons' limits, counted by the shop's own limiter under names no limit of the shop's has (design 84, PLAN 1310). */
final readonly class AddOnLimits implements Limits
{
    public const string PREFIX = 'addon:';

    public function __construct(
        private WordPressExtensions $extensions,
        private RateLimiter $limiter,
        private CallerKeys $callers,
        private Authorization $authorization,
    ) {}

    public function hit(string $limit, string $of, ?int $times = null): ?int
    {
        $known = $this->extensions->limitNamed($limit)
            ?? throw new \LogicException(\sprintf('No active add-on has the limit "%s": give it to Registry::rateLimit().', $limit));

        return $this->limiter->hit(self::PREFIX . $limit, $of, [$times ?? $known->times, $known->seconds]);
    }

    public function visitor(): string
    {
        return $this->callers->of(CallerKeys::caller($this->authorization->userId(), $_SERVER));
    }

    public function network(): string
    {
        return $this->callers->of('net:' . ClientAddress::of($_SERVER));
    }
}
