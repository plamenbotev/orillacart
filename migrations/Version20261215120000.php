<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * An order's change asks which agent's checkout session it came from (PLAN 684), for every order: by an index.
 */
final class Version20261215120000 extends Migration
{
    public function getDescription(): string
    {
        return 'Agents\' checkout sessions are found by their order';
    }

    public function up(Schema $schema): void
    {
        if ($this->hasIndex('agent_checkouts', 'agent_checkout_order')) {
            return;
        }
        $this->addSql('CREATE INDEX agent_checkout_order ON {prefix}agent_checkouts (order_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX agent_checkout_order ON {prefix}agent_checkouts');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
