<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Domain;

/**
 * Who holds a key, said when it is made. Each has one door, and a key opens only its own:
 *
 * - an integration (an accounting app, a warehouse, a script) calls the shop's routes, and does at once what its
 *   role allows;
 * - an AI assistant calls the shop's MCP endpoint, where what the owner chose for it holds: the tools it has, and
 *   what it asks the owner before doing.
 *
 * Were an assistant's key to open the routes too, whoever holds it could do there, unasked, what the owner wanted to
 * be asked about: so it does not.
 */
enum KeyHolder: string
{
    case Integration = 'integration';
    case Assistant = 'assistant';
}
