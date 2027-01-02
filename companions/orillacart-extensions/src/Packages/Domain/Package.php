<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/**
 * An extension written in the shop's script language (design 56): its files, where it stands, the permissions a
 * manager granted it, and its settings. It lives in the site's database, so it follows the
 * tenant; the compiled class is derived from its files and kept as a cache.
 *
 * Its files are part of it: read when first asked for, and saved with it. It knows what of it is not saved yet
 * (changes(), fileChanges()), so a save writes that alone.
 *
 * @phpstan-type PackageValues array{name: string, version: string, state: string, granted: list<string>, enabled_checksum: string, enabled_files: list<array{string, string}>|null, settings: array<string, string|bool>, secret_settings: list<string>, schedule_runs: array<string, string>, waiting_translations: array<string, array<string, list<string>|string>>, created_at: string, updated_at: string}
 */
final class Package
{
    public const string SLUG_PATTERN = '/^[a-z][a-z0-9_]{0,39}\z/';
    public const int MAX_NAME_LENGTH = 100;
    public const int MAX_FILES = 50;
    /**
     * What a package's file may be named, in lowercase: scripts, templates and notes anywhere; scripts,
     * stylesheets and SVGs for the browser under assets/ (design 59), examples under examples/ (design 93). An asset's name is allowed, not screened:
     * letters, digits, `-` and `_`, then only `.min` or numbers (`app.min.js`, `lib-3.7.1.min.js`) before its kind,
     * so no part of it is one a web server set up with `AddHandler` would run (`x.php.js`).
     */
    public const string PATH = '#^(?:(?:[a-z0-9_-]+/)*[a-z0-9_.-]+\\.(ocs|md)|templates/(?:[a-z0-9_-]+/)*[a-z0-9_.-]+\\.html|assets/(?:[a-z0-9_-]+/)*[a-z0-9_-]+(?:\\.(?:min|[0-9]+))*\\.(js|css|svg)|patterns/[a-z0-9_-]+\\.html|examples/[a-z0-9_-]+\\.json)$#D';
    /** What an asset under assets/ may be named, without the folder. */
    public const string ASSET = '#^(?:[a-z0-9_-]+/)*[a-z0-9_-]+(?:\\.(?:min|[0-9]+))*\\.(js|css|svg)$#D';

    private ?int $id = null;
    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    private int $revision = 0;
    private string $name;
    private string $version = '';
    private PackageState $state = PackageState::Draft;

    /** @var list<string> the permissions granted when enabled: `orders:read`, `http`, … */
    private array $granted = [];

    /** Of the files that ran when it was enabled; a change to the files is seen against it. */
    private string $enabledChecksum = '';

    /**
     * The files as they stood when it was enabled: what runs until it is enabled again, so an edit, an import or a
     * restore changes nothing a manager has not approved.
     *
     * @var list<array{0: string, 1: string}>|null [path, content] pairs, in the order of files()
     */
    private ?array $enabledFiles = null;

    /** @var array<string, string|bool> the values of its `settings` declaration */
    private array $settings = [];

    /**
     * The keys whose value was saved as a secret. It stays one until it is cleared, whatever the files say of it
     * since: a file changed to call it plain text must not show it.
     *
     * @var list<string>
     */
    private array $secretSettings = [];

    /** @var array<string, string> when each `every` schedule last ran, by its key, as ISO 8601 */
    private array $scheduleRuns = [];

    /**
     * The translations that came with files put in the place of the ones it runs, by word and language: shown to
     * nobody until a manager enables those files.
     *
     * @var array<string, array<string, list<string>|string>>
     */
    private array $waitingTranslations = [];

    private \DateTimeImmutable $createdAt;
    private \DateTimeImmutable $updatedAt;

    /** @var array<string, PackageFile>|null by path; null until they are read */
    private ?array $files = [];
    /** @var (\Closure(): list<PackageFile>)|null reads the files saved */
    private ?\Closure $readFiles = null;

    /** @var PackageValues|null what is saved of it */
    private ?array $saved = null;
    /** @var array<string, PackageFile> the files saved, once they were read */
    private array $savedFiles = [];

    public function __construct(private readonly string $slug, string $name, \DateTimeImmutable $at)
    {
        if (preg_match(self::SLUG_PATTERN, $slug) !== 1) {
            throw new PackageRuleViolation('An extension\'s id is up to 40 lowercase letters, digits and underscores, starting with a letter: "support_tickets".', 'orillacart_invalid_extension_id');
        }
        $this->rename($name);
        $this->createdAt = $at;
        $this->updatedAt = $at;
    }

    /**
     * One saved before, as it was saved.
     *
     * @param PackageValues                   $values
     * @param \Closure(): list<PackageFile> $files  reads its files
     */
    public static function read(string $slug, int $id, int $revision, array $values, \Closure $files): self
    {
        $package = new self($slug, $values['name'], self::moment($values['created_at']));
        $package->reread($id, $revision, $values, $files);

        return $package;
    }

    /**
     * The same, in place of what this one holds: whoever has it sees what is saved now.
     *
     * @param PackageValues                   $values
     * @param \Closure(): list<PackageFile> $files
     */
    public function reread(int $id, int $revision, array $values, \Closure $files): void
    {
        $this->id = $id;
        $this->revision = $revision;
        $this->name = $values['name'];
        $this->version = $values['version'];
        $this->state = PackageState::from($values['state']);
        $this->granted = $values['granted'];
        $this->enabledChecksum = $values['enabled_checksum'];
        $this->enabledFiles = $values['enabled_files'];
        $this->settings = $values['settings'];
        $this->secretSettings = $values['secret_settings'];
        $this->scheduleRuns = $values['schedule_runs'];
        $this->waitingTranslations = $values['waiting_translations'];
        $this->createdAt = self::moment($values['created_at']);
        $this->updatedAt = self::moment($values['updated_at']);
        $this->saved = $values;
        $this->files = null;
        $this->readFiles = $files;
        $this->savedFiles = [];
    }

    /** It was saved as it is now. */
    public function saved(int $id, int $revision): void
    {
        $this->id = $id;
        $this->revision = $revision;
        $this->saved = $this->values();
        if ($this->files !== null) {
            $this->savedFiles = $this->files;
        }
    }

    /**
     * What it holds besides its files, in plain values.
     *
     * @return PackageValues
     */
    public function values(): array
    {
        $utc = new \DateTimeZone('UTC');

        return [
            'name' => $this->name,
            'version' => $this->version,
            'state' => $this->state->value,
            'granted' => $this->granted,
            'enabled_checksum' => $this->enabledChecksum,
            'enabled_files' => $this->enabledFiles,
            'settings' => $this->settings,
            'secret_settings' => $this->secretSettings,
            'schedule_runs' => $this->scheduleRuns,
            'waiting_translations' => $this->waitingTranslations,
            'created_at' => $this->createdAt->setTimezone($utc)->format(self::MOMENT),
            'updated_at' => $this->updatedAt->setTimezone($utc)->format(self::MOMENT),
        ];
    }

    /**
     * Of values(), what is not saved yet.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        $changes = [];
        foreach ($this->values() as $name => $value) {
            if ($this->saved === null || $value !== $this->saved[$name]) {
                $changes[$name] = $value;
            }
        }

        return $changes;
    }

    /**
     * Of its files, what is not saved yet.
     *
     * @return array{removed: list<string>, written: list<PackageFile>} the paths gone, and the files new or changed
     */
    public function fileChanges(): array
    {
        $files = $this->files ?? $this->savedFiles;

        return [
            'removed' => array_keys(array_diff_key($this->savedFiles, $files)),
            'written' => array_values(array_filter($files, fn(PackageFile $file): bool => ($this->savedFiles[$file->path] ?? null) !== $file)),
        ];
    }

    public function isSaved(): bool
    {
        return $this->changes() === [] && $this->fileChanges() === ['removed' => [], 'written' => []];
    }

    /** Which save of it this is; 0 before the first. */
    public function revision(): int
    {
        return $this->revision;
    }

    private const string MOMENT = 'Y-m-d H:i:s';

    private static function moment(string $utc): \DateTimeImmutable
    {
        return new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('The extension is not saved yet.');
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function version(): string
    {
        return $this->version;
    }

    public function rename(string $name): void
    {
        $this->name = self::nameFrom($name);
    }

    /**
     * A name as an extension may have it: one line of characters that show, since the shop's questions to the owner
     * hold it.
     *
     * @throws PackageRuleViolation for any other
     */
    public static function nameFrom(string $name): string
    {
        $name = trim($name);
        if (mb_strlen($name) > self::MAX_NAME_LENGTH || preg_match('/^[\p{L}\p{M}\p{N}\p{P}\p{S}\p{Zs}]+\z/u', $name) !== 1) {
            throw new PackageRuleViolation('An extension has a name of up to %d characters, on one line and without characters that do not show.', 'orillacart_invalid_extension_name', values: [self::MAX_NAME_LENGTH]);
        }

        return $name;
    }

    /** What the `extension` declaration says, read when checked or enabled. */
    public function describe(string $name, string $version, \DateTimeImmutable $at): void
    {
        if ($name !== '') {
            $this->rename($name);
        }
        $this->version = mb_substr(trim($version), 0, 40);
        $this->updatedAt = $at;
    }

    public function state(): PackageState
    {
        return $this->state;
    }

    /** @return list<string> */
    public function granted(): array
    {
        return $this->granted;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /** @return list<PackageFile> by path, byte for byte: the scripts' source, their checksum and what runs depend on the order */
    public function files(): array
    {
        $files = $this->byPath();
        ksort($files, SORT_STRING);

        return array_values($files);
    }

    /** @return array<string, PackageFile> */
    private function byPath(): array
    {
        if ($this->files === null) {
            $this->files = array_column($this->readFiles === null ? [] : ($this->readFiles)(), null, 'path');
            $this->savedFiles = $this->files;
        }

        return $this->files;
    }

    public function file(string $path): ?PackageFile
    {
        return $this->byPath()[$path] ?? null;
    }

    public function write(string $path, string $content, \DateTimeImmutable $at): PackageFile
    {
        self::checkPath($path);
        if (\strlen($content) > PackageFile::MAX_CONTENT_LENGTH) {
            throw new PackageRuleViolation('A file holds at most %d KB.', 'orillacart_extension_file_too_large', values: [intdiv(PackageFile::MAX_CONTENT_LENGTH, 1024)]);
        }
        $files = $this->byPath();
        if (!isset($files[$path]) && \count($files) >= self::MAX_FILES) {
            throw new PackageRuleViolation('An extension has at most %d files.', 'orillacart_extension_too_many_files', values: [self::MAX_FILES]);
        }
        $file = new PackageFile($path, $content, $at);
        $this->files = [$path => $file] + $files;
        $this->updatedAt = $at;

        return $file;
    }

    public function removeFile(string $path, \DateTimeImmutable $at): void
    {
        $files = $this->byPath();
        if (!isset($files[$path])) {
            throw new PackageRuleViolation('The extension has no file "%s".', 'orillacart_extension_file_not_found', values: [$path]);
        }
        unset($files[$path]);
        $this->files = $files;
        $this->updatedAt = $at;
    }

    /** The scripts as one source, in path order, each marked so a finding names its file. */
    public function source(): string
    {
        $parts = [];
        foreach ($this->files() as $file) {
            if ($file->isScript()) {
                $parts[] = $file->content();
            }
        }

        return implode("\n", $parts);
    }

    /**
     * The `.ocs` files as saved, in the order their source joins them.
     *
     * @return array<string, string> path → content
     */
    public function savedScripts(): array
    {
        $scripts = [];
        foreach ($this->scripts() as $file) {
            $scripts[$file->path()] = $file->content();
        }

        return $scripts;
    }

    /**
     * The `.ocs` files it runs (running()), in the order runningSource() joins them.
     *
     * @return array<string, string> path → content
     */
    public function runningScripts(): array
    {
        return array_filter($this->running(), static fn(string $path): bool => str_ends_with($path, '.ocs'), \ARRAY_FILTER_USE_KEY);
    }

    /** @return list<PackageFile> */
    public function scripts(): array
    {
        return array_values(array_filter($this->files(), static fn(PackageFile $file): bool => $file->isScript()));
    }

    /**
     * The files it runs: as they stood when it was enabled while it is; the files as they are otherwise.
     *
     * @return array<string, string> path → content
     */
    public function running(): array
    {
        $files = [];
        if ($this->state->runs() && $this->enabledFiles !== null) {
            foreach ($this->enabledFiles as [$path, $content]) {
                $files[$path] = $content;
            }

            return $files;
        }
        foreach ($this->files() as $file) {
            $files[$file->path()] = $file->content();
        }

        return $files;
    }

    /** The scripts it runs, as one source in the order source() has them. */
    public function runningSource(): string
    {
        return implode("\n", array_values(array_filter($this->running(), static fn(string $path): bool => str_ends_with($path, '.ocs'), \ARRAY_FILTER_USE_KEY)));
    }

    /** The scripts a manager last enabled it with, on or off since; null for one never enabled. */
    public function approvedSource(): ?string
    {
        return $this->enabledFiles === null ? null : implode("\n", array_column(array_filter($this->enabledFiles, static fn(array $file): bool => str_ends_with($file[0], '.ocs')), 1));
    }

    /**
     * What its published files stand for: its state, what it was granted and the files it was enabled with. Any of
     * them changed, a file written for it before is no longer what it serves (PLAN 978).
     */
    public function servedStamp(): string
    {
        return self::stamp($this->state->value, $this->granted, $this->enabledChecksum, $this->enabledFiles);
    }

    /**
     * @param list<string>                  $granted
     * @param list<array{string, string}>|null $files the files it was enabled with: all of them, assets included (the
     *                                               checksum covers only the scripts); null for one enabled before
     *                                               the shop kept them
     */
    public static function stamp(string $state, array $granted, string $checksum, ?array $files): string
    {
        $files = $files === null ? $checksum : hash('xxh128', json_encode($files, \JSON_THROW_ON_ERROR));

        return $state . "\n" . implode(',', $granted) . "\n" . $files;
    }

    public function runningFile(string $path): ?string
    {
        return $this->running()[$path] ?? null;
    }

    /**
     * The files a browser reads as part of the page they are on: every file under templates/ (their text is HTML,
     * cleaned as it is printed), under assets/ (shown in the extension's frames) and under patterns/. Whoever
     * enables an extension that has them publishes HTML as whoever views the page, administrators included.
     *
     * @return list<string> paths
     */
    public function browserFiles(): array
    {
        $paths = [];
        foreach ($this->files() as $file) {
            $path = strtolower($file->path());
            if (str_starts_with($path, 'templates/') || str_starts_with($path, 'assets/') || str_starts_with($path, 'patterns/')) {
                $paths[] = $file->path();
            }
        }

        return $paths;
    }

    /**
     * Names these files and no others: what a manager was shown and says yes to. Whole, as whoever writes the files
     * could make two that share a shortened one.
     */
    public function filesDigest(): string
    {
        return self::digestOf(array_column(array_map(static fn(PackageFile $file): array => [$file->path(), $file->content()], $this->files()), 1, 0));
    }

    /** @param array<array-key, string> $files path → content */
    public static function digestOf(array $files): string
    {
        ksort($files, SORT_STRING);
        $each = [];
        foreach ($files as $path => $content) {
            $each[] = $path . ':' . hash('sha256', $content);
        }

        return hash('sha256', implode("\n", $each));
    }

    /** Refuses a yes given to other files than those it has. */
    public function mustHaveFiles(string $digest): void
    {
        if (!hash_equals($this->filesDigest(), $digest)) {
            throw new PackageRuleViolation('The files of the extension changed since they were shown. Look at them again, then enable it.', 'orillacart_extension_files_changed', status: 409);
        }
    }

    /** Of the files as they are now: the compiled class is kept by it. */
    public function checksum(): string
    {
        return substr(hash('sha256', $this->source()), 0, 16);
    }

    /**
     * Whether the files changed since it was enabled, any of them (a script, a template, an asset, one added or
     * removed): it then runs the old files until enabled again.
     */
    public function isStale(): bool
    {
        if (!$this->state->runs()) {
            return false;
        }
        if ($this->enabledFiles === null) {
            return $this->enabledChecksum !== $this->checksum();
        }
        $now = [];
        foreach ($this->files() as $file) {
            $now[$file->path()] = $file->content();
        }
        $then = $this->running();
        ksort($now, SORT_STRING);
        ksort($then, SORT_STRING);

        return $now !== $then;
    }

    /**
     * Refuses an enable that cannot be: without a permission the scripts ask for, with one they do not ask for,
     * or without a script. What is granted is what the files declare, no more: whoever reads the files later
     * reads all the extension may do.
     *
     * @param list<string> $declared what the scripts' `extension { needs }` asks for
     * @param list<string> $granted  what the manager grants
     */
    public function mustBeGranted(array $declared, array $granted): void
    {
        $missing = array_values(array_diff($declared, $granted));
        if ($missing !== []) {
            throw new PackageRuleViolation('The extension needs permissions it was not granted: %s.', 'orillacart_extension_permissions_missing', values: [implode(', ', $missing)]);
        }
        $unasked = array_values(array_unique(array_diff($granted, $declared)));
        if ($unasked !== []) {
            throw new PackageRuleViolation('The grant names permissions the extension does not ask for: %s. Grant only what its files declare in needs, or add them there first.', 'orillacart_extension_permissions_not_declared', values: [implode(', ', $unasked)]);
        }
        if ($this->scripts() === []) {
            throw new PackageRuleViolation('The extension has no script to run: add a file ending in .ocs.', 'orillacart_extension_no_script');
        }
    }

    /**
     * Switches it on with the permissions the manager grants: exactly those its files declare they need.
     *
     * @param list<string> $declared what the scripts' `extension { needs }` asks for
     * @param list<string> $granted  what the manager grants
     */
    public function enable(array $declared, array $granted, \DateTimeImmutable $at): void
    {
        $this->mustBeGranted($declared, $granted);
        // In the order the files declare them, each once: the same files and the same yes keep the same grant.
        $this->granted = array_values(array_unique($declared));
        $this->state = PackageState::Enabled;
        $this->enabledChecksum = $this->checksum();
        $this->enabledFiles = [];
        foreach ($this->files() as $file) {
            $this->enabledFiles[] = [$file->path(), $file->content()];
        }
        $this->updatedAt = $at;
    }

    /** @return array<string, array<string, list<string>|string>> by word and language */
    public function waitingTranslations(): array
    {
        return $this->waitingTranslations;
    }

    /** @param array<string, array<string, list<string>|string>> $translations in place of those that waited */
    public function holdTranslations(array $translations): void
    {
        $this->waitingTranslations = $translations;
    }

    /** Disabled, it keeps nothing of what was granted: enabling again asks a manager again. */
    public function disable(\DateTimeImmutable $at): void
    {
        if ($this->state !== PackageState::Draft) {
            $this->state = PackageState::Disabled;
        }
        $this->granted = [];
        $this->updatedAt = $at;
    }

    /** @return array<string, string|bool> */
    public function settings(): array
    {
        return $this->settings;
    }

    /**
     * The settings whose value was saved as a secret and is still there.
     *
     * @return list<string> keys
     */
    public function secretSettings(): array
    {
        return $this->secretSettings;
    }

    /**
     * @param array<string, string|bool> $settings
     * @param list<string>               $secret   the keys the files declare secret
     */
    public function changeSettings(array $settings, array $secret, \DateTimeImmutable $at): void
    {
        $this->settings = $settings;
        $this->secretSettings = array_values(array_filter(
            array_unique([...$this->secretSettings, ...$secret]),
            static fn(string $key): bool => \is_string($settings[$key] ?? null) && $settings[$key] !== '',
        ));
        $this->updatedAt = $at;
    }

    /**
     * Whether a schedule is due, and if so, counts this as its run. Half an hour is let off its period: the shop looks
     * hourly, by a job that may wait its turn, and a look a little early must not skip one.
     */
    public function scheduleDue(string $key, int $seconds, \DateTimeImmutable $now): bool
    {
        $last = $this->scheduleRuns[$key] ?? null;
        if ($last !== null && $now->getTimestamp() - (int) strtotime($last) < $seconds - 1800) {
            return false;
        }
        $this->scheduleRuns[$key] = $now->format(\DATE_ATOM);

        return true;
    }

    /**
     * Whether a path names a kind of file the package holds, where it holds that kind: a script, a template or a
     * note anywhere, a script, a stylesheet or an SVG for the browser under assets/ at the top, a block pattern
     * under patterns/, an example under examples/. Its name is not looked at here: checkPath() refuses one the package does not take. A file of
     * another kind, or of this kind somewhere else (`docs/assets/logo.svg`, a tool's), is no file of the package.
     */
    public static function holdsKind(string $path): bool
    {
        return preg_match(self::KINDS, $path) === 1;
    }

    /** What holdsKind() allows, in any case of letters (a zip's `Assets/App.JS` is kept lowercase). */
    private const string KINDS = '#^(?:.+\.(?:ocs|md)|templates/.+\.html|assets/.+\.(?:js|css|svg)|patterns/[^/]+\.html|examples/[^/]+\.json)$#iD';

    /** Whether a file of the package is one of its templates (design 83): an .html file under templates/. */
    public static function isTemplate(string $path): bool
    {
        return str_starts_with($path, 'templates/') && str_ends_with($path, '.html');
    }

    public static function checkPath(string $path): void
    {
        if (preg_match(self::PATH, $path) !== 1 || str_contains($path, '..') || \strlen($path) > PackageFile::MAX_PATH_LENGTH) {
            throw new PackageRuleViolation('A file is named like "main.ocs", "templates/support.html" or "assets/portal.js": lowercase letters, digits, dashes, underscores and dots, in folders, ending in .ocs or .md; a template (.html) under templates/; a script, a stylesheet or an SVG (.js, .css, .svg) under assets/, with no other dot in its name; a block pattern (.html) under patterns/; an example (.json) under examples/.', 'orillacart_invalid_extension_file');
        }
    }
}
