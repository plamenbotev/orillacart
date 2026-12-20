<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\CacheFolders;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\Scripting\CompiledScriptStore;
use OrillaCart\Platform\WordPress\Security\SiteSignatures;
use OrillaCart\Scripting\Application\ScriptStore;
use OrillaCart\Tests\Fixtures\Scripting\ScriptStoreContract;

/** The compiled classes as the site keeps them, in its cache folder, to the same contract as the tests' (InMemoryScriptStoreTest). */
final class CompiledScriptStoreContractTest extends ScriptStoreContract
{
    protected function tearDown(): void
    {
        $folder = CacheFolders::path('scripts', self::context()->build);
        $files = $folder === null ? false : glob($folder . '/*' . self::KEY . '*');
        foreach (\is_array($files) ? $files : [] as $file) {
            @unlink($file);
        }
    }

    protected function store(): ScriptStore
    {
        return new CompiledScriptStore(self::context(), SiteSignatures::create());
    }

    private static function context(): PluginContext
    {
        return new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION);
    }
}
