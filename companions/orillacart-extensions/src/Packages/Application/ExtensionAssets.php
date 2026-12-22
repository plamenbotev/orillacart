<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Domain\PackageState;
use OrillaCart\Packages\Domain\PackageStates;
use OrillaCart\Shared\View\PlainSvg;
use Psr\Log\LoggerInterface;

/**
 * `{{ asset('portal.js') }}` in an extension's template (design 59): the file under assets/ in the package, served
 * by the web server, printed as a script tag (deferred), a stylesheet link, or the URL of an SVG. Printed once per
 * page however many templates ask for it. Only an enabled extension granted `assets` gets its files served, and
 * its scripts only with `assets: scripts` too (design 73); one that is not, or names a file it does not have,
 * prints nothing and the log says why.
 */
final class ExtensionAssets
{
    public const string FOLDER = 'assets/';
    public const string PERMISSION = 'assets';
    /** A script runs in the browser of whoever opens the page, the manager included: asked for by name (design 73). */
    public const string SCRIPTS = 'assets:scripts';

    /** @var array<string, true> what this request printed already, by extension and file */
    private array $printed = [];

    public function __construct(private readonly PackageRepository $packages, private readonly AssetFiles $files, private readonly LoggerInterface $logger, private readonly ?PackageStates $states = null) {}

    /** The tag, or the URL for an SVG; '' when the file cannot be served. */
    public function tag(string $extension, string $name): string
    {
        $once = !str_ends_with($name, '.svg');
        if ($once && isset($this->printed[$extension . '/' . $name])) {
            return '';
        }
        $url = $this->url($extension, $name);
        if ($url === null) {
            return '';
        }
        $escaped = htmlspecialchars($url, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        if (!$once) {
            return $escaped;
        }
        $this->printed[$extension . '/' . $name] = true;

        return str_ends_with($name, '.css')
            ? \sprintf('<link rel="stylesheet" href="%s">', $escaped)
            : \sprintf('<script src="%s" defer></script>', $escaped);
    }

    /** The URL the file is served at; null when it cannot be. Reads only: what is served was written when the extension was enabled. */
    public function url(string $extension, string $name): ?string
    {
        $name = ltrim($name, '/');
        $package = $this->packages->find($extension);
        if ($package === null || $package->state() !== PackageState::Enabled) {
            $this->logger->warning('The extension "{extension}" is not enabled: its asset {name} is not served.', ['extension' => $extension, 'name' => $name]);

            return null;
        }
        [$content, $why] = $this->servable($package, $name);
        if ($content === null) {
            $this->logger->warning($why ?? '', ['extension' => $extension, 'name' => $name]);

            return null;
        }
        $url = $this->files->url($extension, $name, $content);
        if ($url === null) {
            $this->logger->warning('The extension "{extension}" serves {name}, but the file is not on the web: Tools → Site Health ("Extension files on the web") says why.', ['extension' => $extension, 'name' => $name]);
        }

        return $url;
    }

    /**
     * Makes the extension's files on the web what it serves now: all its assets while it is enabled and granted
     * `assets` (its scripts with `assets: scripts` too), none otherwise, nor once it is gone. Called after what
     * changes that is saved: enabling, switching off, stopping, uninstalling. Under the lock, it reads the
     * extension anew from the database: changed since by another request, it leaves the folder to that request's
     * call (PLAN 978).
     *
     * @return list<string> what could not be made right, for Site Health to show
     */
    public function publish(string $extension): array
    {
        $package = $this->packages->find($extension);
        $stamp = $package?->servedStamp();

        return $this->files->sync($extension, function () use ($extension, $package, $stamp): ?array {
            if ($this->states !== null) {
                $now = $this->states->servedStamp($extension);
                if ($now === null) {
                    return [];
                }
                if ($now !== $stamp) {
                    return null;
                }
            }

            return $package === null ? [] : $this->served($package);
        });
    }

    /**
     * Every extension's files as they should be, and no folder of an extension the shop does not have: when the
     * plugin is switched on or updated (a new version may write the files otherwise), and when Site Health looks.
     *
     * @return list<string> what could not be made right
     */
    public function publishAll(): array
    {
        $left = [];
        foreach ($this->packages->all() as $package) {
            array_push($left, ...$this->publish($package->slug()));
        }
        // Which extensions the shop has is read under the lock: one installed meanwhile keeps its folder (PLAN 998).
        $installed = fn(): array => array_map(static fn(Package $package): string => $package->slug(), $this->packages->all());

        return [...$left, ...$this->files->prune($installed)];
    }

    /**
     * Takes every extension's files down: the plugin is switched off.
     *
     * @return list<string> what could not be removed
     */
    public function clear(): array
    {
        return $this->files->clear();
    }

    /** The URL the extension's files are served under, ending in a slash. */
    public function folderUrl(string $extension): string
    {
        return $this->files->folderUrl($extension);
    }

    /** Forgets what was printed: the next page starts afresh (one request renders one page; tests render several). */
    public function reset(): void
    {
        $this->printed = [];
    }

    /**
     * What the extension serves: its files under assets/ that may be.
     *
     * @return array<string, string> name under assets/ → content as served
     */
    private function served(Package $package): array
    {
        if ($package->state() !== PackageState::Enabled) {
            return [];
        }
        $files = [];
        foreach ($package->running() as $path => $content) {
            if (str_starts_with($path, self::FOLDER)) {
                [$served] = $this->servable($package, substr($path, \strlen(self::FOLDER)));
                if ($served !== null) {
                    $files[substr($path, \strlen(self::FOLDER))] = $served;
                }
            }
        }

        return $files;
    }

    /**
     * The file as it is served, or why it is not.
     *
     * @return array{string, null}|array{null, string}
     */
    private function servable(Package $package, string $name): array
    {
        if (!\in_array(self::PERMISSION, $package->granted(), true)) {
            return [null, 'The extension "{extension}" was not granted "assets": its asset {name} is not served.'];
        }
        if (str_ends_with($name, '.js') && !\in_array(self::SCRIPTS, $package->granted(), true)) {
            return [null, 'The extension "{extension}" was not granted "assets: scripts": its script {name} is not served.'];
        }
        if (preg_match(Package::ASSET, $name) !== 1) {
            return [null, 'The extension "{extension}" asked for {name}: an asset is a script, a stylesheet or an SVG with no other dot in its name; nothing is served for it.'];
        }
        $content = $package->runningFile(self::FOLDER . $name);
        if ($content === null) {
            return [null, 'The extension "{extension}" has no file assets/{name}: nothing is served for it.'];
        }
        // An SVG opened at its own address is a document of the site: one that does more than draw is a script.
        if (str_ends_with($name, '.svg') && !\in_array(self::SCRIPTS, $package->granted(), true)) {
            // What is served is the picture as it was checked, not the bytes it was checked from (PLAN 961).
            $content = PlainSvg::clean($content);
            if ($content === null) {
                return [null, 'The extension "{extension}" was not granted "assets: scripts", and its SVG {name} does more than draw (a script, a style, a link, an event) or is not UTF-8: it is not served.'];
            }
        }

        return [$content, null];
    }
}
