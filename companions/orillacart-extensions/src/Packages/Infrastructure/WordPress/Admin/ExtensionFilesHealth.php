<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress\Admin;

use OrillaCart\Packages\Application\ExtensionAssets;
use OrillaCart\Packages\Infrastructure\WordPress\UploadedAssetFiles;

/**
 * Whether the web server serves the extensions' folder as the shop asks (PLAN 966): only the files it writes,
 * with headers that keep a browser from reading them as something else, and an SVG from running script. The
 * folder's `.htaccess` says so to Apache; nginx, and Apache without AllowOverride, read none of it, and then
 * serve whatever lies there, PHP included, so the check shows the rule to add. And whether the folder holds what
 * the extensions serve and nothing else: the check makes it so, and names what PHP could not change (PLAN 979).
 */
final readonly class ExtensionFilesHealth
{
    public function __construct(private UploadedAssetFiles $files, private ExtensionAssets $assets) {}

    public static function label(): string
    {
        return __('Extension files on the web', 'orillacart');
    }

    /** @return array{status: string, label: string, description: string} */
    public function check(): array
    {
        // Made right first, as it should be: what stays wrong, whatever else holds (PLAN 979).
        $left = $this->assets->publishAll();
        if ($left !== []) {
            return self::found(
                'critical',
                __('The extensions’ files on the web are not as they should be', 'orillacart'),
                \sprintf(
                    /* translators: %s: files and folders on the server */
                    __('The shop could not change these, so the web server may still serve files of extensions that are switched off, or miss files of ones that are on. Let PHP write to these files and folders, or remove the files of switched-off extensions by hand: %s', 'orillacart'),
                    implode(', ', $left),
                ),
            );
        }
        $serving = $this->files->serving();
        if ($serving['refuses'] === false) {
            return self::found(
                'critical',
                __('The web server serves any file in the extensions’ folder', 'orillacart'),
                \sprintf(
                    /* translators: %s: the web server's rule */
                    __('It should serve only the scripts, stylesheets and pictures the shop writes there, and refuse everything else, PHP included. Your server does not read the folder’s .htaccess (nginx, or Apache with AllowOverride None). Add this to the site’s nginx configuration, or allow the .htaccess on Apache: %s', 'orillacart'),
                    $serving['rule'],
                ),
            );
        }
        if ($serving['headers'] === false) {
            return self::found(
                'recommended',
                __('The web server sends extension files without their protections', 'orillacart'),
                \sprintf(
                    /* translators: %s: the web server's rule */
                    __('It should send them with the headers that keep a browser from reading a file as something else and a picture from running script. On Apache, turn on mod_headers. On nginx, use this rule: %s', 'orillacart'),
                    $serving['rule'],
                ),
            );
        }
        if ($serving['refuses'] === null || $serving['headers'] === null) {
            return self::found(
                'recommended',
                __('The shop could not test how extension files are served', 'orillacart'),
                \sprintf(
                    /* translators: %s: the web server's rule */
                    __('The site did not answer the shop’s request for a test file. If the site runs on nginx, make sure its configuration has this rule: %s', 'orillacart'),
                    $serving['rule'],
                ),
            );
        }

        return self::found(
            'good',
            __('Extension files are served safely', 'orillacart'),
            __('The web server serves only the files the shop writes, with their protections.', 'orillacart'),
        );
    }

    /** @return array<string, array{label: string, value: string}> for Site Health → Info */
    public function info(): array
    {
        $serving = $this->files->serving();
        $said = static fn(?bool $value): string => match ($value) {
            true => __('yes', 'orillacart'),
            false => __('no', 'orillacart'),
            null => __('not tested', 'orillacart'),
        };

        return [
            'refuses' => ['label' => __('Refuses other files', 'orillacart'), 'value' => $said($serving['refuses'])],
            'headers' => ['label' => __('Sends the protections', 'orillacart'), 'value' => $said($serving['headers'])],
        ];
    }

    /** @return array{status: string, label: string, description: string} */
    private static function found(string $status, string $label, string $description): array
    {
        return ['status' => $status, 'label' => $label, 'description' => $description];
    }
}
