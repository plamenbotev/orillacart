<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Platform\Kernel;
use OrillaCart\Scripting\Application\ScriptDocumentation;
use OrillaCart\Scripting\Application\ScriptReference;
use OrillaCart\Scripting\Domain\Language;
use OrillaCart\Tests\Fixtures\Scripting\LanguageSurface;
use PHPUnit\Framework\TestCase;

final class ScriptDocsTest extends TestCase
{
    public function testTheDocumentationIsCurrent(): void
    {
        // The container holds services built on the database's settings; nothing here connects.
        foreach (['DB_NAME' => 'docs', 'DB_USER' => 'docs', 'DB_PASSWORD' => '', 'DB_HOST' => 'localhost'] as $constant => $value) {
            \defined($constant) || \define($constant, $value);
        }
        if (!class_exists(\wpdb::class, false)) {
            require \dirname(__DIR__, 3) . '/tests/Fixtures/Database/wpdb.php';
        }
        $GLOBALS['wpdb'] = new \wpdb('docs', '', 'docs', 'localhost');
        $builder = Kernel::buildContainer(\dirname(__DIR__, 3));
        $builder->getDefinition(ScriptDocumentation::class)->setPublic(true);
        $builder->getDefinition(ScriptReference::class)->setPublic(true);
        $builder->compile();
        $builder->set(\OrillaCart\Platform\PluginContext::class, new \OrillaCart\Platform\PluginContext(\dirname(__DIR__, 3) . '/orillacart.php', 'docs'));
        $docs = $builder->get(ScriptDocumentation::class);
        self::assertInstanceOf(ScriptDocumentation::class, $docs);

        self::assertSame($docs->markdown(), file_get_contents(\dirname(__DIR__, 3) . '/docs/extension-scripts.md'), 'Run bin/script-docs and commit docs/extension-scripts.md.');

        // The language is frozen: what a script can use is kept a line each, and changes only by adding.
        $reference = $builder->get(ScriptReference::class);
        self::assertInstanceOf(ScriptReference::class, $reference);
        self::assertSame(LanguageSurface::text($reference->reference()), file_get_contents(LanguageSurface::FILE), 'Run bin/script-docs and commit tests/Fixtures/Scripting/language.txt.');
        self::assertSame(Language::VERSION, LanguageSurface::kept()[0]);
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
        ]);
        self::assertSame([], $adds['breaking'], 'an optional argument, a new function, more given, a higher limit, a function no longer needed');
        self::assertCount(7, $adds['added']);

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
        ]);
        self::assertSame([
            'function shop.orders.find was "1 to 1 arguments, needs orders:read" and is "2 to 2 arguments, needs orders:read"',
            'function time.now was "0 to 0 arguments, needs nothing" and is "0 to 0 arguments, needs orders:read"',
            'declaration route handler was "given 1" and is "given 0"',
            'limit steps was "100000" and is "50000"',
            'filter upper is gone',
            'keyword until is new',
            'declaration home_card requires fn title is new',
        ], $breaks['breaking']);
    }
}
