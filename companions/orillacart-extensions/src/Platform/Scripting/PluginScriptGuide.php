<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\Scripting;

use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Scripting\Application\ScriptGuide;

/**
 * The guide as the plugin ships it: docs/extension-scripts-guide.md in its folder.
 */
final readonly class PluginScriptGuide implements ScriptGuide
{
    public const string FILE = 'docs/extension-scripts-guide.md';

    public function __construct(private OwnPlugin $plugin) {}

    public function markdown(): string
    {
        return $this->read(self::FILE);
    }

    private function read(string $file): string
    {
        $path = $this->plugin->path($file);
        $text = is_readable($path) ? file_get_contents($path) : false;

        return $text === false ? '' : $text;
    }
}
