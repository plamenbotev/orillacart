<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Platform;

use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\OwnServices;
use PHPUnit\Framework\TestCase;

/**
 * Every fenced example in the plugin's docs/extension-scripts-guide.md and in the book's chapters (docs/book) compiles against
 * the site's host functions. An example without its own `extension` block gets one that grants every permission,
 * so the check is on the code shown. A chapter marks an example its later ones build on, and those are checked
 * with it.
 */
final class ScriptGuideTest extends TestCase
{
    private const string HEADER = "extension \"guide\" {\n  needs: { cart: read, orders: [read, write], products: [read, write], customers: [read, create], prices: change, payments: take, http: [\"api.payfast.example\", \"api.rates.example\", \"mail.example\"], assets: serve }\n}\n";

    public function testEveryExampleCompiles(): void
    {
        $docs = \dirname(__DIR__, 5) . '/docs/';
        $examples = [];
        foreach ([\dirname(__DIR__, 3) . '/docs/extension-scripts-guide.md', ...self::found($docs . 'book/*.md'), ...self::found($docs . 'book/*/*.md')] as $path) {
            $file = str_starts_with($path, $docs) ? substr($path, \strlen($docs)) : basename($path);
            // Every fence, in order, so a block in another language (```twig, ```html) is paired with its own closing fence and left out.
            // An example under the comment "<!-- the examples below use this -->" goes before each later one of its chapter.
            preg_match_all('/^(<!-- the examples below use this -->\n)?```(\w*)\n(.*?)^```$/ms', (string) file_get_contents($path), $fences, \PREG_SET_ORDER);
            $shared = '';
            foreach (array_values(array_filter($fences, static fn(array $fence): bool => $fence[2] === '')) as $index => $fence) {
                $examples[\sprintf('%s, example %d', $file, $index + 1)] = $shared . $fence[3];
                $shared .= $fence[1] === '' ? '' : $fence[3];
            }
        }
        self::assertArrayHasKey('book/learn/01-your-first-extension.md, example 1', $examples);

        $scripts = OwnServices::get(Scripts::class);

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
