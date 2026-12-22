<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageVersion;
use OrillaCartExtensions\Packages\Domain\PackageVersions;

final readonly class DatabasePackageVersions implements PackageVersions
{
    public function __construct(private ExtensionTables $tables) {}

    public function keep(Package $package, string $note, \DateTimeImmutable $at): PackageVersion
    {
        $files = [];
        foreach ($package->files() as $file) {
            $files[$file->path()] = $file->content();
        }

        return $this->tables->transactions()->run(function () use ($package, $note, $at, $files): PackageVersion {
            $database = $this->tables->database();
            $latest = $database->rows('SELECT MAX(number) AS number FROM {package_versions} WHERE package_id = ?', [$package->id()])[0] ?? [];
            $version = new PackageVersion(new Row($latest)->int('number') + 1, mb_substr($note, 0, PackageVersion::MAX_NOTE_LENGTH), $files, $package->checksum(), $at);
            $database->insert('package_versions', ['package_id' => $package->id(), 'number' => $version->number(), 'note' => $version->note(), 'files' => Row::written($files), 'checksum' => $version->checksum(), 'created_at' => $at]);
            $database->execute('DELETE FROM {package_versions} WHERE package_id = ? AND number <= ?', [$package->id(), $version->number() - PackageVersion::KEPT]);

            return $version;
        });
    }

    public function of(Package $package): array
    {
        return array_map(self::version(...), $this->tables->database()->rows('SELECT * FROM {package_versions} WHERE package_id = ? ORDER BY number DESC', [$package->id()]));
    }

    public function find(Package $package, int $number): ?PackageVersion
    {
        $row = $this->tables->database()->rows('SELECT * FROM {package_versions} WHERE package_id = ? AND number = ?', [$package->id(), $number])[0] ?? null;

        return $row === null ? null : self::version($row);
    }

    public function forget(Package $package): void
    {
        $this->tables->database()->execute('DELETE FROM {package_versions} WHERE package_id = ?', [$package->id()]);
    }

    /** @param array<string, mixed> $row */
    private static function version(array $row): PackageVersion
    {
        $row = new Row($row);

        return new PackageVersion($row->int('number'), $row->text('note'), $row->texts('files'), $row->text('checksum'), $row->moment('created_at'));
    }
}
