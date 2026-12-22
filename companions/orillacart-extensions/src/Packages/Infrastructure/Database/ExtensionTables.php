<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\Database;

use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Security\HoldsSecrets;
use OrillaCart\Extension\Security\Secrets;
use OrillaCart\Packages\Application\MainFile;
use OrillaCart\Packages\Domain\ExtensionsNotReady;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Extension\Registrant;

/**
 * The tables extensions are kept in, given to the shop as any plugin's are (Registry::tables()), with the secrets in
 * them. Registered before everything that reads an extension (config/services.php): while they are not ready the shop
 * goes on without extensions, and Site Health says why.
 */
final class ExtensionTables implements Registrant, HoldsSecrets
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
    ];

    private bool $given = false;
    private ?Database $database = null;

    public function __construct(
        private readonly InstalledExtensions $shop,
        private readonly Registry $registry,
        private readonly MainFile $plugin,
    ) {}

    public function register(Registry $registry): void
    {
        $this->given = true;
        $database = $registry->tables(new Tables(self::NAME, $this->plugin->file(), self::STEPS));
        $registry->holdsSecrets($this);
        $this->database = $database;
    }

    /**
     * Whether the shop was given the tables and they are not ready: it goes on without extensions. False before it was
     * given them, which asking for database() has it do.
     */
    public function areOut(): bool
    {
        return $this->given && $this->database === null;
    }

    /** @throws ExtensionsNotReady while the tables are not there, or not at their last step */
    public function database(): Database
    {
        if ($this->database === null && !$this->given) {
            // Asking for one thing registered has the shop read them all.
            $this->shop->stores();
        }

        return $this->database ?? throw new ExtensionsNotReady();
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
