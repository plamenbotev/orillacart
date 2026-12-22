<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Platform\Companion\Companions;
use OrillaCart\Platform\Kernel;
use OrillaCart\Scripting\Application\Scripts;
use PHPUnit\Framework\TestCase;

/**
 * Every fenced example in docs/extension-scripts-guide.md and in the book's chapters (docs/book) compiles against
 * the site's host functions. An example without its own `extension` block gets one that grants every permission,
 * so the check is on the code shown. A chapter marks an example its later ones build on, and those are checked
 * with it.
 */
final class ScriptGuideTest extends TestCase
{
    private const string HEADER = "extension \"guide\" {\n  needs: { orders: [read, write], products: [read, write], customers: [read, create], http: [\"api.payfast.example\", \"api.rates.example\", \"mail.example\"], templates: override }\n}\n";

    public function testEveryExampleCompiles(): void
    {
        $docs = \dirname(__DIR__, 5) . '/docs';
        $examples = [];
        foreach (['extension-scripts-guide.md', ...array_map(static fn(string $chapter): string => substr($chapter, \strlen($docs) + 1), [...self::found($docs . '/book/*.md'), ...self::found($docs . '/book/*/*.md')])] as $file) {
            // Every fence, in order, so a block in another language (```twig, ```html) is paired with its own closing fence and left out.
            // An example under the comment "<!-- the examples below use this -->" goes before each later one of its chapter.
            preg_match_all('/^(<!-- the examples below use this -->\n)?```(\w*)\n(.*?)^```$/ms', (string) file_get_contents($docs . '/' . $file), $fences, \PREG_SET_ORDER);
            $shared = '';
            foreach (array_values(array_filter($fences, static fn(array $fence): bool => $fence[2] === '')) as $index => $fence) {
                $examples[\sprintf('%s, example %d', $file, $index + 1)] = $shared . $fence[3];
                $shared .= $fence[1] === '' ? '' : $fence[3];
            }
        }
        self::assertArrayHasKey('book/learn/01-your-first-extension.md, example 1', $examples);

        foreach (['DB_NAME' => 'guide', 'DB_USER' => 'guide', 'DB_PASSWORD' => '', 'DB_HOST' => 'localhost'] as $constant => $value) {
            \defined($constant) || \define($constant, $value);
        }
        if (!class_exists(\wpdb::class, false)) {
            require \dirname(__DIR__, 5) . '/tests/Fixtures/Database/wpdb.php';
        }
        $GLOBALS['wpdb'] = new \wpdb('guide', '', 'guide', 'localhost');
        $builder = Kernel::buildContainer(\dirname(__DIR__, 5), Companions::inSource(\dirname(__DIR__, 5)));
        $builder->getDefinition(Scripts::class)->setPublic(true);
        $builder->compile();
        $builder->set(\OrillaCart\Platform\PluginContext::class, new \OrillaCart\Platform\PluginContext(\dirname(__DIR__, 5) . '/orillacart.php', 'guide'));
        $scripts = $builder->get(Scripts::class);
        self::assertInstanceOf(Scripts::class, $scripts);

        $compiled = 0;
        foreach ($examples as $where => $example) {
            $source = (str_contains($example, 'extension "') ? '' : self::HEADER) . $example;
            $result = $scripts->compile($source, 'guide/' . $compiled);
            $first = strtok(trim($example), "\n");
            self::assertSame([], array_map(strval(...), $result->findings), \sprintf('%s ("%s") compiles', $where, $first));
            ++$compiled;
        }
        self::assertGreaterThan(15, $compiled);
    }

    /**
     * @return list<string>
     */
    private static function found(string $pattern): array
    {
        $files = glob($pattern);

        return $files === false ? [] : $files;
    }
}
