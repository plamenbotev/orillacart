<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/**
 * The codes a buyer's yes gives a platform (design 76): random, kept on the server with what they grant, good
 * once and for a few minutes. Apart from the codes of the manager's assistants: neither is taken for the other.
 */
interface LinkCodes
{
    /**
     * `issued` is the second it was given, which ending the account's links is compared with (LinkedAccounts).
     *
     * @param array{client: string, redirect: string, challenge: string, customer: int, scopes: list<string>, issued: int} $grant
     */
    public function issue(array $grant, int $seconds): string;

    /**
     * What the code grants, once; null for a code that is unknown, used or ran out.
     *
     * @return array{client: string, redirect: string, challenge: string, customer: int, scopes: list<string>, issued: int}|null
     */
    public function redeem(#[\SensitiveParameter] string $code): ?array;

    /**
     * Whose link a code that was redeemed already made, until it would have run out: a code that comes back has
     * leaked, and the link it made ends (RFC 6749 4.1.2).
     *
     * @return array{client: string, customer: int}|null
     */
    public function spent(#[\SensitiveParameter] string $code): ?array;
}
