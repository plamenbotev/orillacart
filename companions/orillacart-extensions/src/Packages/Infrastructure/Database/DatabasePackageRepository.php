<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCart\Extension\Data\Database;
use OrillaCartExtensions\Packages\Application\Dto\ListedExtension;
use OrillaCartExtensions\Packages\Application\ListedExtensions;
use OrillaCartExtensions\Packages\Application\PackageTranslations;
use OrillaCartExtensions\Packages\Application\RunningExtensions;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageChangedMeanwhile;
use OrillaCartExtensions\Packages\Domain\PackageFile;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Packages\Domain\PackageStates;
use OrillaCartExtensions\Packages\Infrastructure\SiteKeys;
use OrillaCartExtensions\Scripting\Application\Scripts;
use Psr\Log\LoggerInterface;

/**
 * What a manager enabled, the files and the permissions, is signed with the site's key as it is saved. A row that says
 * it is enabled without that signature was changed past the shop, and is read as one nobody approved: it never runs.
 *
 * @phpstan-import-type PackageValues from Package
 */
final readonly class DatabasePackageRepository implements PackageRepository, PackageStates, ListedExtensions
{
    /** The columns that hold a list or a map, as JSON; `settings` is sealed besides. */
    private const array JSON = ['granted', 'enabled_files', 'secret_settings', 'schedule_runs', 'waiting_translations'];

    private const string APPROVAL = 'approval';
    /** What the signature is of, besides the extension's id. */
    private const array APPROVED = ['state', 'granted', 'enabled_files'];

    private HeldPackages $held;

    public function __construct(
        private ExtensionTables $tables,
        private LoggerInterface $logger,
        private SiteKeys $keys,
        private ?RunningExtensions $running = null,
    ) {
        $this->held = new HeldPackages();
    }

    /**
     * From the list where one is kept; else from the rows, and kept for the next request: once what this request does
     * is saved, as the rows may hold its own unsaved word.
     */
    public function listed(): array
    {
        $listed = $this->running?->listed();
        if ($listed !== null) {
            return $listed;
        }
        $mark = $this->running?->mark();
        $entries = array_map(static fn(Package $package): ListedExtension => new ListedExtension($package->slug(), $package->name(), $package->state(), Scripts::checksum($package->runningSource())), $this->read('ORDER BY slug'));
        if ($mark !== null) {
            $this->tables->transactions()->onceSaved(fn() => $this->running?->keep($mark, $entries));
        }

        return $entries;
    }

    public function all(): array
    {
        return $this->read('ORDER BY name');
    }

    public function find(string $slug): ?Package
    {
        return $this->read('WHERE slug = ?', [$slug])[0] ?? null;
    }

    public function locked(string $slug): ?Package
    {
        return $this->read('WHERE slug = ? FOR UPDATE', [$slug])[0] ?? null;
    }

    /** Read with a query of its own, not from the extension this request holds, which may be older (PLAN 978). */
    public function servedStamp(string $slug): ?string
    {
        $row = $this->tables->database()->rows('SELECT slug, state, granted, enabled_checksum, enabled_files, approval FROM {packages} WHERE slug = ?', [$slug])[0] ?? null;
        if ($row === null) {
            return null;
        }
        $row = new Row($row);

        return Package::stamp($this->state($row), self::granted($row), $row->text('enabled_checksum'), self::enabledFiles($row));
    }

    public function save(Package $package): void
    {
        $this->tables->transactions()->run(function () use ($package): void {
            if ($package->isSaved()) {
                return;
            }
            $database = $this->tables->database();
            $changes = $package->changes();
            $columns = $this->columns($changes);
            // Only with a change of what is approved: a row changed past the shop is not signed by another save.
            if (array_intersect_key($changes, array_flip(self::APPROVED)) !== []) {
                $values = $package->values();
                $columns[self::APPROVAL] = $package->state()->runs() ? $this->keys->sign(self::APPROVAL, self::approved($package->slug(), $values['granted'], $values['enabled_files'])) : '';
            }
            $revision = $package->revision() + 1;
            if ($revision === 1) {
                $id = $database->insert('packages', ['slug' => $package->slug(), 'revision' => $revision] + $columns);
            } else {
                $id = $package->id();
                $set = implode('', array_map(static fn(string $column): string => ", {$column} = ?", array_keys($columns)));
                if ($database->execute("UPDATE {packages} SET revision = ?{$set} WHERE id = ? AND revision = ?", [$revision, ...array_values($columns), $id, $package->revision()]) === 0) {
                    throw new PackageChangedMeanwhile();
                }
            }
            $files = $package->fileChanges();
            $replaced = [...$files['removed'], ...array_column($files['written'], 'path')];
            if ($replaced !== []) {
                $database->execute('DELETE FROM {package_files} WHERE package_id = ? AND path IN (?)', [$id, $replaced]);
            }
            foreach ($files['written'] as $file) {
                $database->insert('package_files', ['package_id' => $id, 'path' => $file->path(), 'content' => $file->content(), 'updated_at' => $file->updatedAt()]);
            }
            $package->saved($id, $revision);
            $this->held->saved($package);
            $this->changed();
        });
    }

    /** Its files and versions go with its row. */
    public function remove(Package $package): void
    {
        $this->tables->transactions()->run(function () use ($package): void {
            $this->tables->database()->execute('DELETE FROM {packages} WHERE id = ?', [$package->id()]);
            $this->held->removed($package);
            $this->changed();
        });
    }

    /**
     * No list of the extensions made before now is believed: said as the change is written, for the requests that
     * read the rows from here on, and again once the transaction around it is kept, for one that read them in
     * between and saw the rows as they were.
     */
    private function changed(): void
    {
        $running = $this->running;
        if ($running === null) {
            return;
        }
        $running->changed();
        $this->tables->transactions()->onceSaved(static fn() => $running->changed());
    }

    /**
     * @param literal-string $which
     * @param list<string>   $values
     *
     * @return list<Package>
     */
    private function read(string $which, array $values = []): array
    {
        $database = $this->tables->database();
        $packages = [];
        foreach ($database->rows('SELECT * FROM {packages} ' . $which, $values) as $row) {
            $row = new Row($row);
            $id = $row->int('id');
            $packages[] = $this->held->of($row->text('slug'), $id, $row->int('revision'), $this->values($row), static fn(): array => self::files($database, $id));
        }

        return $packages;
    }

    /** @return list<PackageFile> */
    private static function files(Database $database, int $package): array
    {
        return array_map(static function (array $row): PackageFile {
            $row = new Row($row);

            return new PackageFile($row->text('path'), $row->text('content'), $row->moment('updated_at'));
        }, $database->rows('SELECT path, content, updated_at FROM {package_files} WHERE package_id = ?', [$package]));
    }

    /** @return PackageValues */
    private function values(Row $row): array
    {
        return [
            'name' => $row->text('name'),
            'version' => $row->text('version'),
            'state' => $this->state($row),
            'granted' => self::granted($row),
            'enabled_checksum' => $row->text('enabled_checksum'),
            'enabled_files' => self::enabledFiles($row),
            'settings' => $this->settings($row),
            'secret_settings' => array_values($row->texts('secret_settings')),
            'schedule_runs' => $row->texts('schedule_runs'),
            'waiting_translations' => PackageTranslations::given($row->json('waiting_translations')),
            'created_at' => $row->text('created_at'),
            'updated_at' => $row->text('updated_at'),
        ];
    }

    /** The state kept, or that nobody approved what it would run. */
    private function state(Row $row): string
    {
        $state = $row->text('state');
        if ($state !== PackageState::Enabled->value) {
            return $state;
        }

        return $this->keys->verify(self::APPROVAL, self::approved($row->text('slug'), self::granted($row), self::enabledFiles($row)), $row->text('approval')) ? $state : PackageState::Unapproved->value;
    }

    /**
     * @param list<string>                       $granted
     * @param list<array{string, string}>|null $files
     */
    private static function approved(string $slug, array $granted, ?array $files): string
    {
        return json_encode([$slug, $granted, $files], \JSON_THROW_ON_ERROR);
    }

    /** @return list<string> */
    private static function granted(Row $row): array
    {
        return array_values($row->texts('granted'));
    }

    /** @return list<array{string, string}>|null */
    private static function enabledFiles(Row $row): ?array
    {
        $files = $row->json('enabled_files');
        if ($files === null) {
            return null;
        }
        $pairs = [];
        foreach ($files as $file) {
            if (\is_array($file) && \is_string($file[0] ?? null) && \is_string($file[1] ?? null)) {
                $pairs[] = [$file[0], $file[1]];
            }
        }

        return $pairs;
    }

    /**
     * What a key of the site's opens. None for settings no key does, which stay as they are until new ones are saved,
     * so putting the old key back brings them back.
     *
     * @return array<string, string|bool>
     */
    private function settings(Row $row): array
    {
        $sealed = $row->text('settings');
        if ($sealed === '') {
            return [];
        }
        $settings = $this->tables->secrets()->open($sealed);
        if ($settings === null) {
            $this->logger->error('The settings of the extension "{extension}" cannot be read since the site\'s security keys (salts) changed: enter them again, or put the old keys back.', ['extension' => $row->text('slug')]);

            return [];
        }

        return array_filter(new Row(['settings' => $settings])->map('settings'), static fn(mixed $value): bool => \is_string($value) || \is_bool($value));
    }

    /**
     * @param array<string, mixed> $changes of Package::values()
     *
     * @return array<string, mixed> as the columns hold them
     */
    private function columns(array $changes): array
    {
        foreach (self::JSON as $column) {
            if (isset($changes[$column])) {
                $changes[$column] = Row::written($changes[$column]);
            }
        }
        if (isset($changes['settings'])) {
            $changes['settings'] = $changes['settings'] === [] ? '' : $this->tables->secrets()->seal(Row::written($changes['settings']));
        }

        return $changes;
    }
}
