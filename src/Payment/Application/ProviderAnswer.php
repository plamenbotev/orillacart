<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application;

/**
 * What a payment provider's answer to a request means for what the shop asked, sorted in one place for every
 * gateway (PLAN 1077). A no is final: the shop records it and does not ask again. "Not now" (the provider away,
 * busy, or refusing the shop's keys) and "still in flight" (the same idempotency key is being worked on, HTTP 409)
 * leave what was asked waiting, to be asked again under the same key: neither is ever recorded as a refusal, or a
 * refund the provider makes a moment later would be marked failed.
 */
enum ProviderAnswer
{
    case Refused;
    case NotNow;
    case InFlight;

    /**
     * An HTTP status of a provider's REST API, 4xx or 5xx; $code is the provider's own error code, where it names
     * one for a request that is still being worked on (Stripe's idempotency_key_in_use, lock_timeout).
     */
    public static function of(int $status, string $code = ''): self
    {
        return match (true) {
            $status === 409, \in_array($code, ['idempotency_key_in_use', 'lock_timeout'], true) => self::InFlight,
            // Timed out, too early, too many, the keys refused (the shop fixes them and asks again), or the provider failed.
            \in_array($status, [401, 403, 408, 425, 429], true), $status >= 500, $status < 400 => self::NotNow,
            default => self::Refused,
        };
    }

    /** For the shop's log and the refund's error: why it waits. */
    public function why(string $provider): string
    {
        return match ($this) {
            self::InFlight => \sprintf('%s is still working on the same request; it is asked again under the same id.', $provider),
            self::NotNow => \sprintf('%s did not take the request now; it is asked again under the same id.', $provider),
            self::Refused => \sprintf('%s refused the request.', $provider),
        };
    }
}
