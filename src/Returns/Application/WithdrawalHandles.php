<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application;

/**
 * What the withdrawal page gives its form in place of the emailed link's token: kept-NUMBER, which says only which
 * order the page is for. The token itself stays where scripts cannot read it, in a cookie the browser sends to the
 * withdrawal's actions (COOKIE): an analytics tag or a browser extension reading the page never holds what shows
 * the order's items and withdraws from it. A logged-in customer's own order needs no token kept: being its owner is
 * enough. As a receipt's (ReceiptHandles).
 */
final readonly class WithdrawalHandles
{
    /** The cookie the link's token is kept in for the withdrawal's actions, beside the page's own. */
    public const string COOKIE = 'orillacart_withdrawal_actions';

    /** The handle of the order a token is for; null for what is no token. */
    public static function of(#[\SensitiveParameter] string $token): ?string
    {
        return preg_match('/^(\d{1,18})\./', $token, $parts) === 1 ? "kept-{$parts[1]}" : null;
    }

    /** The handle of an order the logged-in customer owns. */
    public static function ofOrder(int $number): string
    {
        return "kept-{$number}";
    }

    /** The order a handle is for; null for what is no handle. */
    public static function order(string $presented): ?int
    {
        return preg_match('/^kept-(\d{1,18})$/D', $presented, $parts) === 1 ? (int) $parts[1] : null;
    }

    /**
     * The token a form presented: itself, or for a handle the one the browser keeps for that same order (another
     * order's link opened since, in another tab, leaves this one without).
     *
     * @param string|null $kept the token the browser sent in COOKIE
     *
     * @return string|null null for a handle the browser holds no token for
     */
    public static function token(string $presented, #[\SensitiveParameter] ?string $kept): ?string
    {
        if (self::order($presented) === null) {
            return $presented;
        }

        return $kept !== null && self::of($kept) === $presented ? $kept : null;
    }
}
