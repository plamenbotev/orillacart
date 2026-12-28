<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Platform;

use OrillaCartExtensions\Scripting\Application\ScriptDocumentation;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use OrillaCartExtensions\Scripting\Domain\Language;
use OrillaCartExtensions\Tests\Fixtures\OwnServices;
use OrillaCartExtensions\Tests\Fixtures\Scripting\LanguageSurface;
use PHPUnit\Framework\TestCase;

final class ScriptDocsTest extends TestCase
{
    public function testTheDocumentationIsCurrent(): void
    {
        $docs = OwnServices::get(ScriptDocumentation::class);

        self::assertSame($docs->markdown(), file_get_contents(\dirname(__DIR__, 5) . '/docs/extension-scripts.md'), 'Run bin/script-docs and commit docs/extension-scripts.md.');

        // The language is frozen: what a script can use is kept a line each, and changes only by adding.
        $reference = OwnServices::get(ScriptReference::class);
        self::assertSame(LanguageSurface::text($reference->reference()), file_get_contents(LanguageSurface::FILE), 'Run bin/script-docs and commit tests/Fixtures/Scripting/language.txt.');
        // What it says, not how it is laid out: the scripts' formatter lays it out its own way.
        self::assertSame(json_decode(LanguageSurface::forEditors(), true), json_decode((string) file_get_contents(LanguageSurface::EDITORS), true), 'Run bin/script-docs and commit assets/admin/extensions/editor/declarations.json.');
        self::assertSame(json_decode(LanguageSurface::optionsForEditors(), true), json_decode((string) file_get_contents(LanguageSurface::OPTIONS), true), 'Run bin/script-docs and commit assets/admin/extensions/editor/options.json.');
        self::assertSame(Language::VERSION, LanguageSurface::kept()[0]);
        // Against version 1 as it was frozen, a file nothing rewrites: language.txt alone follows whatever the code does.
        $first = LanguageSurface::kept(LanguageSurface::FIRST)[1];
        self::assertNotSame([], $first, 'tests/Fixtures/Scripting/language-1.txt is the language as version 1 froze it.');
        self::assertSame([], LanguageSurface::changes($first, LanguageSurface::lines($reference->reference()))['breaking'], 'A script written for version 1 would break.');
    }

    public function testWhatBreaksAScriptIsToldFromWhatAdds(): void
    {
        $before = [
            'keyword while' => '',
            'function shop.orders.find' => '1 to 1 arguments, needs orders:read',
            'function time.now' => '0 to 0 arguments, needs nothing',
            'declaration route handler' => 'given 1',
            'declaration home_card' => 'named',
            'declaration home_card requires fn render' => '',
            'limit steps' => '100000',
            'filter upper' => '',
            'options shop.orders.search' => 'email, limit',
        ];
        $adds = LanguageSurface::changes($before, [
            'keyword while' => '',
            'function shop.orders.find' => '1 to 2 arguments, needs orders:read',
            'function time.now' => '0 to 0 arguments, needs nothing',
            'function time.later' => '0 to 1 arguments, needs nothing',
            'declaration route handler' => 'given 2',
            'declaration home_card' => 'named',
            'declaration badge' => 'named',
            'declaration badge requires fn render' => '',
            'limit steps' => '200000',
            'filter upper' => '',
            'filter shout' => '',
            'options shop.orders.search' => 'email, words, limit',
        ]);
        self::assertSame([], $adds['breaking'], 'an optional argument, a new function, more given, a higher limit, a function no longer needed, an option more');
        self::assertCount(8, $adds['added']);

        $breaks = LanguageSurface::changes($before, [
            'keyword while' => '',
            'keyword until' => '',
            'function shop.orders.find' => '2 to 2 arguments, needs orders:read',
            'function time.now' => '0 to 0 arguments, needs orders:read',
            'declaration route handler' => 'given 0',
            'declaration home_card' => 'named',
            'declaration home_card requires fn render' => '',
            'declaration home_card requires fn title' => '',
            'limit steps' => '50000',
            'options shop.orders.search' => 'email, page',
        ]);
        self::assertSame([
            'function shop.orders.find was "1 to 1 arguments, needs orders:read" and is "2 to 2 arguments, needs orders:read"',
            'function time.now was "0 to 0 arguments, needs nothing" and is "0 to 0 arguments, needs orders:read"',
            'declaration route handler was "given 1" and is "given 0"',
            'limit steps was "100000" and is "50000"',
            'filter upper is gone',
            'options shop.orders.search was "email, limit" and is "email, page"',
            'keyword until is new',
            'declaration home_card requires fn title is new',
        ], $breaks['breaking']);
    }
}
