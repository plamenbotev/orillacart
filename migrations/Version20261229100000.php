<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** What an agent's session is named by in the buyer's link, whether a signature proved its platform, and its items (PLAN 1331). */
final class Version20261229100000 extends Migration
{
    public function getDescription(): string
    {
        return 'The handover id, the proof and the items of agents\' checkout sessions';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('agent_checkouts', 'handover_id')) {
            $this->addSql("ALTER TABLE {prefix}agent_checkouts ADD handover_id VARCHAR(40) DEFAULT '' NOT NULL, ADD proven TINYINT DEFAULT 0 NOT NULL, ADD items JSON DEFAULT NULL");
        }
        if (!$this->hasIndex('agent_checkouts', 'agent_checkout_handover')) {
            $this->addSql('CREATE INDEX agent_checkout_handover ON {prefix}agent_checkouts (handover_id)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX agent_checkout_handover ON {prefix}agent_checkouts');
        $this->addSql('ALTER TABLE {prefix}agent_checkouts DROP handover_id, DROP proven, DROP items');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
