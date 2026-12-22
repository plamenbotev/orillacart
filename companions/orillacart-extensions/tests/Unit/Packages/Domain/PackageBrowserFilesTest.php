<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages\Domain;

use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use PHPUnit\Framework\TestCase;

/** A package's paths are lowercase; every file a browser could get as HTML is a browser file, and a template is an .html file under templates/. */
final class PackageBrowserFilesTest extends TestCase
{
    public function testAPathIsLowercase(): void
    {
        foreach (['Evil.HTML', 'templates/Box.html', 'Main.ocs', 'README.md', "main.ocs\n"] as $wrong) {
            try {
                Package::checkPath($wrong);
                self::fail($wrong);
            } catch (PackageRuleViolation $e) {
                self::assertSame('orillacart_invalid_extension_file', $e->errorCode, $wrong);
            }
        }
        Package::checkPath('templates/notes.md');
        Package::checkPath('readme.md');
        $this->addToAssertionCount(2);
    }

    public function testEveryFileUnderTemplatesAssetsAndPatternsIsABrowserFile(): void
    {
        $at = new \DateTimeImmutable('2026-11-10');
        $package = new Package('trade', 'Trade', $at);
        $package->write('main.ocs', 'extension "trade" {}', $at);
        $package->write('readme.md', '# Trade', $at);
        $package->write('templates/evil.md', '<script>1</script>', $at);
        $package->write('templates/box.html', '<p>1</p>', $at);
        $package->write('assets/notes.md', '<script>1</script>', $at);

        self::assertSame(['assets/notes.md', 'templates/box.html', 'templates/evil.md'], $package->browserFiles(), 'by path');
    }

    public function testATemplateIsAnHtmlFileUnderTemplates(): void
    {
        Package::checkPath('templates/box.html');
        Package::checkPath('templates/cart/totals.html');
        foreach (['box.html', 'mail/box.html', 'templates/box.html.twig', 'templates/../box.html'] as $wrong) {
            try {
                Package::checkPath($wrong);
                self::fail($wrong);
            } catch (PackageRuleViolation $e) {
                self::assertSame('orillacart_invalid_extension_file', $e->errorCode, $wrong);
            }
        }
    }
}
