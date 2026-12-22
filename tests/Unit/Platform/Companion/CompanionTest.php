<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Companion;

use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\Companion\CompanionRefused;
use OrillaCart\Platform\Companion\Refusal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CompanionTest extends TestCase
{
    public const string EXAMPLE = __DIR__ . '/../../../Fixtures/Companions/example/orillacart-example.php';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/orillacart-companion-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir . '/plugin.php', "<?php\n/**\n * Plugin Name: A companion\n * Version: 2.0.3\n */\n");
    }

    protected function tearDown(): void
    {
        $files = glob($this->dir . '/*');
        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testTheManifestSaysWhatTheCompanionIs(): void
    {
        $companion = Companion::of(self::EXAMPLE);

        self::assertNotNull($companion);
        self::assertSame(['example', '2.0.0-dev', '2.0', 'CompanionExample\ExampleModule', 'CompanionExample\Migrations', 'orillacart-example'], [$companion->name, $companion->version, $companion->core, $companion->module, $companion->migrations, $companion->textDomain]);
        self::assertSame('2.0.0-dev+20261222000000', $companion->build, 'its version and its newest migration, as the core\'s build');
        self::assertSame($companion->dir . '/src/Notes/Domain/ExampleNote.php', $companion->classFile('CompanionExample\Notes\Domain\ExampleNote'));
        self::assertNull($companion->classFile('OrillaCart\Platform\Kernel'), 'only its own namespaces');
    }

    public function testAPluginWithoutAManifestIsNoCompanion(): void
    {
        self::assertNull(Companion::of($this->dir . '/plugin.php'));
    }

    public function testItRunsOnTheMinorSeriesItWasBuiltFor(): void
    {
        $companion = Companion::of(self::EXAMPLE);
        self::assertNotNull($companion);

        foreach (['2.0', '2.0.0', '2.0.7', '2.0.0-dev', '2.0-beta'] as $core) {
            self::assertTrue($companion->runsOn($core), $core);
        }
        foreach (['2.1.0', '3.0.0', '1.0.0', '2.00.1', '12.0.0', 'dev'] as $core) {
            self::assertFalse($companion->runsOn($core), $core);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function manifestsRefused(): iterable
    {
        yield 'not a list' => ["'example'"];
        yield 'a key the core does not read' => ["['name' => 'a', 'module' => 'A\\\\M', 'core' => '2.0', 'autoload' => ['A\\\\' => 'src/'], 'bootstrap' => 'x.php']"];
        yield 'a name that is not a plain word' => ["['name' => '../a', 'module' => 'A\\\\M', 'core' => '2.0', 'autoload' => ['A\\\\' => 'src/']]"];
        yield 'no series of the core' => ["['name' => 'a', 'module' => 'A\\\\M', 'core' => '>=2', 'autoload' => ['A\\\\' => 'src/']]"];
        yield 'a folder outside the companion' => ["['name' => 'a', 'module' => 'A\\\\M', 'core' => '2.0', 'autoload' => ['A\\\\' => '../other/']]"];
        yield 'a folder from the root' => ["['name' => 'a', 'module' => 'A\\\\M', 'core' => '2.0', 'autoload' => ['A\\\\' => '/var/www/']]"];
        yield 'a namespace without its separator' => ["['name' => 'a', 'module' => 'A\\\\M', 'core' => '2.0', 'autoload' => ['A' => 'src/']]"];
        yield 'the core\'s namespace' => ["['name' => 'a', 'module' => 'OrillaCart\\\\M', 'core' => '2.0', 'autoload' => ['A\\\\' => 'src/']]"];
        yield 'the core\'s migrations' => ["['name' => 'a', 'module' => 'A\\\\M', 'core' => '2.0', 'autoload' => ['A\\\\' => 'src/'], 'migrations' => 'OrillaCart\\\\Migrations']"];
        yield 'a text domain of another plugin' => ["['name' => 'a', 'module' => 'A\\\\M', 'core' => '2.0', 'autoload' => ['A\\\\' => 'src/'], 'textDomain' => 'woocommerce']"];
    }

    #[DataProvider('manifestsRefused')]
    public function testAManifestThatSaysWhatTheCoreDoesNotReadIsRefused(string $values): void
    {
        file_put_contents($this->dir . '/' . Companion::MANIFEST, "<?php\nreturn {$values};\n");

        try {
            Companion::of($this->dir . '/plugin.php');
            self::fail('refused');
        } catch (CompanionRefused $refused) {
            self::assertSame(Refusal::Unreadable, $refused->refusal);
        }
    }

    public function testAPluginWithoutAVersionIsRefused(): void
    {
        file_put_contents($this->dir . '/plugin.php', "<?php\n/**\n * Plugin Name: A companion\n */\n");
        file_put_contents($this->dir . '/' . Companion::MANIFEST, "<?php\nreturn ['name' => 'a', 'module' => 'A\\\\M', 'core' => '2.0', 'autoload' => ['A\\\\' => 'src/']];\n");

        $this->expectException(CompanionRefused::class);
        Companion::of($this->dir . '/plugin.php');
    }
}
