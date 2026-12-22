<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Packages\Application\ExtensionAssets;
use OrillaCart\Shared\Lifecycle\LifecycleListener;

/**
 * The extensions' files on the web follow the plugin: written when it is switched on, made right when it is updated
 * (a new version may write them otherwise, and the request that updates serves them already), taken down when it is
 * switched off or deleted (PLAN 967, 978); switched off, nothing writes them until it is switched on (PLAN 995).
 */
final readonly class ExtensionFilesLifecycle implements LifecycleListener
{
    public function __construct(private ExtensionAssets $assets, private UploadedAssetFiles $files) {}

    public function activate(): void
    {
        $this->files->switchOn();
        $this->assets->publishAll();
    }

    public function upgrade(?string $fromVersion): void
    {
        $this->files->switchOn();
        $this->assets->publishAll();
    }

    public function deactivate(): void
    {
        $this->assets->clear();
    }

    public function uninstall(): void
    {
        // The lock stays, saying "off": a request still running when the plugin went writes nothing (PLAN 995).
        $this->assets->clear();
    }
}
