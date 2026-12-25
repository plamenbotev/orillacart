<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Twig;

use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\Twig\TwigFactory;
use OrillaCart\Platform\Twig\TwigRenderer;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;
use Twig\Loader\FilesystemLoader;

final class TwigFactoryTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/orillacart-twig-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/plugin/templates', 0o777, true);
        mkdir($this->dir . '/theme/orillacart', 0o777, true);
        file_put_contents($this->dir . '/plugin/orillacart.php', '');
        file_put_contents($this->dir . '/plugin/templates/product.twig', 'plugin: {{ name }}');
        file_put_contents($this->dir . '/plugin/templates/cart.twig', 'cart: {{ name }}');
        file_put_contents($this->dir . '/theme/orillacart/product.twig', 'theme: {{ name }}');
    }

    protected function tearDown(): void
    {
        foreach (['plugin/templates/product.twig', 'plugin/templates/cart.twig', 'plugin/templates/words.twig', 'plugin/orillacart.php', 'theme/orillacart/product.twig'] as $file) {
            @unlink($this->dir . '/' . $file);
        }
        foreach (['plugin/templates', 'plugin', 'theme/orillacart', 'theme', ''] as $folder) {
            rmdir($this->dir . '/' . $folder);
        }
    }

    public function testWithoutWordPressOnlyThePluginTemplatesAreSearched(): void
    {
        $factory = new TwigFactory(new PluginContext($this->dir . '/plugin/orillacart.php', '1.0.0'));

        self::assertSame([$this->dir . '/plugin/templates'], $factory->templatePaths());
        self::assertSame('plugin: Mug', $factory->create()->render('product.twig', ['name' => 'Mug']));
    }

    public function testThemeTemplatesWinAndOutputIsEscaped(): void
    {
        $renderer = new TwigRenderer(new Environment(
            new FilesystemLoader([$this->dir . '/theme/orillacart', $this->dir . '/plugin/templates']),
            ['autoescape' => 'html', 'strict_variables' => true],
        ));

        self::assertSame('theme: &lt;script&gt;', $renderer->render('product.twig', ['name' => '<script>']));
        self::assertSame('cart: Mug', $renderer->render('cart.twig', ['name' => 'Mug']));
    }

    public function testALiveSiteLogsWhatATemplateWasNotGivenAndRendersItAnyway(): void
    {
        $loader = new ArrayLoader(['note.twig' => 'Hi {{ name }}{{ note.text }}!']);
        $logger = new MemoryLogger();

        $live = new TwigRenderer(new Environment($loader, ['strict_variables' => true]), logger: $logger);
        self::assertSame('Hi Ada!', $live->render('note.twig', ['name' => 'Ada']));
        self::assertSame('Hi Ada!', $live->render('note.twig', ['name' => 'Ada']), 'strict again for the next one');
        self::assertCount(2, $logger->records);
        $message = $logger->records[0]['context']['message'] ?? null;
        self::assertIsString($message);
        self::assertStringContainsString('Variable "note" does not exist', $message);

        $this->expectException(RuntimeError::class);
        new TwigRenderer(new Environment($loader, ['strict_variables' => true, 'debug' => true]))->render('note.twig', ['name' => 'Ada']);
    }

    public function testNoWordAPersonWroteReadsAsAShortcodeInAPage(): void
    {
        file_put_contents($this->dir . '/plugin/templates/words.twig', <<<'TWIG'
            {% macro bold(text) %}<b>{{ text }}</b>{% endmacro %}{% import _self as m %}
            <input value="{{ q }}"><p title="{{ q|e('html_attr') }}">{{ q }}{{ m.bold(q) }}{{ q|e|raw }}{{ q ? q : 'x' }}{{ 'Of %s'|e|format(q|e)|raw }}</p>{{ 7 }}{{ list|json_encode }}
            TWIG);
        $html = new TwigFactory(new PluginContext($this->dir . '/plugin/orillacart.php', '1.0.0'))->create()->render('words.twig', ['q' => '[x a=<1>]', 'list' => ['[y]']]);

        self::assertStringNotContainsString('[', $html);
        self::assertStringContainsString('<input value="&#91;x a=&lt;1&gt;]">', $html);
        self::assertStringContainsString('<b>&#91;x a=&lt;1&gt;]</b>', $html, 'a macro\'s HTML is escaped once');
        self::assertStringContainsString('7&#91;&quot;&#91;y]&quot;]', $html);
    }
}
