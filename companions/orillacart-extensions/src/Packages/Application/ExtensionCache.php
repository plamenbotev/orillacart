<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * What an extension's scripts keep for a while (`cache.*`): a provider's token until it expires, a rate table for
 * an hour. Each extension has its own keys; an uninstalled extension's are gone with it.
 */
interface ExtensionCache
{
    /** The value kept under the key, or null when nothing is (or it expired). */
    public function get(string $extension, string $key): mixed;

    /**
     * Keeps the value for at most so many seconds: less where the extension keeps as much as it may (HostRules) and
     * others end later.
     */
    public function put(string $extension, string $key, mixed $value, int $seconds): void;

    public function forget(string $extension, string $key): void;

    /** Everything every extension kept, its routes' answers too: a person was erased, and what is kept for a while may go at any time. */
    public function forgetAll(): void;

    /** Everything the extension kept, its routes' answers too: on uninstalling. */
    public function forgetExtension(string $extension): void;

    /** What any extension kept whose time is over. */
    public function forgetEnded(): void;
}
