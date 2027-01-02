<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Assistant;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Infrastructure\Descriptions\ShownReads;
use PHPUnit\Framework\TestCase;

/**
 * A description tells the owner, and the caller, what a call is about, so what it reads of the shop is held to the
 * caller's rights by one of two owners: RouteReads (a route's own read, which the HTTP kernel holds) or ShownReads
 * (a service's answer, held to the rights its views name). This finds every description in src, and what the ones
 * in the descriptions' folder lean on, and refuses one that reaches a module's service itself: its answer would be
 * told whatever the caller may see.
 */
final class DescriptionsReadThroughTheirOwnersTest extends TestCase
{
    /**
     * The services a description reads itself, each with why no view of a person or an order can come of it. An
     * allow-list: a new one is named here, or read through ShownReads.
     */
    private const array READ_THEMSELVES = [
        'OrillaCart\Assistant\Infrastructure\SetupPlanDescription' => [
            // The shop's own setup plan, which the tool that applies it read and shows.
            'OrillaCart\Setup\Application\SetupService',
        ],
        'OrillaCart\Assistant\Infrastructure\WordPress\PageTools' => [
            // Which pages the shop uses for what: its own setup, with no one's records.
            'OrillaCart\Settings\Application\LegalSettingsService',
            'OrillaCart\Storefront\Application\ShopPagesService',
        ],
    ];

    public function testNoDescriptionReachesAModulesServiceItself(): void
    {
        $found = [];
        $reaching = [];
        foreach (self::sources() as $class => $source) {
            $found[] = $class;
            preg_match_all('/^use (OrillaCart\\\\[A-Za-z]+\\\\Application\\\\[A-Za-z\\\\]+);/m', $source, $imports);
            foreach ($imports[1] as $import) {
                $own = str_starts_with($import, 'OrillaCart\Assistant\\');
                $data = str_contains($import, '\Application\Dto\\');
                if (!$own && !$data && !\in_array($import, self::READ_THEMSELVES[$class] ?? [], true)) {
                    $reaching[] = "{$class} reads {$import}";
                }
            }
        }

        self::assertGreaterThanOrEqual(14, \count($found), 'the test finds the descriptions');
        self::assertSame([], $reaching, 'read it through ShownReads, which holds the answer to the rights its views name');
    }

    public function testTheListOfThoseThatReadThemselvesExcusesNothingThatIsGone(): void
    {
        $sources = iterator_to_array(self::sources());
        foreach (self::READ_THEMSELVES as $class => $services) {
            foreach ($services as $service) {
                self::assertStringContainsString("use {$service};", $sources[$class] ?? '', "{$class} no longer reads {$service}: take it off the list");
            }
        }
    }

    /**
     * Every class in src that describes calls, and every other class of the descriptions' folder (what they are
     * made with), but the owner of the services' reads itself.
     *
     * @return iterable<string, string> the source by the class's name
     */
    private static function sources(): iterable
    {
        $root = \dirname(__DIR__, 3) . '/src';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $class = 'OrillaCart\\' . str_replace('/', '\\', substr($file->getPathname(), \strlen($root) + 1, -4));
            $source = (string) file_get_contents($file->getPathname());
            $describes = preg_match('/\bimplements\b[^{]*\bCallDescription\b/', $source) === 1 && str_contains($source, 'use ' . CallDescription::class . ';');
            $inFolder = str_starts_with($class, 'OrillaCart\Assistant\Infrastructure\Descriptions\\');
            if (($describes || $inFolder) && $class !== ShownReads::class) {
                yield $class => $source;
            }
        }
    }
}
