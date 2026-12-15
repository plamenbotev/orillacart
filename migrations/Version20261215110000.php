<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * An agent's checkout session keeps the hints the agent gave of the buyer (the currency they prefer, the country
 * before an address is known: PLAN 668) and what it says brought them (PLAN 1016), sealed as the buyer is.
 */
final class Version20261215110000 extends Migration
{
    public function getDescription(): string
    {
        return 'The context and attribution of agents\' checkout sessions';
    }

    public function up(Schema $schema): void
    {
        if ($this->hasColumn('agent_checkouts', 'context')) {
            return;
        }
        $this->addSql('ALTER TABLE {prefix}agent_checkouts ADD context JSON DEFAULT NULL, ADD attribution JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}agent_checkouts DROP context, DROP attribution');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
