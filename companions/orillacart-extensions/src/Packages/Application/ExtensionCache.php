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
     * Keeps the value for at most so many seconds.
     *
     * @throws \OrillaCartExtensions\Scripting\Domain\ScriptError when the extension keeps as much as it may already (CacheRoom)
     */
    public function put(string $extension, string $key, mixed $value, int $seconds): void;

    public function forget(string $extension, string $key): void;

    /** What the extension kept that holds the email of a person erased, the address whole and in any form. */
    public function forgetMentioning(string $extension, string $email): void;

    /** Everything the extension kept: on uninstalling. */
    public function forgetExtension(string $extension): void;
}
