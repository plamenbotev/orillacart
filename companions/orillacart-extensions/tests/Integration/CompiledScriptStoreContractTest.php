<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCartExtensions\Packages\Infrastructure\SiteKeys;
use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Platform\Scripting\CompiledScriptStore;
use OrillaCartExtensions\Platform\Scripting\PreparedFolder;
use OrillaCartExtensions\Scripting\Application\ScriptStore;
use OrillaCartExtensions\Tests\Fixtures\Scripting\ScriptStoreContract;

/** The prepared programs as the site keeps them, in its cache folder, to the same contract as the tests' (InMemoryScriptStoreTest). */
final class CompiledScriptStoreContractTest extends ScriptStoreContract
{
    protected function tearDown(): void
    {
        $folder = new PreparedFolder(new OwnPlugin())->path();
        $files = $folder === null ? false : glob($folder . '/*' . self::KEY . '*');
        foreach (\is_array($files) ? $files : [] as $file) {
            @unlink($file);
        }
    }

    protected function store(): ScriptStore
    {
        return new CompiledScriptStore(new OwnPlugin(), new PreparedFolder(new OwnPlugin()), new SiteKeys());
    }
}
