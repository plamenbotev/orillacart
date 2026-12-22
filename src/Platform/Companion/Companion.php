<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Companion;

use OrillaCart\Platform\Doctrine\MigrationsFactory;
use OrillaCart\Platform\PluginContext;

/**
 * One companion plugin (design 81), read from the manifest in its folder, orillacart-companion.php, which returns
 * literals only:
 *
 *     return [
 *         'name' => 'extensions',                        // its own word: lower case letters, digits and dashes
 *         'module' => \Vendor\Example\ExampleModule::class, // its Module
 *         'core' => '2.0',                               // the core's minor series it runs on
 *         'autoload' => ['Vendor\\Example\\' => 'src/'], // its classes: a namespace prefix to a folder in it
 *         'migrations' => 'Vendor\\Example\\Migrations', // optional: the namespace of the classes in its migrations/
 *         'textDomain' => 'orillacart-example',          // optional: its words, in its languages/ folder
 *     ];
 *
 * Its version is the one its plugin file's header says, as WordPress reads it.
 */
final readonly class Companion
{
    public const string MANIFEST = 'orillacart-companion.php';

    /**
     * The companions a site may load, by name with the module each has: OrillaCart's own. Other companies' plugins
     * use the public API and never join the core's container (design 84).
     */
    private const array OURS = ['extensions' => 'OrillaCart\Platform\Companion\ExtensionsModule'];

    public const string ENTITY_DIRECTORIES = 'src/*/Domain';
    public const string MIGRATIONS_FOLDER = 'migrations';
    public const string TEMPLATES_FOLDER = 'templates';
    public const string ADMIN_SCRIPTS_FOLDER = 'build/admin';
    public const string LANGUAGES_FOLDER = 'languages';

    public string $dir;

    /** Its version and newest migration, as the core's own build is made (PluginContext::$build). */
    public string $build;

    /**
     * @param class-string<Module> $module
     * @param array<string, string> $autoload namespace prefix => folder, relative to the companion's
     */
    public function __construct(
        public string $name,
        public string $pluginFile,
        public string $version,
        public string $module,
        public string $core,
        public array $autoload = [],
        public ?string $migrations = null,
        public ?string $textDomain = null,
    ) {
        $this->dir = \dirname($pluginFile);
        $this->build = PluginContext::buildOf($this->dir, $version);
    }

    /**
     * The companion whose main file this is, from its manifest; null when its folder has no manifest, so the
     * plugin is not a companion.
     *
     * @throws CompanionRefused when the manifest says something other than what this class reads
     */
    public static function of(string $pluginFile): ?self
    {
        $manifest = \dirname($pluginFile) . '/' . self::MANIFEST;
        if (!is_file($manifest)) {
            return null;
        }
        $values = require $manifest;
        if (!\is_array($values)) {
            throw new CompanionRefused(basename(\dirname($pluginFile)), Refusal::Unreadable, 'its manifest returns no list of values.');
        }
        $folder = basename(\dirname($pluginFile));
        $unknown = array_diff(array_keys($values), ['name', 'module', 'core', 'autoload', 'migrations', 'textDomain']);
        if ($unknown !== []) {
            throw new CompanionRefused($folder, Refusal::Unreadable, 'its manifest names what the core does not read: ' . implode(', ', $unknown) . '.');
        }
        $name = $values['name'] ?? null;
        if (!\is_string($name) || preg_match('/^[a-z][a-z0-9-]{0,39}\z/', $name) !== 1) {
            throw new CompanionRefused($folder, Refusal::Unreadable, 'its name is not a word of lower case letters, digits and dashes.');
        }
        $core = $values['core'] ?? null;
        if (!\is_string($core) || preg_match('/^\d+\.\d+\z/', $core) !== 1) {
            throw new CompanionRefused($name, Refusal::Unreadable, 'it does not say which minor series of OrillaCart it runs on, such as "2.0".');
        }
        $autoload = $values['autoload'] ?? [];
        if (!\is_array($autoload)) {
            throw new CompanionRefused($name, Refusal::Unreadable, 'its autoload is not a list of namespaces and folders.');
        }
        $folders = [];
        foreach ($autoload as $prefix => $path) {
            // A folder of its own: never one outside it, which another plugin or WordPress holds.
            if (!\is_string($prefix) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\[A-Za-z_][A-Za-z0-9_]*)*\\\\\z/', $prefix) !== 1
                || !\is_string($path) || preg_match('#^(?!/)(?!.*(?:^|/)\.\.?(?:/|\z))[A-Za-z0-9_./-]+/\z#', $path) !== 1) {
                throw new CompanionRefused($name, Refusal::Unreadable, 'its autoload names a namespace or folder that is not plain: each namespace ends in \\ and each folder in /, inside the companion.');
            }
            $folders[$prefix] = $path;
        }
        $module = $values['module'] ?? null;
        if (!\is_string($module) || !self::inside($module, $folders)) {
            throw new CompanionRefused($name, Refusal::Unreadable, 'its module is not a class in a namespace it autoloads.');
        }
        $migrations = $values['migrations'] ?? null;
        // Doctrine reads the migrations/ folder itself: the namespace only names them, apart from the core's.
        if ($migrations !== null && (!\is_string($migrations) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)+\\z/', $migrations) !== 1 || $migrations === MigrationsFactory::MIGRATIONS_NAMESPACE)) {
            throw new CompanionRefused($name, Refusal::Unreadable, 'its migrations\' namespace is not plain, or is the core\'s.');
        }
        $textDomain = $values['textDomain'] ?? null;
        if ($textDomain !== null && (!\is_string($textDomain) || preg_match('/^orillacart-[a-z0-9-]+\z/', $textDomain) !== 1)) {
            throw new CompanionRefused($name, Refusal::Unreadable, 'its text domain is not a word starting with "orillacart-".');
        }
        /** @var class-string<Module> $module checked once loaded (Companions::load) */

        return new self($name, $pluginFile, self::versionOf($pluginFile), $module, $core, $folders, $migrations, $textDomain);
    }

    /** Whether it is one of OrillaCart's own, the only ones that join the core on a site. */
    public function isOurs(): bool
    {
        return (self::OURS[$this->name] ?? null) === $this->module;
    }

    /** Whether it runs on this version of the core: the same major and minor, as it was built and released with. */
    public function runsOn(string $coreVersion): bool
    {
        return preg_match('/^(\d+\.\d+)(?:\.|-|\z)/', $coreVersion, $match) === 1 && $match[1] === $this->core;
    }

    public function path(string $relative): string
    {
        return $this->dir . '/' . ltrim($relative, '/');
    }

    /** The class file of a class it autoloads, or null when none of its namespaces holds the class. */
    public function classFile(string $class): ?string
    {
        // Its migrations too: a test or a tool may name one before Doctrine's migrations read the folder.
        if ($this->migrations !== null && str_starts_with($class, $this->migrations . '\\')) {
            return $this->path(self::MIGRATIONS_FOLDER . '/' . str_replace('\\', '/', substr($class, \strlen($this->migrations) + 1)) . '.php');
        }
        foreach ($this->autoload as $prefix => $folder) {
            if (str_starts_with($class, $prefix)) {
                return $this->path($folder . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php');
            }
        }

        return null;
    }

    /** @param array<string, string> $folders */
    private static function inside(string $class, array $folders): bool
    {
        foreach (array_keys($folders) as $prefix) {
            if (str_starts_with($class, $prefix) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\[A-Za-z_][A-Za-z0-9_]*)+\z/', $class) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Its build from the files on disk now, as PluginContext::filesBuild() reads the core's. */
    public function filesBuild(): string
    {
        return PluginContext::buildOf($this->dir, PluginContext::headerVersion($this->pluginFile) ?? $this->version);
    }

    private static function versionOf(string $pluginFile): string
    {
        return PluginContext::headerVersion($pluginFile) ?? throw new CompanionRefused(basename(\dirname($pluginFile)), Refusal::Unreadable, 'its plugin file has no Version: line.');
    }
}
