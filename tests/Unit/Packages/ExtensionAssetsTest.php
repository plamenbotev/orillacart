<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Packages\Application\AssetFiles;
use OrillaCart\Packages\Application\ExtensionAssets;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Infrastructure\WordPress\UploadedAssetFiles;
use OrillaCart\Platform\Twig\ExtensionAssetsExtension;
use OrillaCart\Platform\Twig\TwigTemplateWords;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/** Design 59: an extension's scripts and stylesheets, printed by asset() in its templates and served as files. */
final class ExtensionAssetsTest extends TestCase
{
    private Package $package;
    private ExtensionAssets $assets;
    /** @var list<array{string, string, string}> */
    private array $published = [];
    /** @var list<array{string, array<array-key, mixed>|null}> */
    private array $synced = [];
    /** @var list<\Closure(): list<string>> */
    private array $pruned = [];
    /** @var list<Package> installed after it */
    private array $installed = [];
    /** @var list<string> */
    private array $warnings = [];

    protected function setUp(): void
    {
        $at = new \DateTimeImmutable('2026-11-09');
        $this->package = new Package('loyalty', 'Loyalty', $at);
        $this->package->write('main.ocs', "extension \"loyalty\" { needs: { assets: serve } }\n", $at);
        $this->package->write('assets/portal.js', 'console.log(1)', $at);
        $this->package->write('assets/portal.css', '.portal{}', $at);
        $this->package->write('assets/icons/star.svg', '<svg/>', $at);
        $repository = new class ($this->package, fn(): array => $this->installed) implements PackageRepository {
            /** @param \Closure(): list<Package> $more */
            public function __construct(private readonly Package $package, private readonly \Closure $more) {}

            public function all(): array
            {
                return [$this->package, ...($this->more)()];
            }

            public function enabled(): array
            {
                return [$this->package];
            }

            public function find(string $slug): ?Package
            {
                return $slug === $this->package->slug() ? $this->package : null;
            }

            public function save(Package $package): void {}

            public function remove(Package $package): void {}
        };
        $files = new class (function (string $extension, string $name, string $content): void {
            $this->published[] = [$extension, $name, $content];
        }, function (string $extension, ?array $files): void {
            $this->synced[] = [$extension, $files];
        }, function (\Closure $extensions): void {
            $this->pruned[] = $extensions;
        }) implements AssetFiles {
            public function __construct(private readonly \Closure $record, private readonly \Closure $sync, private readonly \Closure $prune) {}

            public function url(string $extension, string $name, string $content): ?string
            {
                ($this->record)($extension, $name, $content);
                if (str_starts_with($name, 'gone')) {
                    return null;
                }

                return "https://shop.example/uploads/orillacart/extensions/{$extension}/" . preg_replace('/(\.[a-z]+)$/', '-' . substr(md5($content), 0, 6) . '$1', $name);
            }

            public function sync(string $extension, \Closure $files): array
            {
                ($this->sync)($extension, $files());

                return [];
            }

            public function prune(\Closure $extensions): array
            {
                ($this->prune)($extensions);

                return [];
            }

            public function clear(): array
            {
                return [];
            }

            public function folderUrl(string $extension): string
            {
                return "https://shop.example/uploads/orillacart/extensions/{$extension}/";
            }
        };
        $logger = new class (function (string $line): void {
            $this->warnings[] = $line;
        }) extends AbstractLogger {
            public function __construct(private readonly \Closure $record) {}

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                ($this->record)(strtr((string) $message, array_combine(array_map(static fn(string $key): string => '{' . $key . '}', array_keys($context)), array_map(static fn(mixed $value): string => \is_scalar($value) ? (string) $value : '', $context))));
            }
        };
        $this->assets = new ExtensionAssets($repository, $files, $logger);
    }

    public function testAnSvgThatDoesMoreThanDrawNeedsThePermissionForScripts(): void
    {
        $at = new \DateTimeImmutable('2026-11-09');
        $this->package->write('assets/icons/run.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.cookie)</script></svg>', $at);
        $this->package->enable(['assets'], ['assets'], $at);
        self::assertStringStartsWith('https://', $this->assets->tag('loyalty', 'icons/star.svg'));
        self::assertSame('', $this->assets->tag('loyalty', 'icons/run.svg'), 'opened in a frame it would run as the site');

        $this->package->enable(['assets', 'assets:scripts'], ['assets', 'assets:scripts'], $at);
        self::assertStringStartsWith('https://', $this->assets->tag('loyalty', 'icons/run.svg'));
    }

    public function testWhatIsServedIsThePictureAsItWasChecked(): void
    {
        $at = new \DateTimeImmutable('2026-11-09');
        $this->package->write('assets/icons/badge.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><circle r="4"/></svg>', $at);
        // A parser reads this as a comment around the script; a browser, which knows no UTF-7, reads the script (PLAN 961).
        $this->package->write('assets/icons/seven.svg', '<?xml version="1.0" encoding="UTF-7"?><svg xmlns="http://www.w3.org/2000/svg">+ADwAIQAtAC0-<script>alert(1)</script>+AC0ALQA+-</svg>', $at);
        $this->package->enable(['assets'], ['assets'], $at);

        self::assertStringStartsWith('https://', $this->assets->tag('loyalty', 'icons/badge.svg'));
        self::assertSame(['loyalty', 'icons/badge.svg', '<svg xmlns="http://www.w3.org/2000/svg"><circle r="4"/></svg>'], end($this->published), 'the handler left out of the file served');
        self::assertSame('', $this->assets->tag('loyalty', 'icons/seven.svg'), 'not UTF-8: not served');
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function svgs(): iterable
    {
        $open = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 10 10"';
        $svg = static fn(string $inside, string $attributes = ''): string => $open . $attributes . '>' . $inside . '</svg>';
        $picture = '<defs><linearGradient id="g"><stop offset="0" stop-color="#fff"/></linearGradient></defs><g fill="url(#g)"><path d="M0 0h10v10z"/><use href="#a"/><text x="1" y="2">Hi &amp; bye</text></g>';
        yield 'a picture' => [$svg($picture), $svg($picture)];
        yield 'with a declaration' => ['<?xml version="1.0" encoding="UTF-8"?>' . $svg('<circle r="4"/>'), $svg('<circle r="4"/>')];
        yield 'a script' => [$svg('<script>alert(1)</script>'), null];
        yield 'a script in capitals' => [$svg('<SCRIPT>alert(1)</SCRIPT>'), null];
        yield 'a page inside' => [$svg('<foreignObject><iframe xmlns="http://www.w3.org/1999/xhtml" src="javascript:alert(1)"/></foreignObject>'), null];
        yield 'a link' => [$svg('<a xlink:href="javascript:alert(1)"><circle r="4"/></a>'), null];
        yield 'an animation' => [$svg('<set attributeName="href" to="javascript:alert(1)"/>'), null];
        yield 'a style sheet' => [$svg('<style>@import url(https://evil.example/x.css);</style>'), null];
        // What is not known to draw is left out of what is served: the attribute, not the picture.
        yield 'an event' => [$svg('<circle r="4"/>', ' onload="alert(1)" version="1.1"'), $svg('<circle r="4"/>', ' version="1.1"')];
        yield 'a picture from elsewhere' => [$svg('<use href="https://evil.example/x.svg#a"/>'), $svg('<use/>')];
        yield 'a paint from elsewhere' => [$svg('<rect fill="url(https://evil.example/x)"/>'), $svg('<rect/>')];
        yield 'a paint behind a CSS escape' => [$svg('<rect style="fill:\\75rl(https://evil.example/x)"/>'), $svg('<rect/>')];
        // libxml decodes UTF-7 and a browser does not: "+ADw-!--" is a comment to one and text to the other, and
        // the <script> between is one to the browser only (PLAN 961).
        yield 'UTF-7' => ['<?xml version="1.0" encoding="UTF-7"?><svg xmlns="http://www.w3.org/2000/svg">+ADwAIQAtAC0-<script>alert(1)</script>+AC0ALQA+-</svg>', null];
        yield 'another encoding' => ['<?xml version="1.0" encoding="ISO-8859-1"?>' . $svg('<circle r="4"/>'), null];
        yield 'not UTF-8' => [$svg('<text>caf' . "\xE9" . '</text>'), null];
        yield 'an entity' => ['<!DOCTYPE svg [<!ENTITY x "<script>alert(1)</script>">]>' . $svg('&x;'), null];
        yield 'not XML' => ['<svg><path></svg>', null];
        yield 'not an SVG' => ['<html><body/></html>', null];
        yield 'nothing' => ['', null];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('svgs')]
    public function testAPlainSvgOnlyDrawsAndIsServedAsChecked(string $svg, ?string $served): void
    {
        self::assertSame($served, \OrillaCart\Packages\Application\PlainSvg::clean($svg));
        self::assertSame($served !== null, \OrillaCart\Packages\Application\PlainSvg::is($svg));
    }

    public function testAnEnabledExtensionsFilesArePrintedAsTagsOnceAndServed(): void
    {
        $this->package->enable(['assets', 'assets:scripts'], ['assets', 'assets:scripts'], new \DateTimeImmutable('2026-11-09'));

        $script = $this->assets->tag('loyalty', 'portal.js');
        self::assertMatchesRegularExpression('#^<script src="https://shop.example/uploads/orillacart/extensions/loyalty/portal-[0-9a-f]{6}\.js" defer></script>$#', $script);
        self::assertSame('<link rel="stylesheet" href="https://shop.example/uploads/orillacart/extensions/loyalty/portal-' . substr(md5('.portal{}'), 0, 6) . '.css">', $this->assets->tag('loyalty', 'portal.css'));
        self::assertSame('', $this->assets->tag('loyalty', 'portal.js'), 'printed once per page');
        self::assertStringStartsWith('https://shop.example/uploads/orillacart/extensions/loyalty/icons/star-', $this->assets->tag('loyalty', 'icons/star.svg'), 'an SVG is its URL, as often as asked');
        self::assertStringStartsWith('https://', $this->assets->tag('loyalty', 'icons/star.svg'));
        self::assertSame([['loyalty', 'portal.js', 'console.log(1)'], ['loyalty', 'portal.css', '.portal{}'], ['loyalty', 'icons/star.svg', '<svg/>'], ['loyalty', 'icons/star.svg', '<svg/>']], $this->published, 'looked up as served');

        $this->assets->reset();
        self::assertStringStartsWith('<script', $this->assets->tag('loyalty', 'portal.js'), 'a new page prints it again');

        self::assertSame('', $this->assets->tag('loyalty', 'missing.js'));
        self::assertSame('', $this->assets->tag('nobody', 'portal.js'));
        self::assertSame(['The extension "loyalty" has no file assets/missing.js: nothing is served for it.', 'The extension "nobody" is not enabled: its asset portal.js is not served.'], $this->warnings);
    }

    /** PLAN 998: which extensions the shop has is asked when the folders are pruned, not before the others are published. */
    public function testPruningAsksWhichExtensionsThereAreWhenItPrunes(): void
    {
        $this->assets->publishAll();
        self::assertCount(1, $this->pruned);
        // Installed meanwhile by another request: kept.
        $this->installed[] = new Package('late', 'Late', new \DateTimeImmutable('2026-11-09'));
        self::assertSame(['loyalty', 'late'], ($this->pruned[0])());
    }

    /** PLAN 978: a page only reads; a file that is not on the web is not printed, and the log says where to look. */
    public function testAFileNotOnTheWebIsNotPrinted(): void
    {
        $this->package->write('assets/gone.css', '.gone{}', new \DateTimeImmutable('2026-11-09'));
        $this->package->enable(['assets'], ['assets'], new \DateTimeImmutable('2026-11-09'));

        self::assertSame('', $this->assets->tag('loyalty', 'gone.css'));
        self::assertSame(['The extension "loyalty" serves gone.css, but the file is not on the web: Tools → Site Health ("Extension files on the web") says why.'], $this->warnings);
    }

    /** PLAN 978: what an extension serves is written when it is published, as a page would look it up. */
    public function testPublishingWritesWhatTheExtensionServesAndNothingElse(): void
    {
        $at = new \DateTimeImmutable('2026-11-09');
        $this->package->write('assets/icons/badge.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><circle r="4"/></svg>', $at);
        $this->package->write('assets/icons/run.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', $at);
        $this->package->write('assets/notes.md', '<script>1</script>', $at);

        $this->assets->publish('loyalty');
        $this->package->enable(['assets'], ['assets'], $at);
        $this->assets->publish('loyalty');
        $this->package->enable(['assets', 'assets:scripts'], ['assets', 'assets:scripts'], $at);
        $this->assets->publish('loyalty');
        $this->package->disable($at);
        $this->assets->publish('loyalty');
        $this->assets->publish('nobody');

        self::assertSame([
            ['loyalty', []],
            // No script without assets: scripts, an SVG as it was checked, one that does more than draw left out.
            ['loyalty', ['icons/badge.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><circle r="4"/></svg>', 'icons/star.svg' => '<svg/>', 'portal.css' => '.portal{}']],
            ['loyalty', ['icons/badge.svg' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><circle r="4"/></svg>', 'icons/run.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'icons/star.svg' => '<svg/>', 'portal.css' => '.portal{}', 'portal.js' => 'console.log(1)']],
            ['loyalty', []],
            ['nobody', []],
        ], $this->synced);
    }

    /** Design 73: a script runs in the browser of whoever opens the page, so it is asked for by name. */
    public function testScriptsAreServedOnlyWithAssetsScripts(): void
    {
        $this->package->enable(['assets'], ['assets'], new \DateTimeImmutable('2026-11-09'));

        self::assertSame('', $this->assets->tag('loyalty', 'portal.js'));
        self::assertStringStartsWith('<link rel="stylesheet"', $this->assets->tag('loyalty', 'portal.css'), 'stylesheets and SVG come with assets: serve');
        self::assertSame(['The extension "loyalty" was not granted "assets: scripts": its script portal.js is not served.'], $this->warnings);
    }

    public function testNothingIsServedWithoutTheGrantOrBeforeEnabling(): void
    {
        self::assertSame('', $this->assets->tag('loyalty', 'portal.js'), 'a draft');
        $this->package->enable([], ['templates'], new \DateTimeImmutable('2026-11-09'));
        self::assertSame('', $this->assets->tag('loyalty', 'portal.js'));
        self::assertSame([], $this->published);
        self::assertStringContainsString('was not granted "assets"', $this->warnings[1]);
    }

    public function testTheFilesATemplateNamesAreReadForTheCheck(): void
    {
        $twig = new Environment(new ArrayLoader());
        $twig->addExtension(new ExtensionAssetsExtension($this->assets));
        $words = new TwigTemplateWords($twig);

        self::assertSame([['name' => 'portal.js', 'line' => 1], ['name' => 'icons/star.svg', 'line' => 2]], $words->assets('x.html.twig', "{{ asset('portal.js') }}\n<img src=\"{{ asset('icons/star.svg') }}\">{{ asset(name) }}"));
        self::assertSame([], $words->assets('x.html.twig', '{{ asset( }}'), 'one that does not compile has none');
    }

    public function testAFileIsNamedUnderAssetsWithAKindTheBrowserTakes(): void
    {
        foreach (['assets/portal.js', 'assets/css/site.css', 'assets/icons/a-b_c.svg', 'assets/x.min.css', 'assets/lib/jquery-3.7.1.min.js'] as $fine) {
            Package::checkPath($fine);
        }
        foreach (['portal.js', 'templates/x.js', 'assets/x.php', 'assets/x.png', 'assets/../x.js', 'assets/x.php.js', 'assets/x.phtml.min.css', 'assets/a.PHP.js', 'assets/x.pht.js', 'assets/x.foo.js', 'assets/Portal.js', 'assets/portal.JS', "assets/portal.js\n"] as $wrong) {
            try {
                Package::checkPath($wrong);
                self::fail($wrong);
            } catch (\OrillaCart\Packages\Domain\PackageRuleViolation $e) {
                self::assertSame('orillacart_invalid_extension_file', $e->errorCode, $wrong);
            }
        }
    }

    public function testAssetSkipsANameThatIsNotAnAssetsEvenWhenTheFileExists(): void
    {
        $this->package->write('assets/notes.md', '<script>1</script>', new \DateTimeImmutable('2026-11-09'));
        $this->package->enable(['assets'], ['assets'], new \DateTimeImmutable('2026-11-09'));

        self::assertSame('', $this->assets->tag('loyalty', 'notes.md'));
        self::assertSame([], $this->published);
        self::assertStringContainsString('no other dot in its name', $this->warnings[0]);
    }

    public function testTheAssetsFolderServesOnlyItsAssetsWithNoHandler(): void
    {
        $folder = sys_get_temp_dir() . '/orillacart-assets-' . bin2hex(random_bytes(4));
        mkdir($folder);
        try {
            UploadedAssetFiles::guard($folder);
            $rules = (string) file_get_contents($folder . '/.htaccess');
            self::assertStringContainsString('Require all denied', $rules);
            self::assertStringContainsString('Require all granted', $rules);
            self::assertStringContainsString('SetHandler none', $rules);
            self::assertStringContainsString('php_flag engine off', $rules);

            file_put_contents($folder . '/.htaccess', 'Options +ExecCGI');
            UploadedAssetFiles::guard($folder);
            self::assertSame(UploadedAssetFiles::HTACCESS, file_get_contents($folder . '/.htaccess'), 'a changed one is written again');
        } finally {
            @unlink($folder . '/.htaccess');
            @rmdir($folder);
        }
    }
}
