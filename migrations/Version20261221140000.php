<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * An email sent while a transaction is open waits sealed in its own row, and its job names only the row (PLAN 1148):
 * the whole email, gift card codes and invoices with it, was kept unsealed in the job's payload, which the jobs
 * screens show to staff who may only see the settings. Jobs queued before keep their payload and are sent from it.
 */
final class Version20261221140000 extends Migration
{
    public function getDescription(): string
    {
        return 'Queued emails kept sealed in their own table';
    }

    public function up(Schema $schema): void
    {
        if ($this->hasTable('queued_mail')) {
            return;
        }
        $this->addSql("CREATE TABLE {prefix}queued_mail (id INT AUTO_INCREMENT NOT NULL, email JSON NOT NULL, queued_at DATETIME NOT NULL, about VARCHAR(16) DEFAULT '' NOT NULL, INDEX queued_mail_at (queued_at), INDEX queued_mail_about (about), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE {prefix}queued_mail');
    }
}
