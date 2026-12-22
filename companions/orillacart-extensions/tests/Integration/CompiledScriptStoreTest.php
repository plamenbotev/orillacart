<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\CacheFolders;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\Scripting\CompiledScriptStore;
use OrillaCart\Platform\WordPress\Security\SiteSignatures;
use OrillaCart\Scripting\Application\Scripts;

/**
 * Prepared programs as files under the cache folder (design 82): plain JSON, signed when written, checked before
 * read, and a file that was planted, edited or signed by another site is thrown away and the program prepared
 * again. No file of the store is PHP, and none is ever included.
 */
final class CompiledScriptStoreTest extends RestTestCase
{
    public function testAFileIsSignedDataAndAnEditedOrPlantedOneIsNotRead(): void
    {
        $container = self::kernel()->container();
        $scripts = $container->get(Scripts::class);
        $context = $container->get(PluginContext::class);
        \assert($scripts instanceof Scripts && $context instanceof PluginContext);
        $store = new CompiledScriptStore($context, SiteSignatures::create());
        $source = "fn f() { return 'signed' }\n";
        $scope = 'store-test/' . bin2hex(random_bytes(4));
        $site = (string) get_current_blog_id();
        $key = Scripts::key($site, $scope, $source);
        self::assertStringStartsWith('s' . $site . '-store_test_', $key, 'the file is this site\'s');

        self::assertSame('signed', $scripts->load($source, $scope)->run('fn_f'));
        $folder = CacheFolders::path('scripts', $context->build);
        self::assertNotNull($folder, 'the cache folder is writable here');
        $path = $folder . '/' . $key . '.json';
        self::assertFileDoesNotExist($folder . '/' . $key . '.php', 'no PHP is written');
        $file = (string) file_get_contents($path);
        self::assertMatchesRegularExpression('/\n\/\/ signed [0-9a-f]{32}\n$/', $file);
        self::assertStringStartsWith('{"manifest":', $file, 'plain data');
        self::assertIsArray($store->load($key));

        // Signed for another key: moved to this one, it is refused as an edited file is.
        $other = Scripts::key($site, $scope, "fn g() { return 1 }\n");
        file_put_contents($folder . '/' . $other . '.json', $file);
        self::assertNull($store->load($other));
        self::assertFileDoesNotExist($folder . '/' . $other . '.json');

        // Edited after signing: the signature no longer matches, and the file goes.
        file_put_contents($path, str_replace('signed"', 'edited"', $file));
        self::assertNull($store->load($key));
        self::assertFileDoesNotExist($path);

        // Planted: a program with no signature.
        file_put_contents($path, '{"manifest":[],"functions":{}}');
        self::assertNull($store->load($key));
        self::assertFileDoesNotExist($path);

        // Signed, but not a program the Compiler makes: the Engine refuses it, and the source is prepared again.
        $refusedScope = $scope . '-refused';
        $store->put(Scripts::key($site, $refusedScope, $source), ['manifest' => [], 'functions' => ['fn_f' => ['label' => 'f', 'line' => 1, 'params' => [], 'locals' => [], 'captured' => [], 'body' => [['system', 1, null, 'id']]]]]);
        self::assertSame('signed', $scripts->load($source, $refusedScope)->run('fn_f'));
    }
}
