<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Infrastructure\WordPress;

use OrillaCart\Checkout\Application\ConfirmedEmails;
use OrillaCart\Shared\WordPress\Transients;
use Psr\Clock\ClockInterface;

/**
 * Confirmed emails kept as transients, which WordPress forgets by itself when they end. How long is counted from
 * the shop's clock, as the confirmation's end is: a key kept until a moment that has come is not kept.
 */
final readonly class TransientConfirmedEmails implements ConfirmedEmails
{
    private const string KEY = 'orillacart_ce_';

    public function __construct(private ClockInterface $clock) {}

    public function keep(string $key, int $until): void
    {
        $seconds = $until - $this->clock->now()->getTimestamp();
        if ($seconds > 0) {
            Transients::keep(self::KEY . $key, $until, $seconds);
        }
    }

    public function until(string $key): ?int
    {
        $until = get_transient(self::KEY . $key);

        return is_numeric($until) ? (int) $until : null;
    }
}
