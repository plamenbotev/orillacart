<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\Scripting;

use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Scripting\Application\ScriptStore;

/**
 * Prepared programs as JSON files under a cache folder of the plugin's own (PreparedFolder, `<build>/<key>.json`, design 82); a new
 * build gets a new folder and the old one is cleared. Without a writable folder nothing is kept and
 * each request prepares the programs it runs.
 *
 * A file is plain data, decoded to arrays, never objects; nothing in it is ever evaluated or included. It carries
 * the site's signature of its build, its key and its data on its last line, so a file planted, edited, moved from
 * another key or build or from another site is refused and deleted, and the program prepared again from the
 * source. The Engine refuses anything that is not a program the Compiler makes, signed or not.
 *
 * Each site's programs live under their own keys, so two sites of a network with the same extension never share
 * a file.
 */
final readonly class CompiledScriptStore implements ScriptStore
{
    private const string TRAILER = "\n// signed ";
    /** How deep a program's data may nest: as deep as the parser lets a script go, and some. */
    private const int DEPTH = 512;

    /** @param string|null $secret what the signatures are made with; null for the site's own */
    public function __construct(private OwnPlugin $plugin, private PreparedFolder $folder, #[\SensitiveParameter] private ?string $secret = null) {}

    public function site(): string
    {
        return \function_exists('get_current_blog_id') ? (string) get_current_blog_id() : '1';
    }

    public function load(string $key): ?array
    {
        $path = $this->path($key);
        if ($path === null || !is_file($path)) {
            return null;
        }
        $file = file_get_contents($path);
        $json = $file === false ? null : $this->unsigned($key, $file);
        $program = $json === null ? null : json_decode($json, true, self::DEPTH);
        if (!\is_array($program)) {
            @unlink($path);

            return null;
        }

        return $program;
    }

    public function put(string $key, array $program): void
    {
        $path = $this->path($key);
        // A program whose text is not UTF-8 (a script's string of other bytes) is kept by no file: it is prepared each request.
        $json = json_encode($program, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES, self::DEPTH);
        if ($path === null || $json === false) {
            return;
        }
        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($temporary, $this->signed($key, $json)) === false || !chmod($temporary, 0o600) || !rename($temporary, $path)) {
            @unlink($temporary);
        }
    }

    /**
     * The data with the site's signature of it, its key and the build on a last line: a signed file moved to
     * another key or build is refused as an edited one is.
     */
    public function signed(string $key, string $json): string
    {
        return $json . self::TRAILER . $this->signature($key, $json) . "\n";
    }

    /** The data a signed file of this key holds, or null when the signature is missing, not this site's, or of another key or build. */
    public function unsigned(string $key, string $file): ?string
    {
        $at = strrpos($file, self::TRAILER);
        if ($at === false) {
            return null;
        }
        $json = substr($file, 0, $at);
        $signature = rtrim(substr($file, $at + \strlen(self::TRAILER)), "\n");

        return hash_equals($this->signature($key, $json), $signature) ? $json : null;
    }

    /** This plugin's alone: what else the site signs with its secret, it signs with other words before it. */
    private function signature(string $key, string $json): string
    {
        return hash_hmac('sha256', "orillacart-extensions prepared script\n{$this->plugin->build()}\n{$key}\n{$json}", $this->secret ?? wp_salt('auth') . '|' . $this->site());
    }

    private function path(string $key): ?string
    {
        $folder = $this->folder->path();

        return $folder === null ? null : $folder . '/' . self::safe($key) . '.json';
    }

    private static function safe(string $key): string
    {
        return preg_replace('/[^A-Za-z0-9_-]/', '_', $key) ?? $key;
    }
}
