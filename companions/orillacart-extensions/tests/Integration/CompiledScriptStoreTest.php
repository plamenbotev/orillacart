<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Infrastructure\SiteKeys;
use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Platform\Scripting\CompiledScriptStore;
use OrillaCartExtensions\Platform\Scripting\PreparedFolder;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;

/**
 * Prepared programs as files under the cache folder (design 82): data sealed with the site's key, opened
 * before it is read, and a file that was planted, edited or sealed by another site is thrown away and the program prepared
 * again. No file of the store is PHP, and none is ever included.
 */
final class CompiledScriptStoreTest extends RestTestCase
{
    public function testAFileIsSealedDataAndAnEditedOrPlantedOneIsNotRead(): void
    {
        $container = self::kernel()->container();
        $scripts = OnTheSite::get(Scripts::class, $container);
        $plugin = new OwnPlugin();
        $kept = new PreparedFolder($plugin);
        $store = new CompiledScriptStore($plugin, $kept, new SiteKeys());
        $source = "fn f() { return 'signed' }\n";
        $scope = 'store-test/' . bin2hex(random_bytes(4));
        $site = (string) get_current_blog_id();
        $key = Scripts::key($site, $scope, $source);
        self::assertStringStartsWith('s' . $site . '-store_test_', $key, 'the file is this site\'s');

        self::assertSame('signed', $scripts->load($source, $scope)->run('fn_f'));
        $folder = $kept->path();
        self::assertNotNull($folder, 'the cache folder is writable here');
        $path = $folder . '/' . $key . '.sealed';
        self::assertFileDoesNotExist($folder . '/' . $key . '.php', 'no PHP is written');
        self::assertSame(0o600, (int) fileperms($path) & 0o777, 'nobody else on the server reads it');
        $file = (string) file_get_contents($path);
        self::assertStringNotContainsString('manifest', $file, 'a copy of it tells nothing');
        self::assertStringNotContainsString('signed', $file);
        self::assertStringStartsWith('{"manifest":', (string) $store->opened($key, $file), 'plain data inside');
        self::assertIsArray($store->load($key));

        // Sealed for another key: moved to this one, it is refused as an edited file is.
        $other = Scripts::key($site, $scope, "fn g() { return 1 }\n");
        file_put_contents($folder . '/' . $other . '.sealed', $file);
        self::assertNull($store->load($other));
        self::assertFileDoesNotExist($folder . '/' . $other . '.sealed');

        // Edited after it was sealed: it no longer opens, and the file goes.
        file_put_contents($path, substr($file, 0, -1) . \chr(\ord($file[-1]) ^ 1));
        self::assertNull($store->load($key));
        self::assertFileDoesNotExist($path);

        // Planted: a program nobody sealed.
        file_put_contents($path, '{"manifest":[],"functions":{}}');
        self::assertNull($store->load($key));
        self::assertFileDoesNotExist($path);

        // Sealed, but not a program the Compiler makes: the Engine refuses it, and the source is prepared again.
        $refusedScope = $scope . '-refused';
        $store->put(Scripts::key($site, $refusedScope, $source), ['manifest' => [], 'functions' => ['fn_f' => ['label' => 'f', 'line' => 1, 'params' => [], 'locals' => [], 'captured' => [], 'body' => [['system', 1, null, 'id']]]]]);
        self::assertSame('signed', $scripts->load($source, $refusedScope)->run('fn_f'));
    }
}
