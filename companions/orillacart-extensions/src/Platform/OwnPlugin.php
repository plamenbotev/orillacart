<?php

declare(strict_types=1);

namespace OrillaCart\Platform;

use OrillaCart\Packages\Application\MainFile;
use OrillaCart\Packages\Infrastructure\Database\ExtensionTables;

/** This plugin's own files: where they are and which build of it they are. */
final class OwnPlugin implements MainFile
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

    public function file(): string
    {
        return $this->file;
    }

    public function path(string $relative): string
    {
        return \dirname($this->file) . '/' . $relative;
    }

    /**
     * The version its header says and the last step of its tables, "2.0.0+5": what it keeps prepared, and what it does
     * once after an update, go by it.
     */
    public function build(): string
    {
        return $this->build ??= $this->version() . '+' . array_key_last(ExtensionTables::STEPS);
    }

    public function version(): string
    {
        return preg_match('/^ \* Version:\s*(\S+)/m', (string) file_get_contents($this->file, length: 2048), $found) === 1 ? $found[1] : throw new \LogicException('The plugin\'s header has no version.');
    }
}
