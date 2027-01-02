<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Security;

/**
 * Whoever runs the server the shop is on: the site's administrator, and on a network of sites the network's, not
 * one site's. What reaches past the site is theirs to decide, such as naming an address on the server's own
 * network for the shop to call; everyone else's addresses go through Shared\WordPress\OutboundRequests, which
 * calls public ones only.
 *
 * Asked as a capability of its own (RIGHT), which WordPress turns into the one that holds on this install
 * (Platform\WordPress\Security\ServerOperatorRight). No role is given it, so where nothing turns it, nobody holds it.
 */
final class ServerOperator
{
    public const string RIGHT = 'orillacart_server_operator';

    /** The WordPress capability that makes someone the server's operator. */
    public static function needs(bool $network): string
    {
        return $network ? 'manage_network_options' : 'manage_options';
    }
}
