<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Platform;

use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Platform\Scripting\CompiledScriptStore;
use OrillaCartExtensions\Platform\Scripting\PreparedFolder;
use OrillaCartExtensions\Scripting\Application\Scripts;
use PHPUnit\Framework\TestCase;

/**
 * The prepared-program store without a cache folder (no WordPress here): what it keeps is signed, and what it reads
 * back has to carry this site's signature of that key and build. The cache files themselves are tried in the
 * integration suite (CompiledScriptStoreTest there).
 */
final class CompiledScriptStoreTest extends TestCase
{
    private const string JSON = '{"manifest":[],"functions":{}}';

    public function testSignsWhatItKeepsAndReadsOnlyItsOwnSignatureBack(): void
    {
        $store = self::store('secret-a');

        $signed = $store->signed('s1-unit-k', self::JSON);
        self::assertStringStartsWith(self::JSON . "\n// signed ", $signed);
        self::assertSame(self::JSON, $store->unsigned('s1-unit-k', $signed));
        self::assertNull($store->unsigned('s1-unit-k', self::JSON), 'no signature');
        self::assertNull($store->unsigned('s1-unit-k', str_replace('functions', 'fun_tions', $signed)), 'the data changed after signing');
        self::assertNull(self::store('secret-b')->unsigned('s1-unit-k', $signed), 'another site\'s signature');
    }

    public function testASignedFileMovedToAnotherKeyOrBuildIsRefused(): void
    {
        $signed = self::store('secret-a')->signed('s1-unit-k', self::JSON);

        self::assertNull(self::store('secret-a')->unsigned('s1-unit-other', $signed), 'another key');
        self::assertNull(self::store('secret-a', '0.0.1')->unsigned('s1-unit-k', $signed), 'another build');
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

        return new CompiledScriptStore($plugin, new PreparedFolder($plugin), $secret);
    }
}
