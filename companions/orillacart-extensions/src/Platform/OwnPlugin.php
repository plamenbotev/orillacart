<?php

declare(strict_types=1);

namespace OrillaCart\Platform;

/** This plugin's own files: where they are and which build of it they are. */
final class OwnPlugin
{
    private const string FILE = 'orillacart-extensions.php';

    /** Its main file, as WordPress's functions take it. */
    public readonly string $file;
    private ?string $build = null;

    /** @param string|null $file another plugin's main file, in tests */
    public function __construct(?string $file = null)
    {
        $this->file = $file ?? \dirname(__DIR__, 2) . '/' . self::FILE;
    }

    public function path(string $relative): string
    {
        return \dirname($this->file) . '/' . $relative;
    }

    /**
     * The version its header says and its newest migration, "2.0.0+20261222100000": what it keeps prepared, and what
     * it does once after an update, go by it.
     */
    public function build(): string
    {
        if ($this->build === null) {
            $found = glob($this->path('migrations/Version*.php'));
            $migrations = array_map(static fn(string $file): string => basename($file, '.php'), $found === false ? [] : $found);
            $this->build = $this->version() . '+' . substr($migrations === [] ? '' : max($migrations), \strlen('Version'));
        }

        return $this->build;
    }

    public function version(): string
    {
        return preg_match('/^ \* Version:\s*(\S+)/m', (string) file_get_contents($this->file, length: 2048), $found) === 1 ? $found[1] : throw new \LogicException('The plugin\'s header has no version.');
    }
}
