<?php

declare(strict_types=1);

namespace OrillaCart\Search\Application;

use OrillaCart\Search\Domain\EngineSettings;

/**
 * What whoever changes the search engine may say of where OpenSearch is. The shop sends requests to that address
 * and shows what comes back, so an address on the server's own network is for whoever runs the server to name
 * (Shared\Security\ServerOperator); the site's administrator names a public one; anyone else names none, and
 * switches between the database and the server already saved.
 */
enum AddressRight
{
    /** Names no address: the saved connection stays as it is. */
    case None;
    /** Names an address the shop calls only where it is a public one. */
    case PublicOnly;
    /** Names any address, the server's own network included. */
    case ServerNetwork;

    public function names(): bool
    {
        return $this !== self::None;
    }

    /**
     * Whether the address being saved may be on the server's own network: named by whoever runs the server now,
     * or the very address they saved before. Anything else about it changed, it is a new address.
     */
    public function onServerNetwork(string $address, EngineSettings $saved): bool
    {
        return match ($this) {
            self::ServerNetwork => true,
            self::PublicOnly => $saved->serverNetwork && $address === $saved->host,
            self::None => false,
        };
    }
}
