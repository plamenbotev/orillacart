<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Security\HoldsSecrets;
use OrillaCart\Extension\Security\Secrets;

/**
 * The tables extensions are kept in, given to the shop as any plugin's are (Registry::tables()), with the secrets in
 * them. Registered before everything that reads an extension (config/services.php): while they are not ready the shop
 * goes on without extensions, and Site Health says why.
 */
final readonly class ExtensionTables implements HoldsSecrets
{
    /** The tables are found by it, so it never changes. */
    public const string NAME = 'extensions';

    /**
     * What is kept as JSON is in text columns: a JSON column gives an object's names back in an order of its own.
     *
     * A step a site has run never changes: a change is a new step.
     */
    public const array STEPS = [
        1 => 'CREATE TABLE IF NOT EXISTS {packages} (
            id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
            revision INT NOT NULL DEFAULT 1,
            slug VARCHAR(40) NOT NULL,
            name VARCHAR(100) NOT NULL,
            version VARCHAR(40) NOT NULL DEFAULT \'\',
            state VARCHAR(20) NOT NULL,
            granted LONGTEXT NOT NULL,
            enabled_checksum VARCHAR(16) NOT NULL DEFAULT \'\',
            enabled_files LONGTEXT NULL,
            failures INT NOT NULL DEFAULT 0,
            last_problem LONGTEXT NULL,
            settings LONGTEXT NOT NULL,
            schedule_runs LONGTEXT NOT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE INDEX package_slug (slug)
        )',
        2 => 'CREATE TABLE IF NOT EXISTS {package_files} (
            package_id INT NOT NULL,
            path VARCHAR(200) NOT NULL,
            content LONGTEXT NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (package_id, path),
            FOREIGN KEY (package_id) REFERENCES {packages} (id) ON DELETE CASCADE
        )',
        3 => 'CREATE TABLE IF NOT EXISTS {package_versions} (
            package_id INT NOT NULL,
            number INT NOT NULL,
            note VARCHAR(120) NOT NULL,
            files LONGTEXT NOT NULL,
            checksum VARCHAR(16) NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (package_id, number),
            FOREIGN KEY (package_id) REFERENCES {packages} (id) ON DELETE CASCADE
        )',
        4 => 'CREATE TABLE IF NOT EXISTS {extension_runs} (
            id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
            extension VARCHAR(40) NOT NULL,
            what VARCHAR(120) NOT NULL,
            outcome VARCHAR(20) NOT NULL,
            message LONGTEXT NULL,
            used LONGTEXT NOT NULL,
            ran_at DATETIME NOT NULL,
            INDEX extension_run_recent (extension, id),
            INDEX extension_run_at (ran_at)
        )',
        5 => 'CREATE TABLE IF NOT EXISTS {extension_recordings} (
            id INT AUTO_INCREMENT NOT NULL PRIMARY KEY,
            extension VARCHAR(40) NOT NULL,
            source VARCHAR(20) NOT NULL,
            what VARCHAR(120) NOT NULL,
            outcome VARCHAR(20) NOT NULL,
            message LONGTEXT NULL,
            data LONGTEXT NOT NULL,
            recorded_at DATETIME NOT NULL,
            INDEX extension_recording_recent (extension, id),
            INDEX extension_recording_at (recorded_at)
        )',
        // Which functions failed lately, without the message (Failures); nothing stops an extension but its owner.
        6 => 'CREATE TABLE IF NOT EXISTS {extension_failures} (
            extension VARCHAR(40) NOT NULL,
            what VARCHAR(120) NOT NULL,
            times INT NOT NULL,
            first_at DATETIME NOT NULL,
            last_at DATETIME NOT NULL,
            told_at DATETIME NULL,
            PRIMARY KEY (extension, what),
            INDEX extension_failure_at (last_at)
        )',
        7 => 'UPDATE {packages} SET state = \'disabled\', granted = \'[]\', revision = revision + 1 WHERE state = \'stopped\'',
        8 => 'ALTER TABLE {packages} DROP COLUMN failures, DROP COLUMN last_problem',
        // What `cache.*` and routes with `cache` keep (KeptValues): a row for each key, a fixed number for each area.
        9 => 'CREATE TABLE IF NOT EXISTS {extension_kept} (
            extension VARCHAR(40) NOT NULL,
            area VARCHAR(32) NOT NULL,
            hash CHAR(64) NOT NULL,
            name VARCHAR(200) NOT NULL,
            value LONGTEXT NOT NULL,
            bytes INT NOT NULL,
            ends_at DATETIME NOT NULL,
            PRIMARY KEY (extension, area, hash),
            INDEX extension_kept_room (extension, area, ends_at, bytes),
            INDEX extension_kept_end (ends_at)
        )',
        // Which settings were saved as secrets (Package::secretSettings()).
        10 => 'ALTER TABLE {packages} ADD secret_settings TEXT NOT NULL AFTER settings',
        // The translations of files that wait to be enabled (Package::waitingTranslations()).
        11 => 'ALTER TABLE {packages} ADD waiting_translations LONGTEXT NULL AFTER schedule_runs',
        // Which versions are not to be pushed out by later ones (PackageVersion::past()).
        12 => 'ALTER TABLE {package_versions} ADD by_key TINYINT NOT NULL DEFAULT 0, ADD enabled TINYINT NOT NULL DEFAULT 0',
        // The site's signature of what a manager enabled (DatabasePackageRepository).
        13 => 'ALTER TABLE {packages} ADD approval VARCHAR(64) NOT NULL DEFAULT \'\' AFTER enabled_files',
    ];

    public function __construct(private Database $database, private Registry $registry) {}

    public function database(): Database
    {
        return $this->database;
    }

    public function transactions(): Transactions
    {
        return $this->registry->transactions();
    }

    public function secrets(): Secrets
    {
        return $this->registry->secrets();
    }

    public function id(): string
    {
        return self::NAME;
    }

    /** The extensions' settings, by the extension's id. */
    public function sealed(): array
    {
        $sealed = [];
        foreach ($this->database()->rows('SELECT id, settings FROM {packages}') as $row) {
            $row = new Row($row);
            $sealed[$row->int('id')] = $row->text('settings');
        }

        return $sealed;
    }

    public function replace(array $sealed): void
    {
        foreach ($sealed as $id => $settings) {
            // As any save does: a save of a copy read before is refused.
            $this->database()->execute('UPDATE {packages} SET settings = ?, revision = revision + 1 WHERE id = ?', [$settings, $id]);
        }
    }
}
