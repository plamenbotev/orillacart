<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * An agent's session made through a buyer's account link is that link's and its customer's (design 76, PLAN 681).
 */
final class Version20261215170000 extends Migration
{
    public function getDescription(): string
    {
        return 'Agents\' sessions of linked buyers';
    }

    public function up(Schema $schema): void
    {
        if ($this->hasColumn('agent_checkouts', 'link_id')) {
            return;
        }
        $this->addSql('ALTER TABLE {prefix}agent_checkouts ADD link_id INT DEFAULT NULL, ADD customer_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}agent_checkouts DROP link_id, DROP customer_id');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
