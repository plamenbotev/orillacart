<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * A job's key compared exactly, one failure kept for each work, and how long a worker's job may take.
 */
final class Version20270102090000 extends Migration
{
    public function getDescription(): string
    {
        return 'Keys of jobs compared exactly, one failed job per key, and until when a worker is busy';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}jobs MODIFY unique_key VARBINARY(150) DEFAULT NULL');
        $this->addSql('ALTER TABLE {prefix}failed_jobs MODIFY unique_key VARBINARY(150) DEFAULT NULL');
        if (!$this->hasIndex('failed_jobs', 'failed_job_unique')) {
            // The latest failure of each work stays.
            $this->addSql('DELETE older FROM {prefix}failed_jobs older JOIN {prefix}failed_jobs newer ON newer.type = older.type AND newer.unique_key = older.unique_key AND newer.id > older.id');
            $this->addSql('CREATE UNIQUE INDEX failed_job_unique ON {prefix}failed_jobs (type, unique_key)');
        }
        if ($this->hasIndex('failed_jobs', 'failed_job_type')) {
            $this->addSql('DROP INDEX failed_job_type ON {prefix}failed_jobs');
        }
        if (!$this->hasColumn('job_workers', 'busy_until')) {
            $this->addSql('ALTER TABLE {prefix}job_workers ADD busy_until DATETIME DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}job_workers DROP busy_until');
        $this->addSql('CREATE INDEX failed_job_type ON {prefix}failed_jobs (type)');
        $this->addSql('DROP INDEX failed_job_unique ON {prefix}failed_jobs');
        $this->addSql('ALTER TABLE {prefix}failed_jobs MODIFY unique_key VARCHAR(150) DEFAULT NULL');
        $this->addSql('ALTER TABLE {prefix}jobs MODIFY unique_key VARCHAR(150) DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
