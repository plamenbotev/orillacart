<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Cli;

/**
 * Whether this request is WP-CLI on the command line: the one test of it, for what only an operator at a terminal
 * may reach (the commands, the shell).
 */
final class WpCli
{
    public static function running(): bool
    {
        return \PHP_SAPI === 'cli' && \defined('WP_CLI') && WP_CLI === true;
    }
}
