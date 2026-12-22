<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** When each extension's schedules last ran (design 56). Its records are in the shop's store (PLAN 1308). */
final class Version20261107114144 extends Migration
{
    public function getDescription(): string
    {
        return 'Extension schedule runs';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('packages', 'schedule_runs')) {
            // MySQL takes no default on a JSON column: added empty, filled, then required.
            $this->addSql('ALTER TABLE {prefix}packages ADD schedule_runs JSON DEFAULT NULL');
            $this->addSql("UPDATE {prefix}packages SET schedule_runs = '[]' WHERE schedule_runs IS NULL");
            $this->addSql('ALTER TABLE {prefix}packages MODIFY schedule_runs JSON NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}packages DROP schedule_runs');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
