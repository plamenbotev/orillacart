<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Extension\Data\StorePart;
use OrillaCart\Extension\Data\StoreParts;
use OrillaCart\Extension\Registry;
use OrillaCart\Packages\Domain\ExtensionsNotReady;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Extension\Registrant;

/**
 * What the extensions keep in the shop's store: each extension is a part of this plugin's, so none reads another's,
 * nor what a plugin of its name keeps.
 */
final class ExtensionStore implements Registrant, StoreParts
{
    /** What they keep is found by it, so it never changes. */
    private const string NAME = 'extensions';

    private ?Store $store = null;

    /**
     * @param \Closure(): PackageService  $packages a closure: it needs this
     * @param \Closure(): ExtensionFields $fields   a closure, as the packages
     */
    public function __construct(
        private readonly InstalledExtensions $shop,
        private readonly MainFile $plugin,
        private readonly SiteWords $words,
        private readonly \Closure $packages,
        private readonly \Closure $fields,
    ) {}

    public function register(Registry $registry): void
    {
        $this->store = $registry->store(new StoreDeclaration(self::NAME, $this->plugin->file(), $this->words->text('Extensions'), parts: $this));
    }

    /**
     * What one extension keeps, running or not.
     *
     * @throws ExtensionsNotReady while the shop does not have the extensions registered
     */
    public function of(StorePart $extension): Store
    {
        if ($this->store === null) {
            // The shop asks for what is registered the first time it needs it: now.
            $this->shop->stores();
        }

        return ($this->store ?? throw new ExtensionsNotReady())->part($extension);
    }

    public function parts(): array
    {
        return ($this->fields)()->parts();
    }

    public function titles(): array
    {
        try {
            return array_column(($this->packages)()->all(), 'name', 'id');
        } catch (ExtensionsNotReady) {
            return [];
        }
    }
}
