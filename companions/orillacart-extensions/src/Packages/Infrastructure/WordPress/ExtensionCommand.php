<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCartExtensions\Packages\Application\PackageAlreadyInstalled;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Scripting\Domain\Refusal;
use OrillaCartExtensions\Scripting\Infrastructure\WordPress\TerminalText;

/**
 * `wp orillacart extension install <file.zip> [--replace] [--keep-secrets]`: installs an extension from a zip
 * (design 58), a new one as a draft; the files of an installed one with the same id are replaced only with
 * --replace, and its secrets forgotten unless --keep-secrets says the zip is its own new version (PLAN 965). `wp orillacart extension export <id> [<file.zip>]`: writes
 * it as a zip, by default `<id>-<version>.zip` in the current folder. `wp orillacart extension list`: the site's
 * extensions with their state.
 */
final readonly class ExtensionCommand
{
    public function __construct(private PackageService $packages) {}

    /**
     * @param list<string>          $args
     * @param array<string, string> $options
     */
    public function install(array $args, array $options): void
    {
        $file = $args[0] ?? '';
        if ($file === '' || !is_file($file)) {
            \WP_CLI::error('Name the zip: wp orillacart extension install <file.zip>');
        }
        try {
            $installed = $this->packages->installArchive($file, isset($options['replace']), isset($options['keep-secrets']));
        } catch (PackageAlreadyInstalled $e) {
            \WP_CLI::error(\sprintf('An extension with the id "%s" is installed: %s. Add --replace to put the zip\'s files in its place; its secrets are forgotten unless you also add --keep-secrets, for a new version of the same extension.', $e->id, TerminalText::of($e->name)));
        } catch (Refusal $e) {
            \WP_CLI::error(TerminalText::of($e->getMessage()));
        }
        foreach ($installed->skipped as $skipped) {
            \WP_CLI::warning(\sprintf('Left out %s: not an extension\'s file.', TerminalText::of($skipped)));
        }
        foreach ($installed->extension->findings ?? [] as $finding) {
            \WP_CLI::warning(TerminalText::of($finding));
        }
        \WP_CLI::success(\sprintf(isset($options['replace']) ? 'Replaced the files of %s (%s), %s.' : 'Installed %s (%s), %s.', TerminalText::of($installed->extension->name), $installed->extension->id, $installed->extension->state));
    }

    /**
     * @param list<string>          $args
     * @param array<string, string> $options
     */
    public function export(array $args, array $options): void
    {
        $id = $args[0] ?? '';
        if ($id === '') {
            \WP_CLI::error('Name the extension: wp orillacart extension export <id> [<file.zip>]');
        }
        try {
            $archive = $this->packages->archive($id);
        } catch (Refusal $e) {
            \WP_CLI::error(TerminalText::of($e->getMessage()));
        }
        $to = $args[1] ?? $archive->filename;
        if (file_put_contents($to, (string) base64_decode($archive->content, true)) === false) {
            \WP_CLI::error(\sprintf('Could not write %s.', $to));
        }
        \WP_CLI::success(\sprintf('Wrote %s.', $to));
    }

    /**
     * @param list<string>          $args
     * @param array<string, string> $options
     */
    public function list(array $args, array $options): void
    {
        $rows = array_map(static fn($view): array => ['id' => $view->id, 'name' => TerminalText::of($view->name), 'version' => TerminalText::of($view->version), 'state' => $view->state], $this->packages->all());
        \WP_CLI\Utils\format_items('table', $rows, ['id', 'name', 'version', 'state']);
    }
}
