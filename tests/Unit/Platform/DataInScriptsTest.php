<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Extension\Markup\PageText;
use PHPUnit\Framework\TestCase;

/**
 * Data printed in a script of the page is written by PageText::json(): with wp_json_encode() a label that holds
 * "<!--" and "<script" keeps the browser from seeing where the script ends, and the page's other scripts are gone.
 */
final class DataInScriptsTest extends TestCase
{
    public function testWhatAPageIsToldHoldsNothingAScriptElementReads(): void
    {
        $label = '<!-- <script> </script> [gallery] & "quotes"';
        $json = PageText::json([['label' => $label]]);

        self::assertDoesNotMatchRegularExpression('/[<>&]|--/', $json);
        self::assertSame([['label' => $label]], json_decode($json, true));
    }

    public function testEveryScriptIsGivenItsDataSo(): void
    {
        $root = \dirname(__DIR__, 3);
        $found = [];
        $asked = 0;
        foreach (['src', 'companions/orillacart-extensions/src'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $text = $file instanceof \SplFileInfo && $file->getExtension() === 'php' ? (string) file_get_contents($file->getPathname()) : '';
                if (str_contains($text, 'wp_add_inline_script(')) {
                    ++$asked;
                    if (str_contains($text, 'wp_json_encode(')) {
                        $found[] = substr((string) $file, \strlen($root) + 1);
                    }
                }
            }
        }

        self::assertGreaterThan(5, $asked);
        self::assertSame([], $found, 'write what a script is told with PageText::json()');
    }
}
