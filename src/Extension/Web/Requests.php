<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Web;

use OrillaCart\Extension\ProviderUnavailable;

/**
 * Calls to other servers whose address somebody typed: a customer, the owner, another service (Registry::web()). They
 * go over https to public addresses only, never to the server itself, its network or its cloud's own services, however
 * the name resolves. On a site in development (WP_ENVIRONMENT_TYPE) its own local names are called too, and over http.
 * Since version 42.
 */
interface Requests
{
    /** The most of an answer that is read, in bytes. */
    public const int MOST_BYTES = 1_048_576;

    /**
     * Sends one request and waits for the answer. No redirect is followed: a 3xx is the answer, its address in the
     * header "location". Not inside a transaction of the shop's: ask before it, or once it is saved.
     *
     * @param string                $method  GET, HEAD, POST, PUT, PATCH or DELETE
     * @param array<string, string> $headers one line each
     *
     * @throws \InvalidArgumentException for what cannot be sent: another method, no https address, a header of two lines
     * @throws ProviderUnavailable       when there is no answer in time, or the address is not one the shop calls
     */
    public function send(string $method, string $url, array $headers = [], ?string $body = null, float $seconds = 10.0): Answer;
}
