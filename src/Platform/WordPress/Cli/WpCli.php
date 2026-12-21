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

    /** Whether this is WP-CLI running the command named by these words, as `wp orillacart shell` is ['orillacart', 'shell']. */
    public static function runs(string ...$command): bool
    {
        if (!self::running() || !class_exists(\WP_CLI::class, false)) {
            return false;
        }
        return \array_slice(\WP_CLI::get_runner()->arguments, 0, \count($command)) === $command;
    }
}
