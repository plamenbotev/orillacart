<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\Scripting;

use OrillaCartExtensions\Packages\Infrastructure\SiteKeys;
use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Scripting\Application\ScriptStore;

/**
 * Prepared programs as sealed files under a cache folder of the plugin's own (PreparedFolder, `<build>/<key>.sealed`, design 82); a new
 * build gets a new folder and the old one is cleared. Without a writable folder nothing is kept and
 * each request prepares the programs it runs.
 *
 * A file is plain data, decoded to arrays, never objects; nothing in it is ever evaluated or included. It is sealed with
 * the site's key for its build and its key, so a copy of the folder tells nobody what the extensions do, and a file
 * planted, edited, moved from another key or build or from another site does not open: it is deleted, and the program
 * prepared again from the source. The Engine refuses anything that is not a program the Compiler makes, sealed or not.
 *
 * Each site's programs live under their own keys, so two sites of a network with the same extension never share
 * a file.
 */
final readonly class CompiledScriptStore implements ScriptStore
{
    private const string PURPOSE = 'prepared script';
    /** How deep a program's data may nest: as deep as the parser lets a script go, and some. */
    private const int DEPTH = 512;

    public function __construct(private OwnPlugin $plugin, private PreparedFolder $folder, private SiteKeys $keys) {}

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
        $json = $file === false ? null : $this->opened($key, $file);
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
        if (file_put_contents($temporary, $this->sealed($key, $json)) === false || !chmod($temporary, 0o600) || !rename($temporary, $path)) {
            @unlink($temporary);
        }
    }

    /** The data sealed (XChaCha20-Poly1305), for this key and build alone. */
    public function sealed(string $key, string $json): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);

        return $nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($json, $this->whose($key), $nonce, $this->keys->for(self::PURPOSE));
    }

    /** The data a file of this key holds, or null when it is not one this site sealed for the key and the build. */
    public function opened(string $key, string $file): ?string
    {
        if (\strlen($file) < \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES + \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_ABYTES) {
            return null;
        }
        $nonce = substr($file, 0, \SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $json = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($file, \strlen($nonce)), $this->whose($key), $nonce, $this->keys->for(self::PURPOSE));

        return $json === false ? null : $json;
    }

    /** What the seal is tied to besides the data. */
    private function whose(string $key): string
    {
        return $this->plugin->build() . "\n" . $key;
    }

    private function path(string $key): ?string
    {
        $folder = $this->folder->path();

        return $folder === null ? null : $folder . '/' . self::safe($key) . '.sealed';
    }

    private static function safe(string $key): string
    {
        return preg_replace('/[^A-Za-z0-9_-]/', '_', $key) ?? $key;
    }
}
