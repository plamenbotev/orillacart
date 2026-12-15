<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\ShopSigningKeys;
use OrillaCart\Shared\WordPress\CliCommand;

/**
 * Looks after selling through shoppers' AI agents.
 */
final readonly class AgentsCommand implements CliCommand
{
    public function __construct(private ShopSigningKeys $keys) {}

    public static function name(): string
    {
        return 'orillacart agents';
    }

    /**
     * Gives the shop a new signing key. The key before it stays in the shop's profile for a week, so what was
     * signed with it shortly before still checks. Run it when the key may have been seen by someone else, or as
     * often as your rules ask.
     *
     * ## EXAMPLES
     *
     *     wp orillacart agents rotate
     *
     * @param list<string>          $args
     * @param array<string, string> $options
     */
    public function rotate(array $args, array $options): void
    {
        $kid = $this->keys->rotate();
        if ($kid === null) {
            \WP_CLI::error('No key could be made: PHP needs OpenSSL for it. The shop\'s log says more.');
        }
        \WP_CLI::success("The shop signs with a new key from now on: {$kid}.");
    }
}
