<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Platform\Companion\Companions;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\Twig\TemplateBudgetExtension;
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
            require \dirname(__DIR__, 5) . '/tests/Fixtures/Database/wpdb.php';
        }
        $GLOBALS['wpdb'] = new \wpdb('docs', '', 'docs', 'localhost');
        $builder = Kernel::buildContainer(\dirname(__DIR__, 5), Companions::inSource(\dirname(__DIR__, 5)));
        $builder->getDefinition(ScriptDocumentation::class)->setPublic(true);
        $builder->getDefinition(ScriptReference::class)->setPublic(true);
        $builder->compile();
        $builder->set(\OrillaCart\Platform\PluginContext::class, new \OrillaCart\Platform\PluginContext(\dirname(__DIR__, 5) . '/orillacart.php', 'docs'));
        $docs = $builder->get(ScriptDocumentation::class);
        self::assertInstanceOf(ScriptDocumentation::class, $docs);

        self::assertSame($docs->markdown(), file_get_contents(\dirname(__DIR__, 5) . '/docs/extension-scripts.md'), 'Run bin/script-docs and commit docs/extension-scripts.md.');

        // The language is frozen: what a script can use is kept a line each, and changes only by adding.
        $reference = $builder->get(ScriptReference::class);
        self::assertInstanceOf(ScriptReference::class, $reference);
        self::assertSame(LanguageSurface::text($reference->reference()), file_get_contents(LanguageSurface::FILE), 'Run bin/script-docs and commit tests/Fixtures/Scripting/language.txt.');
        self::assertSame(Language::VERSION, LanguageSurface::kept()[0]);
        // Against version 1 as it was frozen, a file nothing rewrites: language.txt alone follows whatever the code does.
        $first = LanguageSurface::kept(LanguageSurface::FIRST)[1];
        self::assertNotSame([], $first, 'tests/Fixtures/Scripting/language-1.txt is the language as version 1 froze it.');
        self::assertSame([], LanguageSurface::changes($first, LanguageSurface::lines($reference->reference()))['breaking'], 'A script written for version 1 would break.');
        // The limits the reference gives out are the ones the templates' budget holds to.
        $limits = $reference->reference()['limits'];
        self::assertIsArray($limits);
        foreach (['template_seconds' => (int) TemplateBudgetExtension::SECONDS, 'template_text_bytes' => TemplateBudgetExtension::TEXT, 'template_loop_turns' => TemplateBudgetExtension::TURNS] as $limit => $held) {
            self::assertSame($held, $limits[$limit] ?? null, $limit);
        }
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
