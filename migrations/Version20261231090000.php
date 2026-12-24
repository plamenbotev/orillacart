<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** The emails the shop wrote are made of pieces, laid out once for every language, in place of Twig templates (design 90). */
final class Version20261231090000 extends Migration
{
    public function getDescription(): string
    {
        return 'The emails: a table of those the shop wrote of pieces, in place of its templates';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('edited_emails')) {
            $this->addSql('CREATE TABLE {prefix}edited_emails (version INT DEFAULT 1 NOT NULL, subject LONGTEXT NOT NULL, pieces JSON NOT NULL, updated_at DATETIME NOT NULL, updated_by INT DEFAULT NULL, name VARCHAR(60) NOT NULL, PRIMARY KEY (name)) DEFAULT CHARACTER SET utf8mb4');
        }
        $this->addSql('DROP TABLE IF EXISTS {prefix}email_templates');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE {prefix}email_templates (source LONGTEXT NOT NULL, updated_at DATETIME NOT NULL, updated_by INT DEFAULT NULL, version INT DEFAULT 1 NOT NULL, name VARCHAR(100) NOT NULL, locale VARCHAR(20) DEFAULT \'\' NOT NULL, PRIMARY KEY (name, locale)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('DROP TABLE {prefix}edited_emails');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
