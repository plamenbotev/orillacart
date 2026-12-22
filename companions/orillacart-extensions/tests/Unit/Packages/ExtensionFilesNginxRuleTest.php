<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCartExtensions\Packages\Infrastructure\WordPress\UploadedAssetFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The nginx rule Site Health shows (PLAN 966) serves exactly what the shop writes: an asset's name may have
 * folders (`assets/js/app.js`), so its published file does too (PLAN 971); nothing else is served.
 */
final class ExtensionFilesNginxRuleTest extends TestCase
{
    private const string FOLDER = '/wp-content/uploads/orillacart/extensions';

    /** @return iterable<string, array{string, bool}> */
    public static function paths(): iterable
    {
        yield 'a stylesheet' => ['/shop/tabs-0123456789ab.css', true];
        yield 'a script in a folder' => ['/shop/js/app-0123456789ab.js', true];
        yield 'a minified one, two folders down' => ['/shop/js/vendor/lib.min-0123456789ab.js', true];
        yield 'an svg in a folder' => ['/shop/icons/cart-0123456789ab.svg', true];
        yield 'php' => ['/shop/x.php', false];
        yield 'php in a folder' => ['/shop/js/app-0123456789ab.js.php', false];
        yield 'a text file' => ['/shop/notes.txt', false];
        yield 'no hash' => ['/shop/js/app.js', false];
        yield 'up a folder' => ['/shop/../x-0123456789ab.js', false];
        // PCRE's $ matches before a last newline too; nginx decodes %0A into the path (PLAN 981).
        yield 'a newline after the name' => ["/shop/tabs-0123456789ab.css\n", false];
        yield 'a newline after an svg' => ["/shop/icons/cart-0123456789ab.svg\n", false];
    }

    #[DataProvider('paths')]
    public function testOnlyTheFilesTheShopWritesAreServed(string $path, bool $served): void
    {
        preg_match_all('/location ~ "([^"]+)"/', UploadedAssetFiles::nginxRule(self::FOLDER), $patterns);
        self::assertCount(2, $patterns[1]);
        $matched = array_filter($patterns[1], static fn(string $pattern): bool => preg_match('~' . $pattern . '~', self::FOLDER . $path) === 1);
        self::assertSame($served, $matched !== [], $path);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function names(): iterable
    {
        yield 'a stylesheet' => ['tabs-0123456789ab.css', true];
        yield 'a minified script' => ['lib.min-0123456789ab.js', true];
        yield 'php' => ['x.php', false];
        yield 'a newline after the name (PLAN 981)' => ["tabs-0123456789ab.css\n", false];
    }

    /** The .htaccess serves the same files to Apache, by their names. */
    #[DataProvider('names')]
    public function testApacheServesOnlyTheFilesTheShopWrites(string $name, bool $served): void
    {
        self::assertSame(1, preg_match('/<FilesMatch "(\^[^"]+)">/', UploadedAssetFiles::HTACCESS, $pattern));
        self::assertSame($served, preg_match('~' . $pattern[1] . '~', $name) === 1, $name);
    }

    /**
     * A file taken down (its extension switched off) is not kept in use from a cache: each use asks the server
     * again, which answers 304 while it is there and 404 once it is gone (PLAN 980).
     */
    public function testTheFilesAreAskedForAgainOnEachUse(): void
    {
        self::assertStringContainsString('Header set Cache-Control "no-cache"', UploadedAssetFiles::HTACCESS);
        self::assertSame(2, substr_count(UploadedAssetFiles::nginxRule(self::FOLDER), 'add_header Cache-Control "no-cache" always;'));
    }
}
