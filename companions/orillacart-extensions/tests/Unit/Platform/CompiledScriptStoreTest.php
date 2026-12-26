<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Platform;

use OrillaCartExtensions\Packages\Infrastructure\SiteKeys;
use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Platform\Scripting\CompiledScriptStore;
use OrillaCartExtensions\Platform\Scripting\PreparedFolder;
use OrillaCartExtensions\Scripting\Application\Scripts;
use PHPUnit\Framework\TestCase;

/**
 * The prepared-program store without a cache folder (no WordPress here): what it keeps is sealed, and what it reads
 * back has to be sealed by this site for that key and build. The cache files themselves are tried in the
 * integration suite (CompiledScriptStoreTest there).
 */
final class CompiledScriptStoreTest extends TestCase
{
    private const string JSON = '{"manifest":[],"functions":{}}';

    public function testSealsWhatItKeepsAndOpensOnlyItsOwn(): void
    {
        $store = self::store('secret-a');

        $sealed = $store->sealed('s1-unit-k', self::JSON);
        self::assertStringNotContainsString('manifest', $sealed);
        self::assertNotSame($sealed, $store->sealed('s1-unit-k', self::JSON), 'no two are alike');
        self::assertSame(self::JSON, $store->opened('s1-unit-k', $sealed));
        self::assertNull($store->opened('s1-unit-k', self::JSON), 'never sealed');
        self::assertNull($store->opened('s1-unit-k', substr($sealed, 0, -1) . \chr(\ord($sealed[-1]) ^ 1)), 'changed after it was sealed');
        self::assertNull(self::store('secret-b')->opened('s1-unit-k', $sealed), 'another site\'s');
    }

    public function testASealedFileMovedToAnotherKeyOrBuildIsRefused(): void
    {
        $sealed = self::store('secret-a')->sealed('s1-unit-k', self::JSON);

        self::assertNull(self::store('secret-a')->opened('s1-unit-other', $sealed), 'another key');
        self::assertNull(self::store('secret-a', '0.0.1')->opened('s1-unit-k', $sealed), 'another build');
    }

    public function testAProgramAndItsKeyGoByTheWholeChecksumOfTheSource(): void
    {
        $checksum = Scripts::checksum("fn f() { return 1 }\n");

        self::assertSame(hash('sha256', "fn f() { return 1 }\n"), $checksum, 'all 256 bits: a collision is not within reach');
        self::assertStringEndsWith('-' . $checksum, Scripts::key('1', 'unit', "fn f() { return 1 }\n"));
    }

    public function testWithoutAFolderNothingIsKeptAndNothingIsRead(): void
    {
        $store = self::store('secret-a');
        $store->put('s1-unit-none', ['manifest' => [], 'functions' => []]);

        self::assertNull($store->load('s1-unit-none'));
    }

    /** @param string $version the plugin's, whose header says it */
    private static function store(string $secret, string $version = '0.0.0'): CompiledScriptStore
    {
        $file = tempnam(sys_get_temp_dir(), 'orillacart');
        self::assertIsString($file);
        file_put_contents($file, "<?php\n/**\n * Version: {$version}\n */\n");
        $plugin = new OwnPlugin($file);
        $plugin->build();
        unlink($file);

        return new CompiledScriptStore($plugin, new PreparedFolder($plugin), new SiteKeys($secret));
    }
}
