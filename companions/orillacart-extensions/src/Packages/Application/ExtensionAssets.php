<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Markup\Markup;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Packages\Domain\PackageStates;
use OrillaCartExtensions\Scripting\Application\AgreedSites;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\ExtensionMarkup;
use Psr\Log\LoggerInterface;

/**
 * An extension's files under assets/ in the package (design 59), served by the web server for its frames (design
 * 83): their scripts, stylesheets and pictures. Nothing of them is printed into the shop's own pages. Only an
 * enabled extension granted `assets` gets its files served; a script runs only inside a frame, which has no access
 * to the site, and an SVG is served as the picture it was checked to be.
 */
final class ExtensionAssets implements AgreedSites
{
    public const string FOLDER = 'assets/';
    public const string PERMISSION = 'assets';
    public function __construct(private readonly PackageRepository $packages, private readonly AssetFiles $files, private readonly LoggerInterface $logger, private readonly ExtensionMarkup $markup, private readonly RedirectTargets $targets, private readonly ?PackageStates $states = null, private readonly ?FilesUnderTest $tested = null) {}

    /** The URL the file is served at; null when it cannot be. Reads only: what is served was written when the extension was enabled. */
    public function url(string $extension, string $name): ?string
    {
        $name = ltrim($name, '/');
        $content = $this->content($extension, $name);
        if ($content === null) {
            return null;
        }
        $url = $this->files->url($extension, $name, $content);
        if ($url === null) {
            $this->logger->warning('The extension "{extension}" serves {name}, but the file is not on the web: Tools → Site Health ("Extension files on the web") says why.', ['extension' => $extension, 'name' => $name]);
        }

        return $url;
    }

    /**
     * The file's text as it would be served, for a frame that is given its scripts rather than their address (design
     * 83); null when it may not be.
     */
    public function content(string $extension, string $name): ?string
    {
        $name = ltrim($name, '/');
        // Files under test are drawn as they would be served once enabled; nothing of them is on the web.
        if ($this->tested?->has($extension) === true) {
            return self::checked($name, $this->tested->file($extension, self::FOLDER . $name), $this->markup->of($extension))[0];
        }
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

        return $content;
    }

    /**
     * The other sites a manager granted the extension to show and link to (PLAN 1289); for files under test, those
     * they name, as they would show once granted. Never the shop's own: a page of it shown there would have the
     * visitor's sign-in, and a site that is shown may send its frame on.
     *
     * @return list<string> hosts, in lower case
     */
    public function embeds(string $extension): array
    {
        return $this->elsewhere(Grant::embedsIn($this->tested?->manifest($extension)?->needs() ?? $this->granted($extension)));
    }

    /**
     * Those of them whose pages may send forms and open windows.
     *
     * @return list<string> hosts, in lower case
     */
    public function embedForms(string $extension): array
    {
        return $this->elsewhere(Grant::embedFormsIn($this->tested?->manifest($extension)?->needs() ?? $this->granted($extension)));
    }

    /**
     * @param list<string> $hosts
     *
     * @return list<string>
     */
    private function elsewhere(array $hosts): array
    {
        return array_values(array_filter($hosts, fn(string $host): bool => !$this->targets->isOwnHost($host)));
    }

    /** Whether a manager granted the extension's frames a place on the checkout, or the cart there (design 87). */
    public function allows(string $extension, string $permission): bool
    {
        return \in_array($permission, $this->granted($extension), true);
    }

    /** Which installation of the extension this is: another one under its id has another. */
    public function installation(string $extension): string
    {
        $package = $this->packages->find($extension);

        return $package === null ? '' : substr(hash('sha256', $package->id() . ' ' . $package->createdAt()->getTimestamp()), 0, 16);
    }

    /** @return list<string> what an extension that runs was granted; nothing for one that does not */
    private function granted(string $extension): array
    {
        $package = $this->packages->find($extension);

        return $package?->state() === PackageState::Enabled ? $package->granted() : [];
    }

    /**
     * Makes the extension's files on the web what it serves now: all its assets while it is enabled and granted
     * `assets`, none otherwise, nor once it is gone. Called after what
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

        return self::checked($name, $package->runningFile(self::FOLDER . $name), $this->markup->of($package->slug()));
    }

    /**
     * The file by the rules any is served by, or why it is not.
     *
     * @return array{string, null}|array{null, string}
     */
    private static function checked(string $name, ?string $content, Markup $markup): array
    {
        if (preg_match(Package::ASSET, $name) !== 1) {
            return [null, 'The extension "{extension}" asked for {name}: an asset is a script, a stylesheet or an SVG with no other dot in its name; nothing is served for it.'];
        }
        if ($content === null) {
            return [null, 'The extension "{extension}" has no file assets/{name}: nothing is served for it.'];
        }
        // An SVG opened at its own address is a document of the site: one that does more than draw is a script.
        if (str_ends_with($name, '.svg')) {
            // What is served is the picture as it was checked, not the bytes it was checked from (PLAN 961).
            $content = $markup->svg($content)->svg;
            if ($content === null) {
                return [null, 'The extension "{extension}" has an SVG {name} that does more than draw (a script, a style, a link, an event) or is not UTF-8: it is not served.'];
            }
        }

        return [$content, null];
    }
}
