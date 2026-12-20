<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/**
 * An id a payment provider gave (a payment's reference, a transaction's, a refund's, a notification's), as the shop
 * keeps it: at most LENGTH characters, the length of its columns. WordPress turns MySQL's strict mode off, so a
 * longer one was cut without an error, and the payment it named was never found again (PLAN 1145). It is refused
 * instead, before anything is changed, saying what happened.
 */
final class ProviderId
{
    /** The length of every column that keeps a provider's id. */
    public const int LENGTH = 100;

    /**
     * @throws RuleViolation for an id longer than the shop keeps
     */
    public static function kept(string $id): string
    {
        $length = mb_strlen($id);
        if ($length > self::LENGTH) {
            throw new RuleViolation(
                'The payment provider gave an id of %1$d characters, and the shop keeps at most %2$d. Nothing was recorded: ask whoever made the payment method to keep its ids shorter.',
                'orillacart_provider_id_too_long',
                values: [$length, self::LENGTH],
            );
        }

        return $id;
    }

    /**
     * @throws RuleViolation for an id longer than the shop keeps
     */
    public static function keptOrNull(?string $id): ?string
    {
        return $id === null ? null : self::kept($id);
    }
}
