<?php

declare(strict_types=1);

namespace {
    // The WP-CLI methods the plugin calls. php-stubs/wp-cli-stubs still requires WordPress stubs below 7.

    final class WP_CLI
    {
        /**
         * @param callable|class-string|object $callable
         * @param array<string, mixed> $args
         */
        public static function add_command(string $name, $callable, array $args = []): bool
        {
            return true;
        }

        /** The runner: its `arguments` are the command being run, without WP-CLI's own flags. */
        public static function get_runner(): \WP_CLI\Runner
        {
            return new \WP_CLI\Runner();
        }

        public static function success(string $message): void {}

        public static function log(string $message): void {}

        public static function warning(string $message): void {}

        /**
         * Asks yes or no; ends the command on no, unless the options hold yes.
         *
         * @param array<string, mixed> $assoc_args
         */
        public static function confirm(string $question, array $assoc_args = []): void {}

        /**
         * @return never
         */
        public static function error(string $message): void
        {
            exit(1);
        }
    }
}

namespace WP_CLI {

    final class Runner
    {
        /** @var list<string> */
        public array $arguments = [];
    }
}

namespace WP_CLI\Utils {

    /**
     * @param list<array<string, mixed>> $items
     * @param list<string>               $fields
     */
    function format_items(string $format, array $items, array $fields): void {}
}
