<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

/**
 * The callbacks other plugins hooked on one of the shop's actions, each run on its own (design 84): one that throws
 * is reported and stops neither the others nor the shop's work. WordPress itself runs them one after the other, so
 * the first that throws would end them all.
 */
final class HookCallbacks
{
    /**
     * Puts each callback now on the action behind a guard that catches what it throws. Their places and keys stay,
     * so a plugin can still remove its own; one guarded before is left as it is.
     *
     * @param \Closure(\Closure(): void, mixed, list<mixed>): void $guard runs the callback it is given, and is told whose it is and what the action passes
     */
    public static function guard(string $action, \Closure $guard): void
    {
        $hook = self::hook($action);
        if ($hook === null) {
            return;
        }
        foreach ($hook->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $key => $callback) {
                $function = $callback['function'];
                if (!$function instanceof GuardedCallback) {
                    $hook->callbacks[$priority][$key] = ['function' => new GuardedCallback($function, $guard), 'accepted_args' => $callback['accepted_args']];
                }
            }
        }
    }

    /** @return array<string, mixed> the action's callbacks, by priority and key */
    public static function of(string $action): array
    {
        $keys = [];
        foreach (self::hook($action)->callbacks ?? [] as $priority => $callbacks) {
            foreach ($callbacks as $key => $callback) {
                $function = $callback['function'];
                $keys["{$priority}/{$key}"] = $function instanceof GuardedCallback ? $function->callback : $function;
            }
        }

        return $keys;
    }

    /** Where a callback is, for the shop to find the plugin: a function or method name, or a closure's file and line. */
    public static function describe(mixed $callback): string
    {
        try {
            return match (true) {
                \is_string($callback) => $callback,
                \is_array($callback) && \count($callback) === 2 && \is_string($callback[1]) => (\is_object($callback[0]) ? $callback[0]::class : (\is_string($callback[0]) ? $callback[0] : '?')) . '::' . $callback[1],
                $callback instanceof HeardAction => $callback->name,
                $callback instanceof \Closure => self::closureAt(new \ReflectionFunction($callback)),
                \is_object($callback) => $callback::class,
                default => 'an unknown callback',
            };
        } catch (\ReflectionException) {
            return 'an unknown callback';
        }
    }

    /** The file a callback is in; empty where it has none. */
    public static function file(mixed $callback): string
    {
        try {
            return (string) match (true) {
                \is_array($callback) && \count($callback) === 2 && (\is_object($callback[0]) || \is_string($callback[0])) && \is_string($callback[1]) => new \ReflectionMethod($callback[0], $callback[1])->getFileName(),
                $callback instanceof \Closure, \is_string($callback) && \function_exists($callback) => new \ReflectionFunction($callback)->getFileName(),
                \is_object($callback) => new \ReflectionObject($callback)->getFileName(),
                default => '',
            };
        } catch (\ReflectionException) {
            return '';
        }
    }

    private static function closureAt(\ReflectionFunction $function): string
    {
        return \sprintf('a closure in %s:%d', (string) $function->getFileName(), (int) $function->getStartLine());
    }

    private static function hook(string $action): ?\WP_Hook
    {
        global $wp_filter;
        $hook = \is_array($wp_filter) ? ($wp_filter[$action] ?? null) : null;

        return $hook instanceof \WP_Hook ? $hook : null;
    }
}
