<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\WordPress;

use OrillaCartExtensions\Packages\Application\ExtensionAssets;
use OrillaCartExtensions\Packages\Application\RunningExtensions;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\KeptAWhile;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\UploadedAssetFiles;
use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Platform\Scripting\PreparedFolder;
use Psr\Log\LoggerInterface;

/**
 * What this plugin keeps outside its tables follows it: the extensions' files on the web (PLAN 967, 978), the list of
 * the ones that run, and their prepared programs. All of it is made right by the first request after it is switched on
 * or updated, before that request shows anything, and taken down when it, or the shop it runs in, is switched off;
 * then nothing writes the files until it is on again (PLAN 995). Deleting it is uninstall.php's.
 */
final readonly class OwnLifecycle
{
    /** The build this site was last made right for. */
    public const string BUILD_OPTION = 'orillacart_extensions_build';
    private const string FAILED_TRANSIENT = 'orillacart_extensions_not_ready';
    private const int RETRY_AFTER_SECONDS = 300;

    public function __construct(
        private ExtensionAssets $assets,
        private UploadedAssetFiles $files,
        private RunningExtensions $running,
        private PreparedFolder $prepared,
        private OwnPlugin $plugin,
        private LoggerInterface $logger,
    ) {}

    /** Once after it was switched on or updated. One that fails (the shop's tables are not there yet) is tried again a while later. */
    public function begin(): void
    {
        if (get_option(self::BUILD_OPTION) === $this->plugin->build() || get_transient(self::FAILED_TRANSIENT) !== false) {
            return;
        }
        try {
            // A migration may have changed the extensions without saving them one by one.
            $this->running->changed();
            $this->files->switchOn();
            $this->assets->publishAll();
            $this->prepared->clearOld();
        } catch (\Throwable $e) {
            KeptAWhile::keep(self::FAILED_TRANSIENT, 1, self::RETRY_AFTER_SECONDS);
            $this->logger->error('OrillaCart Extensions could not make its files right after it was switched on or updated, and tries again in five minutes: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return;
        }
        update_option(self::BUILD_OPTION, $this->plugin->build(), true);
    }

    public function end(): void
    {
        $this->assets->clear();
        $this->prepared->clear();
        delete_option(self::BUILD_OPTION);
        delete_transient(self::FAILED_TRANSIENT);
    }
}
