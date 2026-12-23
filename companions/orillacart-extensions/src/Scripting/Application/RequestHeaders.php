<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

/**
 * Which headers of a request a script reads, a route's or a payment gateway told by its provider: an allow-list. Some
 * a script always reads; the declaration names others (`headers: ["x-acme-signature"]`), which the manager reads when
 * enabling the extension. Many headers are the
 * caller's sign-in, and what a server in front of the shop calls its own is not known here (a proxy's access token,
 * a company's single sign-on). So a declaration names only what is made like the headers a provider signs its webhooks
 * with, never any it likes: a manager cannot tell from a name that it is somebody's key.
 */
final class RequestHeaders
{
    /** The most one declaration names. */
    public const int MOST = 5;

    /**
     * What a browser or an app says of itself, and what providers sign their webhooks with (Stripe; Standard
     * Webhooks, as Svix sends them; GitHub; Shopify; PayPal's), for webhook.verify.
     */
    private const array ALWAYS = [
        'accept', 'accept-language', 'content-type', 'user-agent', 'x-request-id',
        'stripe-signature', 'webhook-id', 'webhook-timestamp', 'webhook-signature', 'svix-id', 'svix-timestamp', 'svix-signature',
        'x-hub-signature-256', 'x-shopify-hmac-sha256', 'x-signature', 'x-webhook-signature',
        'paypal-transmission-id', 'paypal-transmission-time', 'paypal-transmission-sig', 'paypal-cert-url', 'paypal-auth-algo',
    ];

    /**
     * A sender's name, then what the header is: a signature (x-acme-signature, x-acme-signature-256,
     * x-acme-hmac-sha256, x-acme-sign), when it was signed (x-acme-timestamp), what it tells of (x-acme-event, x-acme-topic) or the
     * message's own id (x-acme-webhook-id). Not every …-id: x-session-id is a sign-in.
     */
    private const string NAMED = '/\A(?=.{1,64}\z)(?:[a-z0-9]+-)+(?:(?:signature|sign|sig|hmac)(?:-(?:sha)?[0-9]{1,3}|-timestamp)?|timestamp|event|topic|(?:webhook|event|delivery)-id)\z/';

    /** Whether a declaration may name the header, in capitals or not. */
    public static function mayName(string $header): bool
    {
        $header = strtolower($header);

        return \in_array($header, self::ALWAYS, true) || preg_match(self::NAMED, $header) === 1;
    }

    /**
     * The headers a declaration names besides those every script reads, in lower case.
     *
     * @param array{props: array<string, mixed>, ...} $declaration as the manifest has it
     *
     * @return list<string>
     */
    public static function named(array $declaration): array
    {
        $declared = $declaration['props']['headers'] ?? null;
        $names = array_map(strtolower(...), array_filter(\is_array($declared) ? $declared : [], \is_string(...)));

        return \array_slice(array_values(array_unique(array_filter($names, static fn(string $name): bool => self::mayName($name) && !\in_array($name, self::ALWAYS, true)))), 0, self::MOST);
    }

    /**
     * What the script gets of a request's headers.
     *
     * @param array<string, string> $sent  by name, in lower case
     * @param list<string>          $named as named() gives them
     *
     * @return array<string, string>
     */
    public static function read(array $sent, array $named): array
    {
        return array_intersect_key($sent, array_flip([...self::ALWAYS, ...$named]));
    }
}
