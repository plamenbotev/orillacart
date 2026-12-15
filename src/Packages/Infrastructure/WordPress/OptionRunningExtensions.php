<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Packages\Application\RunningExtensions;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\RemovesShopData;

/**
 * The note as an option of the site, read with the options every request reads anyway. Forgotten when the plugin
 * is activated or upgraded, where a migration may have changed the extensions without saving them one by one.
 */
final readonly class OptionRunningExtensions implements RunningExtensions, LifecycleListener, RemovesShopData
{
    public const string OPTION = 'orillacart_extensions_running';

    private const string NONE = 'none';
    private const string SOME = 'some';

    public function none(): bool
    {
        return get_option(self::OPTION) === self::NONE;
    }

    public function running(): void
    {
        update_option(self::OPTION, self::SOME, true);
    }

    public function changed(): void
    {
        delete_option(self::OPTION);
    }

    public function noneFound(): void
    {
        // add_option() writes nothing over a note that is there: "one runs", saved meanwhile, stays.
        add_option(self::OPTION, self::NONE, '', true);
    }

    public function activate(): void
    {
        $this->changed();
    }

    public function upgrade(?string $fromVersion): void
    {
        $this->changed();
    }

    public function deactivate(): void {}

    public function uninstall(): void
    {
        $this->changed();
    }
}
