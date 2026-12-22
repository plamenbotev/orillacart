<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Twig;

use OrillaCart\Packages\Application\Host\RespondFunctions;
use OrillaCart\Packages\Application\PackageTemplates;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\Twig\ExtensionTemplates;
use OrillaCart\Platform\Twig\PackageTemplateLoader;
use OrillaCart\Platform\Twig\TwigFactory;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\Budget;
use OrillaCart\Scripting\Application\Dto\Grant;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Domain\ScriptError;
use OrillaCart\Shared\Http\RedirectTargets;
use OrillaCart\Shared\View\TemplateNames;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Error\LoaderError;

/**
 * An extension names only its own templates. A name it gives that climbs out of its folder (`../../storefront/…`)
 * once fell through to the shop's template of that name, which rendered the extension's data outside the sandbox
 * and printed its `html` raw: a shop manager without the right to publish HTML put a script on every product page.
 */
final class ExtensionTemplateNamesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/orillacart-names-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/plugin/templates/storefront', 0o777, true);
        file_put_contents($this->dir . '/plugin/orillacart.php', '');
        // As the shop's own templates do (promotion-progress prints its html raw): trusted, so not cleaned.
        file_put_contents($this->dir . '/plugin/templates/storefront/raw.html.twig', 'shop: {{ html|raw }}');
    }

    protected function tearDown(): void
    {
        unlink($this->dir . '/plugin/templates/storefront/raw.html.twig');
        unlink($this->dir . '/plugin/orillacart.php');
        foreach (['plugin/templates/storefront', 'plugin/templates', 'plugin', ''] as $folder) {
            rmdir($this->dir . '/' . $folder);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function climbing(): iterable
    {
        yield 'up two folders' => ['x/shop/../../storefront/raw.html.twig'];
        yield 'up through its own folder' => ['x/shop/parts/../../../storefront/raw.html.twig'];
        yield 'with backslashes' => ['x\\shop\\..\\..\\storefront\\raw.html.twig'];
        yield 'with a dot folder' => ['x/./shop/../../storefront/raw.html.twig'];
        yield 'from a leading slash' => ['/x/shop/../../storefront/raw.html.twig'];
        yield 'in the main namespace' => ['@__main__/x/shop/../../storefront/raw.html.twig'];
    }

    #[DataProvider('climbing')]
    public function testTheShopsFoldersNeverAnswerAnExtensionsName(string $name): void
    {
        $this->expectException(LoaderError::class);
        $this->twig()->render($name, ['html' => '<img src=x onerror=alert(1)>']);
    }

    public function testTheShopsOwnAndTheExtensionsOwnStillRender(): void
    {
        $twig = $this->twig();

        self::assertSame('shop: <b>ok</b>', $twig->render('storefront/raw.html.twig', ['html' => '<b>ok</b>']));
        self::assertSame('own: Ada', $twig->render(TemplateNames::of('shop', 'card.html.twig'), ['name' => 'Ada']));
        self::assertSame('own: Ada', $twig->render(TemplateNames::of('shop', '/card.html.twig'), ['name' => 'Ada']));
    }

    /** @return iterable<string, array{string}> */
    public static function notPaths(): iterable
    {
        yield 'climbing' => ['../../storefront/raw.html.twig'];
        yield 'climbing inside' => ['parts/../../x.html.twig'];
        yield 'a dot folder' => ['./card.html.twig'];
        yield 'a backslash' => ['parts\\card.html.twig'];
        yield 'a namespace' => ['@__main__/storefront/raw.html.twig'];
        yield 'capitals' => ['Card.html.twig'];
        yield 'an empty folder' => ['parts//card.html.twig'];
        yield 'not a template' => ['card.twig'];
        yield 'a line break after' => ["card.html.twig\n"];
        yield 'nothing' => [''];
    }

    #[DataProvider('notPaths')]
    public function testAPathOutOfTheExtensionsFolderIsRefusedWhereverItIsGiven(string $path): void
    {
        self::assertFalse(TemplateNames::isPath($path));
        self::assertNull(TemplateNames::parts('x/shop/' . $path));

        $context = new Context(new HostCatalog([new RespondFunctions(new class implements RedirectTargets {
            public function sameSite(string $url): ?string
            {
                return null;
            }
        })]), new Budget(), new Grant('shop'));
        try {
            $context->call('respond.html', [$path]);
            self::fail('respond.html took ' . $path);
        } catch (ScriptError $e) {
            self::assertStringContainsString('respond.html takes a template of the extension\'s own', $e->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        TemplateNames::of('shop', $path);
    }

    private function twig(): \Twig\Environment
    {
        $packages = new PackageTemplateLoader(new class implements PackageTemplates {
            public function source(string $name): ?string
            {
                return $name === 'x/shop/card.html.twig' ? 'own: {{ name }}' : null;
            }

            public function owner(string $name): ?string
            {
                return $name === 'x/shop/card.html.twig' ? 'shop' : null;
            }
        });

        return new TwigFactory(new PluginContext($this->dir . '/plugin/orillacart.php', '1.0.0'), sandboxed: [new ExtensionTemplates($packages)])->create();
    }
}
