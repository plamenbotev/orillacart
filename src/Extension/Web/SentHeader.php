<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Web;

/** Whether a call out of the shop may carry a header somebody gave. Since version 53. */
final class SentHeader
{
    /**
     * Those that say how the request travels and to which site of a server it goes: the shop writes them from the
     * address. With its own Host a call to a site the owner agreed to could ask that server for another's. The list
     * is HTTP's own and closed (RFC 9110, 9112), where the names of a site's own headers are any at all.
     */
    private const array CONNECTION = [
        'host', 'content-length', 'transfer-encoding', 'te', 'trailer', 'connection', 'keep-alive', 'upgrade', 'http2-settings', 'expect',
    ];

    /** Why the header cannot be sent, as a sentence; null when it can. */
    public static function refusal(string $name, string $value): ?string
    {
        // Two lines would be a header the caller did not write, or the start of the body.
        if (preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+\z/', $name) !== 1 || preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $value) === 1) {
            return \sprintf('"%s" is not a header a request can send: a name of letters, digits and hyphens, a value of one line.', mb_strimwidth(mb_scrub($name), 0, 40, '…'));
        }
        $plain = strtolower($name);
        if (\in_array($plain, self::CONNECTION, true) || str_starts_with($plain, 'proxy-')) {
            return \sprintf('The header %s is written by the shop, from the address and the body of the call.', $name);
        }

        return null;
    }
}
