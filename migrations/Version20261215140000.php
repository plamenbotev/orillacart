<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * What agents did, counted by day and platform (PLAN 695), and when a session's link was opened by the buyer, so
 * it is counted once.
 */
final class Version20261215140000 extends Migration
{
    public function getDescription(): string
    {
        return 'Agents\' activity by day and platform';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('agent_activity')) {
            $this->addSql('CREATE TABLE {prefix}agent_activity (day DATE NOT NULL, platform VARCHAR(100) NOT NULL, started INT DEFAULT 0 NOT NULL, handed INT DEFAULT 0 NOT NULL, completed INT DEFAULT 0 NOT NULL, PRIMARY KEY (day, platform)) DEFAULT CHARACTER SET utf8mb4');
        }
        if (!$this->hasColumn('agent_checkouts', 'handed_at')) {
            $this->addSql('ALTER TABLE {prefix}agent_checkouts ADD handed_at DATETIME DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE {prefix}agent_activity');
        $this->addSql('ALTER TABLE {prefix}agent_checkouts DROP handed_at');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
