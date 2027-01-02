<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Security;

use OrillaCart\Shared\Security\ServerOperator;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * Says what being the server's operator needs on this install (ServerOperator::needs()), where WordPress works out
 * what a capability needs. Before the keys' filter, so a key is held to its role here as everywhere.
 */
#[AsHook('map_meta_cap', method: 'needed', filter: true, priority: 10, arguments: 2, anySite: true)]
final readonly class ServerOperatorRight
{
    public function needed(mixed $needed, mixed $capability): mixed
    {
        return $capability === ServerOperator::RIGHT ? [ServerOperator::needs(is_multisite())] : $needed;
    }
}
