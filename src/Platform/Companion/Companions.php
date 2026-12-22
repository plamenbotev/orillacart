<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Companion;

use OrillaCart\Platform\PluginContext;

/**
 * The companion plugins the core runs with on this site (design 81), and those it found but refused, with why.
 * Made once when the core boots (ActiveCompanions) and kept on the PluginContext: every place that reads a
 * companion's files asks this list, never a path of its own.
 */
final readonly class Companions
{
    /** Where the source tree keeps the companions it carries (inSource()). */
    public const string SOURCE_FOLDER = 'companions';

    /**
     * @param list<Companion> $loaded in the order their services, migrations and templates come after the core's
     * @param list<CompanionRefused> $refused
     */
    private function __construct(
        public array $loaded,
        public array $refused,
    ) {}

    public static function none(): self
    {
        return new self([], []);
    }

    /**
     * These companions, those that run on this version of the core loaded (their classes autoloaded from their
     * folders), the others refused. Sorted by name, so the container, the migrations and the templates come in
     * the same order whatever order WordPress listed the plugins in.
     *
     * @param list<Companion> $found
     * @param list<CompanionRefused> $refused already, such as for a manifest the core could not read
     */
    public static function load(array $found, string $coreVersion, array $refused = []): self
    {
        usort($found, static fn(Companion $a, Companion $b): int => $a->name <=> $b->name);
        $loaded = [];
        $names = [];
        foreach ($found as $companion) {
            if (isset($names[$companion->name])) {
                $refused[] = new CompanionRefused($companion->name, Refusal::Twice, 'another active plugin is the companion of that name.');

                continue;
            }
            $names[$companion->name] = true;
            if (!$companion->runsOn($coreVersion)) {
                $refused[] = new CompanionRefused($companion->name, Refusal::OtherCore, \sprintf('version %s runs on OrillaCart %s, not on %s.', $companion->version, $companion->core . '.x', $coreVersion), $companion->version, $companion->core);

                continue;
            }
            CompanionClasses::autoload($companion);
            if (!is_subclass_of($companion->module, Module::class)) {
                $refused[] = new CompanionRefused($companion->name, Refusal::Unreadable, 'its module is not a companion module.');

                continue;
            }
            $loaded[] = $companion;
        }

        return new self($loaded, $refused);
    }

    /**
     * The companions the source tree carries in its companions folder, each in a folder of its plugin's name
     * (companions/orillacart-extensions/orillacart-extensions.php): the plugins assembled, for the tools and tests
     * that run from the repository. A site never reads this folder; it runs the companions WordPress has active.
     */
    public static function inSource(string $coreDir): self
    {
        $coreVersion = PluginContext::headerVersion($coreDir . '/orillacart.php') ?? '0.0.0';
        $found = [];
        $manifests = glob($coreDir . '/' . self::SOURCE_FOLDER . '/*/' . Companion::MANIFEST);
        foreach ($manifests === false ? [] : $manifests as $manifest) {
            $folder = \dirname($manifest);
            $companion = Companion::of($folder . '/' . basename($folder) . '.php');
            if ($companion !== null) {
                $found[] = $companion;
            }
        }

        return self::load($found, $coreVersion);
    }

    /** The loaded companion of that name, as its manifest names it; null when it is not loaded. */
    public function named(string $name): ?Companion
    {
        foreach ($this->loaded as $companion) {
            if ($companion->name === $name) {
                return $companion;
            }
        }

        return null;
    }

    /** The part of the PluginContext's build that is the companions': empty without any, so the core's own is as before. */
    public function build(): string
    {
        return implode(' ', array_map(static fn(Companion $companion): string => $companion->name . '-' . $companion->build, $this->loaded));
    }

    public function module(Companion $companion): Module
    {
        return new ($companion->module)();
    }

    /**
     * Folders of what the companions add, each relative to its companion, that exist.
     *
     * @return list<string>
     */
    public function folders(string $relative): array
    {
        $folders = [];
        foreach ($this->loaded as $companion) {
            $found = str_contains($relative, '*') ? glob($companion->path($relative), GLOB_ONLYDIR) : (is_dir($companion->path($relative)) ? [$companion->path($relative)] : []);
            foreach ($found === false ? [] : $found as $folder) {
                $folders[] = $folder;
            }
        }

        return $folders;
    }

    /** The companion one of whose files this is, or null for a file of the core or of nobody's. */
    public function owning(string $file): ?Companion
    {
        foreach ($this->loaded as $companion) {
            if (str_starts_with($file, $companion->dir . '/')) {
                return $companion;
            }
        }

        return null;
    }
}
