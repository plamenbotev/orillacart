<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * A job's id says which work it is (JobKey::id): the hash of its type and key, in the queue and among the failed jobs.
 * A push that finds its job by another unique index than the primary key locks the gap next to it as well, and two
 * orders that pushed at once could end in a deadlock. Its version starts at a random number, so the same work queued
 * again later is not taken for what was done before.
 */
final class Version20270102100000 extends Migration
{
    private const string ID = "LOWER(LEFT(IF(unique_key IS NULL, SHA2(CONCAT('job ', id), 256), SHA2(CONCAT(type, CHAR(0), unique_key), 256)), 32))";

    public function getDescription(): string
    {
        return 'Jobs and failed jobs by an id made of their type and key';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('jobs', 'place')) {
            $this->addSql('ALTER TABLE {prefix}jobs ADD place BIGINT UNSIGNED DEFAULT NULL');
        }
        $this->addSql('ALTER TABLE {prefix}jobs MODIFY version BIGINT NOT NULL, MODIFY claimed_version BIGINT DEFAULT NULL');
        if ($this->hasIndex('jobs', 'job_unique')) {
            $this->addSql('UPDATE {prefix}jobs SET place = id WHERE place IS NULL');
            $this->addSql('ALTER TABLE {prefix}jobs MODIFY id BINARY(32) NOT NULL');
            $this->addSql('UPDATE {prefix}jobs SET id = ' . self::ID);
            $this->addSql('ALTER TABLE {prefix}jobs MODIFY place BIGINT UNSIGNED NOT NULL, DROP INDEX job_unique, DROP INDEX job_due, DROP INDEX job_available, ADD INDEX job_due (queue, available_at, place), ADD INDEX job_available (available_at, place)');
        }
        if ($this->hasIndex('failed_jobs', 'failed_job_unique')) {
            $this->addSql('ALTER TABLE {prefix}failed_jobs MODIFY id BINARY(32) NOT NULL');
            $this->addSql('UPDATE {prefix}failed_jobs SET id = ' . self::ID);
            $this->addSql('ALTER TABLE {prefix}failed_jobs DROP INDEX failed_job_unique, ADD INDEX failed_job_type (type)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}failed_jobs DROP PRIMARY KEY, DROP COLUMN id, DROP INDEX failed_job_type, ADD id BIGINT AUTO_INCREMENT NOT NULL PRIMARY KEY FIRST, ADD UNIQUE INDEX failed_job_unique (type, unique_key)');
        $this->addSql('UPDATE {prefix}jobs SET version = 1, claimed_version = NULL, locked_until = NULL, locked_by = NULL');
        $this->addSql('ALTER TABLE {prefix}jobs MODIFY version INT NOT NULL, MODIFY claimed_version INT DEFAULT NULL, DROP PRIMARY KEY, DROP COLUMN id, DROP INDEX job_due, DROP INDEX job_available, DROP COLUMN place, ADD id BIGINT AUTO_INCREMENT NOT NULL PRIMARY KEY FIRST, ADD UNIQUE INDEX job_unique (type, unique_key), ADD INDEX job_due (queue, available_at), ADD INDEX job_available (available_at)');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
