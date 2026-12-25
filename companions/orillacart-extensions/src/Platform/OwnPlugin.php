<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform;

use OrillaCartExtensions\Packages\Application\MainFile;
use OrillaCartExtensions\Packages\Infrastructure\Database\ExtensionTables;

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

    public function address(string $path): string
    {
        return plugins_url($path, $this->file);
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

    /**
     * One of its scripts, as the build describes it beside the file.
     *
     * @param non-empty-string $name such as "extension-frame"
     *
     * @return array{url: string, dependencies: list<non-empty-string>, version: string}
     */
    public function script(string $name): array
    {
        $path = 'build/admin/' . $name;
        $file = $this->path($path . '.asset.php');
        $meta = is_file($file) ? require $file : [];
        $dependencies = [];
        foreach (\is_array($meta) && \is_array($meta['dependencies'] ?? null) ? $meta['dependencies'] : [] as $handle) {
            if (\is_string($handle) && $handle !== '') {
                $dependencies[] = $handle;
            }
        }

        return [
            'url' => plugins_url($path . '.js', $this->file),
            'dependencies' => $dependencies,
            'version' => \is_array($meta) && \is_string($meta['version'] ?? null) ? $meta['version'] : $this->version(),
        ];
    }

    public function version(): string
    {
        return preg_match('/^ \* Version:\s*(\S+)/m', (string) file_get_contents($this->file, length: 2048), $found) === 1 ? $found[1] : throw new \LogicException('The plugin\'s header has no version.');
    }
}
