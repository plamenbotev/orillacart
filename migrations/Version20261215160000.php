<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * Buyers link their account to a platform's agents (design 76, PLAN 680): the links, each with the hashes of the
 * one pair of tokens the platform holds.
 */
final class Version20261215160000 extends Migration
{
    public function getDescription(): string
    {
        return 'Buyers\' accounts linked to agents';
    }

    public function up(Schema $schema): void
    {
        if ($this->hasTable('agent_links')) {
            return;
        }
        $this->addSql('CREATE TABLE {prefix}agent_links (id INT AUTO_INCREMENT NOT NULL, previous_refresh_hash VARCHAR(64) DEFAULT NULL, rotated_at DATETIME DEFAULT NULL, last_used_at DATETIME DEFAULT NULL, customer_id INT NOT NULL, client_id VARCHAR(255) NOT NULL, platform VARCHAR(100) NOT NULL, scopes VARCHAR(255) NOT NULL, access_hash VARCHAR(64) NOT NULL, access_expires_at DATETIME NOT NULL, refresh_hash VARCHAR(64) NOT NULL, refresh_expires_at DATETIME NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX agent_link_pair (customer_id, client_id), UNIQUE INDEX agent_link_access (access_hash), UNIQUE INDEX agent_link_refresh (refresh_hash), INDEX agent_link_previous (previous_refresh_hash), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE {prefix}agent_links');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
