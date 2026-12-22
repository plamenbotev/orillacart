<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Companion;

use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\Companion\Companions;
use OrillaCart\Platform\Companion\Refusal;
use OrillaCart\Platform\PluginContext;
use PHPUnit\Framework\TestCase;

final class CompanionsTest extends TestCase
{
    public function testACompanionForTheCoresSeriesIsLoadedWithItsClasses(): void
    {
        $companions = Companions::load([self::example()], '2.0.4');

        self::assertSame(['example'], array_map(static fn(Companion $companion): string => $companion->name, $companions->loaded));
        self::assertSame([], $companions->refused);
        self::assertTrue(class_exists('CompanionExample\ExampleModule'), 'autoloaded from its folder');
        self::assertSame('example-2.0.0-dev+20261222000000', $companions->build());
        self::assertSame([self::example()->dir . '/templates'], $companions->folders(Companion::TEMPLATES_FOLDER));
        self::assertSame([self::example()->dir . '/src/Notes/Domain'], $companions->folders(Companion::ENTITY_DIRECTORIES));
        self::assertSame('example', $companions->owning(self::example()->dir . '/build/admin/companion-example.js')?->name);
        self::assertNull($companions->owning(\dirname(self::example()->dir) . '/other/file.js'));
    }

    public function testOneForAnotherSeriesIsRefusedSoItsPartsStayOff(): void
    {
        $companions = Companions::load([self::example()], '2.1.0');

        self::assertSame([], $companions->loaded);
        self::assertSame(Refusal::OtherCore, $companions->refused[0]->refusal);
        self::assertSame(['example', '2.0.0-dev', '2.0'], [$companions->refused[0]->companion, $companions->refused[0]->version, $companions->refused[0]->core]);
        self::assertSame('', $companions->build(), 'the core\'s build is its own again');
    }

    public function testTheSameCompanionFromTwoFoldersRunsOnce(): void
    {
        $other = new Companion('example', '/elsewhere/example/plugin.php', '2.0.0', 'CompanionExample\ExampleModule', '2.0');
        $companions = Companions::load([self::example(), $other], '2.0.0');

        self::assertCount(1, $companions->loaded);
        self::assertSame(Refusal::Twice, $companions->refused[0]->refusal);
    }

    public function testTheyComeInTheOrderOfTheirNamesWhateverOrderWordPressListedThem(): void
    {
        $b = new Companion('b', '/b/plugin.php', '2.0.0', 'CompanionExample\ExampleModule', '2.0');
        $a = new Companion('a', '/a/plugin.php', '2.0.0', 'CompanionExample\ExampleModule', '2.0');

        self::assertSame(['a', 'b'], array_map(static fn(Companion $companion): string => $companion->name, Companions::load([$b, $a], '2.0.0')->loaded));
    }

    public function testTheCoresBuildNamesItsCompanionsSoAddingOneIsANewBuild(): void
    {
        $core = \dirname(__DIR__, 4) . '/orillacart.php';
        $version = PluginContext::headerVersion($core) ?? '';
        $alone = new PluginContext($core, $version);
        $with = new PluginContext($core, $version, Companions::load([self::example()], $version));

        self::assertStringNotContainsString(' ', $alone->build);
        self::assertSame($alone->build . ' example-2.0.0-dev+20261222000000', $with->build);
        self::assertSame($with->build, $with->filesBuild());
    }

    private static function example(): Companion
    {
        $companion = Companion::of(CompanionTest::EXAMPLE);
        self::assertNotNull($companion);

        return $companion;
    }
}
